<?php

namespace App\Modules\Hr\Payroll;

use App\Models\User;
use App\Modules\Accounting\Posting\AbstractPostingHandler;
use App\Modules\Accounting\Posting\JournalRule;
use App\Modules\Accounting\Posting\PostingException;
use App\Modules\Accounting\Posting\PostingResult;
use App\Modules\Accounting\Posting\StockMovementResult;
use App\Modules\Accounting\Support\Money;
use App\Modules\Hr\Models\PayrollRun;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Posting Pencatatan Gaji (satu jurnal):
 *  Dr Beban Gaji (gaji pokok) . Dr akun tiap Tunjangan
 *  Cr Utang PPh 21 . Cr Utang BPJS . Cr akun tiap Potongan lain
 *  Cr Utang Gaji (bersih), atau Cr akun Kas/Bank bila rekening_pembayaran_id diisi (dibayar langsung).
 * Debit = pokok + tunjangan; kredit = potongan + bersih, jadi selalu seimbang.
 */
class PayrollPostingHandler extends AbstractPostingHandler
{
    public const DOC = 'payroll_run';

    public function journalRules(): array
    {
        return [
            new JournalRule(self::DOC, 'D', 'beban_gaji', '0', each: 'gaji_debit'),
            new JournalRule(self::DOC, 'D', 'beban_gaji', '0', each: 'tunj_debit'),
            new JournalRule(self::DOC, 'K', 'utang_pph21', '0', each: 'pph_kredit'),
            new JournalRule(self::DOC, 'K', 'utang_bpjs', '0', each: 'bpjs_kredit'),
            new JournalRule(self::DOC, 'K', 'utang_gaji', '0', each: 'pot_kredit'),
            new JournalRule(self::DOC, 'K', 'utang_gaji', '0', each: 'net_kredit'),
        ];
    }

    public function docType(): string
    {
        return self::DOC;
    }

    public function feature(): string
    {
        return 'pencatatan_gaji';
    }

    public function find(int $id, bool $lock = false): Model
    {
        $q = PayrollRun::query();
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->findOrFail($id)->load('lines');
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
        if ($doc->lines->isEmpty()) {
            throw PostingException::rule('Dokumen tidak punya baris.');
        }
        if (Money::cmp((string) $doc->total_bersih, '0') <= 0 && Money::cmp((string) $doc->total_bruto, '0') <= 0) {
            throw PostingException::rule('Total gaji harus lebih dari 0.');
        }
        $aktif = DB::table('employees')->whereIn('id', $doc->lines->pluck('employee_id')->all())->where('status', '!=', 'aktif')->count();
        if ($aktif > 0) {
            throw PostingException::rule("{$aktif} karyawan pada dokumen ini sudah nonaktif; ubah draft lebih dulu.");
        }
    }

    public function ruleContext(Model $doc, ?array $taxes, StockMovementResult $stock): array
    {
        $pokok = '0';
        foreach ($doc->lines as $l) {
            $pokok = Money::add($pokok, (string) $l->gaji_pokok);
        }

        $rows = DB::table('payroll_line_components as c')->join('salary_components as s', 's.id', '=', 'c.component_id')
            ->whereIn('c.payroll_line_id', $doc->lines->pluck('id')->all())->get(['c.component_id', 'c.nominal', 's.nama', 's.tipe', 's.akun_id']);
        $per = [];
        foreach ($rows as $r) {
            $per[$r->component_id] ??= ['nama' => $r->nama, 'tipe' => $r->tipe, 'akun_id' => $r->akun_id, 'nominal' => '0'];
            $per[$r->component_id]['nominal'] = Money::add($per[$r->component_id]['nominal'], (string) $r->nominal);
        }

        $tunj = [];
        $pph = [];
        $bpjs = [];
        $pot = [];
        foreach ($per as $c) {
            if (Money::isZero($c['nominal'])) {
                continue;
            }
            $e = ['amount' => $c['nominal'], 'account_id' => $c['akun_id'] ? (int) $c['akun_id'] : null, 'memo' => $c['nama']];
            match ($c['tipe']) {
                'tunjangan' => $tunj[] = $e,
                'pph21' => $pph[] = ['amount' => $c['nominal'], 'account_id' => null, 'memo' => $c['nama']],
                'bpjs' => $bpjs[] = ['amount' => $c['nominal'], 'account_id' => null, 'memo' => $c['nama']],
                default => $pot[] = $e,
            };
        }

        $net = [];
        if (Money::cmp((string) $doc->total_bersih, '0') > 0) {
            $akunBayar = $doc->rekening_pembayaran_id
                ? DB::table('bank_accounts')->where('company_id', $doc->company_id)->where('id', $doc->rekening_pembayaran_id)->value('account_id')
                : null;
            $net[] = ['amount' => (string) $doc->total_bersih, 'account_id' => $akunBayar ? (int) $akunBayar : null, 'memo' => 'Gaji bersih ' . $doc->periode_gaji];
        }

        return ['lists' => [
            'gaji_debit' => Money::isZero($pokok) ? [] : [['amount' => $pokok, 'account_id' => null, 'memo' => 'Gaji pokok ' . $doc->periode_gaji]],
            'tunj_debit' => $tunj, 'pph_kredit' => $pph, 'bpjs_kredit' => $bpjs, 'pot_kredit' => $pot, 'net_kredit' => $net,
        ], 'contact_id' => null];
    }

    public function markPosted(Model $doc, PostingResult $result, User $user): void
    {
        $doc->forceFill([
            'nomor' => $result->nomor, 'status' => 'posted', 'journal_id' => $result->journalIds[0] ?? null,
            'diposting_oleh' => $user->getKey(), 'diposting_pada' => now(), 'updated_by' => $user->getKey(),
        ])->save();
    }

    public function blockers(Model $doc): array
    {
        return [];
    }

    public function markVoid(Model $doc, string $reason, User $user): void
    {
        $doc->forceFill(['status' => 'void', 'void_oleh' => $user->getKey(), 'void_pada' => now(), 'alasan_void' => $reason, 'updated_by' => $user->getKey()])->save();
    }

    public function eventPayload(Model $doc): array
    {
        return ['periode_gaji' => $doc->periode_gaji, 'total_bersih' => (string) $doc->total_bersih];
    }

    public function journalMemo(Model $doc): ?string
    {
        return $doc->memo ?: 'Gaji ' . $doc->periode_gaji;
    }
}
