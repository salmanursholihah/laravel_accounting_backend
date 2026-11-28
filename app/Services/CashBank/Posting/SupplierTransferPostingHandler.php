<?php

namespace App\Services\CashBank\Posting;

use App\Exceptions\PostingException;
use App\Models\BankAccount;
use App\Models\Supplier;
use App\Models\SupplierTransfer;
use App\Models\User;
use App\Services\Accounting\Posting\AbstractPostingHandler;
use App\Services\Accounting\Posting\JournalRule;
use App\Services\Accounting\Posting\PostingResult;
use App\Services\Accounting\Posting\StockMovementResult;
use App\Services\Accounting\Support\Money;
use Illuminate\Database\Eloquent\Model;

/** Transfer Pemasok: Dr Utang Usaha (nominal, subledger pemasok) . Dr Beban Admin Bank (biaya) . Cr Bank (nominal + biaya). */
class SupplierTransferPostingHandler extends AbstractPostingHandler
{
    public const DOC = 'supplier_transfer';

    public function journalRules(): array
    {
        return [
            new JournalRule(self::DOC, 'D', 'utang_usaha', '0', each: 'debit'),
            new JournalRule(self::DOC, 'K', 'utang_usaha', '0', each: 'kredit'),
        ];
    }

    public function docType(): string
    {
        return self::DOC;
    }

    public function feature(): string
    {
        return 'transfer_pemasok';
    }

    public function find(int $id, bool $lock = false): Model
    {
        $q = SupplierTransfer::query();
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
        if (! Supplier::query()->where('contact_id', $doc->contact_id)->exists()) {
            throw PostingException::rule('Pemasok transfer tidak ditemukan.');
        }
        if (Money::cmp((string) $doc->nominal, '0') <= 0) {
            throw PostingException::rule('Nominal transfer harus lebih dari 0.');
        }
    }

    public function ruleContext(Model $doc, ?array $taxes, StockMovementResult $stock): array
    {
        $nominal = Money::round((string) $doc->nominal);
        $biaya = Money::round((string) $doc->biaya_admin);
        $bank = BankAccount::query()->find($doc->bank_account_id);
        if (! $bank) {
            throw PostingException::rule('Rekening bank transfer tidak ditemukan.');
        }

        // akun utang pemasok sama dengan yang dipakai Faktur Pembelian (override pemasok, selain itu akun sistem)
        $sup = Supplier::query()->where('contact_id', $doc->contact_id)->first();
        $utang = ['amount' => $nominal, 'contact_id' => (int) $doc->contact_id, 'memo' => $doc->memo]
            + ($sup?->akun_utang_override_id ? ['account_id' => (int) $sup->akun_utang_override_id] : ['account_key' => 'utang_usaha']);

        return [
            'lists' => [
                'debit' => [
                    $utang,
                    ['amount' => $biaya, 'account_key' => 'beban_admin_bank', 'memo' => 'Biaya admin transfer'], // nol dilewati mesin
                ],
                'kredit' => [['amount' => Money::add($nominal, $biaya), 'account_id' => (int) $bank->account_id, 'memo' => $doc->memo]],
            ],
            'contact_id' => (int) $doc->contact_id,
        ];
    }

    public function markPosted(Model $doc, PostingResult $result, User $user): void
    {
        $doc->forceFill([
            'nomor' => $result->nomor, 'status' => 'posted', 'journal_id' => $result->journalIds[0] ?? null,
            'diposting_oleh' => $user->getKey(), 'diposting_pada' => now(), 'updated_by' => $user->getKey(),
        ])->save();
    }

    public function isReconciled(Model $doc): bool
    {
        return LineDocumentPostingHandler::journalsReconciled(self::DOC, (int) $doc->getKey(), (int) $doc->company_id);
    }

    public function markVoid(Model $doc, string $reason, User $user): void
    {
        $doc->forceFill([
            'status' => 'void', 'void_oleh' => $user->getKey(), 'void_pada' => now(),
            'alasan_void' => $reason, 'updated_by' => $user->getKey(),
        ])->save();
    }

    public function eventPayload(Model $doc): array
    {
        return [
            'contact_id' => $doc->contact_id, 'bank_account_id' => $doc->bank_account_id,
            'nominal' => (string) $doc->nominal, 'biaya_admin' => (string) $doc->biaya_admin,
        ];
    }

    public function journalMemo(Model $doc): ?string
    {
        return $doc->memo;
    }
}
