<?php

namespace App\Modules\Purchasing\DownPayments;

use App\Models\User;
use App\Modules\Accounting\DocumentLinks\DocumentLinkService;
use App\Modules\Accounting\Posting\AbstractPostingHandler;
use App\Modules\Accounting\Posting\JournalRule;
use App\Modules\Accounting\Posting\PostingException;
use App\Modules\Accounting\Posting\PostingResult;
use App\Modules\Accounting\Posting\StockMovementResult;
use App\Modules\Accounting\Support\Money;
use App\Modules\Purchasing\Models\PurchaseDownPayment;
use App\Modules\Purchasing\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Posting Uang Muka Pembelian: Dr Uang Muka Pembelian (subledger pemasok) . Cr Kas/Bank rekening. Void ditolak bila
 * uang muka sudah terpakai (sisa < nominal) atau sudah direkonsiliasi bank.
 */
class PurchaseDownPaymentPostingHandler extends AbstractPostingHandler
{
    public const DOC = 'purchase_down_payment';

    public function journalRules(): array
    {
        return [
            new JournalRule(self::DOC, 'D', 'uang_muka_pembelian', '0', each: 'debit'),
            new JournalRule(self::DOC, 'K', 'uang_muka_pembelian', '0', each: 'kredit'),
        ];
    }

    public function docType(): string
    {
        return self::DOC;
    }

    public function feature(): string
    {
        return 'uang_muka_pembelian';
    }

    public function find(int $id, bool $lock = false): Model
    {
        $q = PurchaseDownPayment::query();
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->findOrFail($id);
    }

    public function tanggal(Model $doc): string
    {
        return $doc->tanggal->toDateString();
    }

    public function status(Model $doc): string
    {
        return (string) $doc->status;
    }

    public function validate(Model $doc, User $user): void
    {
        if (Money::cmp((string) $doc->nominal, '0') <= 0) {
            throw PostingException::rule('Nominal uang muka harus lebih dari 0.');
        }
        if ($doc->purchase_order_id) {
            $po = PurchaseOrder::query()->find($doc->purchase_order_id);
            if (! $po || ! in_array($po->status, ['open', 'partial'], true)) {
                throw PostingException::rule('PO sudah tidak Open/Partial; uang muka tidak bisa diposting.');
            }
        }
    }

    public function ruleContext(Model $doc, ?array $taxes, StockMovementResult $stock): array
    {
        $bank = DB::table('bank_accounts')->where('company_id', $doc->company_id)->where('id', $doc->rekening_pembayaran_id)->first();
        if (! $bank) {
            throw PostingException::rule('Rekening kas/bank tidak ditemukan.');
        }
        $nominal = Money::round((string) $doc->nominal);

        return [
            'lists' => [
                'debit' => [['amount' => $nominal, 'account_key' => 'uang_muka_pembelian', 'contact_id' => (int) $doc->contact_id, 'memo' => $doc->memo]],
                'kredit' => [['amount' => $nominal, 'account_id' => (int) $bank->account_id, 'memo' => $doc->memo]],
            ],
            'contact_id' => (int) $doc->contact_id,
        ];
    }

    public function markPosted(Model $doc, PostingResult $result, User $user): void
    {
        if ($doc->purchase_order_id) {
            PurchaseDownPaymentService::assertWithinPo((int) $doc->purchase_order_id, Money::round((string) $doc->nominal), (int) $doc->getKey()); // PO dikunci
            $po = PurchaseOrder::query()->findOrFail($doc->purchase_order_id);
            app(DocumentLinkService::class)->link('purchase_order', (int) $po->getKey(), self::DOC, (int) $doc->getKey(), null, (string) $doc->nominal);
        }

        $doc->forceFill([
            'nomor' => $result->nomor, 'status' => 'posted', 'sisa_belum_dipakai' => Money::round((string) $doc->nominal), 'journal_id' => $result->journalIds[0] ?? null,
            'diposting_oleh' => $user->getKey(), 'diposting_pada' => now(), 'updated_by' => $user->getKey(),
        ])->save();
    }

    public function blockers(Model $doc): array
    {
        if (Money::cmp((string) $doc->sisa_belum_dipakai, (string) $doc->nominal) < 0) {
            return [['doc_type' => 'purchase_payment', 'doc_id' => 0, 'nomor' => 'uang muka sudah dipakai']];
        }

        return [];
    }

    public function isReconciled(Model $doc): bool
    {
        return DB::table('reconciliation_items as ri')
            ->join('journal_lines as jl', fn ($j) => $j->on('jl.id', '=', 'ri.journal_line_id')->on('jl.company_id', '=', 'ri.company_id'))
            ->join('journals as j', fn ($j) => $j->on('j.id', '=', 'jl.journal_id')->on('j.company_id', '=', 'jl.company_id'))
            ->where('ri.company_id', $doc->company_id)->where('j.source_type', self::DOC)->where('j.source_id', $doc->getKey())
            ->exists();
    }

    public function markVoid(Model $doc, string $reason, User $user): void
    {
        $doc->forceFill(['status' => 'void', 'sisa_belum_dipakai' => '0', 'void_oleh' => $user->getKey(), 'void_pada' => now(), 'alasan_void' => $reason, 'updated_by' => $user->getKey()])->save();
    }

    public function eventPayload(Model $doc): array
    {
        return ['contact_id' => (int) $doc->contact_id, 'nominal' => (string) $doc->nominal, 'rekening_id' => $doc->rekening_pembayaran_id];
    }

    public function journalMemo(Model $doc): ?string
    {
        return $doc->memo;
    }
}
