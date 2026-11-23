<?php

namespace App\Modules\CashBank\Statements;

use App\Models\User;
use App\Modules\Accounting\Support\Money;
use App\Modules\CashBank\CashBankException;
use App\Modules\CashBank\Models\BankAccount;
use App\Modules\CashBank\Models\BankStatement;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Rekening koran (UC-26): header per rekening bank dan periode, plus baris mutasi.
 * Kredit = uang masuk, debit = uang keluar. Syarat simpan: saldo awal + total kredit - total debit = saldo akhir,
 * tiap baris punya tepat satu sisi bernilai, tanggal di dalam periode, dan periode tidak tumpang tindih dengan rekening koran lain rekening yang sama.
 * Berkas CSV dibaca dan dipetakan di layar (klien); server hanya menerima baris yang sudah terstruktur.
 */
class BankStatementService
{
    public const MAX_BARIS = 2000;

    public function __construct(private CurrentCompany $current, private AuditLogger $audit)
    {
    }

    /** @return array{0: list<array>, 1: ?int} baris daftar dan penanda halaman berikutnya */
    public function list(?int $bankAccountId, ?int $beforeId, int $limit): array
    {
        $q = $this->headerQuery()->orderByDesc('s.id');
        if ($bankAccountId) {
            $q->where('s.bank_account_id', $bankAccountId);
        }
        if ($beforeId) {
            $q->where('s.id', '<', $beforeId);
        }
        $rows = $q->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);

        return [$rows->map(fn ($r) => $this->present($r))->values()->all(), $more ? (int) $rows->last()->id : null];
    }

    public function show(int $id): array
    {
        $h = $this->headerQuery()->where('s.id', $id)->first();
        abort_unless($h, 404);

        $lines = DB::table('bank_statement_lines')->where('company_id', $this->current->id())->where('bank_statement_id', $id)
            ->orderBy('line_no')->limit(self::MAX_BARIS)->get()
            ->map(fn ($l) => [
                'id' => (int) $l->id, 'line_no' => (int) $l->line_no, 'tanggal' => $l->tanggal, 'deskripsi' => $l->deskripsi,
                'debit' => (string) $l->debit, 'kredit' => (string) $l->kredit, 'saldo' => $l->saldo !== null ? (string) $l->saldo : null,
                'status_cocok' => $l->status_cocok,
            ])->values()->all();

        return $this->present($h) + ['baris' => $lines];
    }

    /** @param array{bank_account_id:int, periode_mulai:string, periode_selesai:string, saldo_awal:mixed, saldo_akhir:mixed, sumber?:string, baris:list<array>} $d */
    public function create(array $d, User $user): array
    {
        $bank = BankAccount::query()->findOrFail((int) $d['bank_account_id']);
        if ($bank->is_kas) {
            throw new CashBankException('Rekening koran hanya untuk rekening bank, bukan kas.', 'statement_cash_account');
        }
        if (! $bank->is_aktif) {
            throw new CashBankException('Rekening ini tidak aktif.', 'statement_inactive_bank');
        }

        $mulai = (string) $d['periode_mulai'];
        $selesai = (string) $d['periode_selesai'];
        if ($mulai > $selesai) {
            throw new CashBankException('Tanggal awal periode tidak boleh setelah tanggal akhir.', 'statement_bad_period');
        }

        $awal = Money::round((string) $d['saldo_awal'], 4);
        $akhir = Money::round((string) $d['saldo_akhir'], 4);
        $rows = [];
        $debit = '0';
        $kredit = '0';
        $no = 0;
        foreach ($d['baris'] as $b) {
            $no++;
            $dr = Money::round((string) ($b['debit'] ?? '0'), 4);
            $kr = Money::round((string) ($b['kredit'] ?? '0'), 4);
            $tgl = (string) $b['tanggal'];
            if ($tgl < $mulai || $tgl > $selesai) {
                throw new CashBankException("Baris {$no}: tanggal {$tgl} di luar periode rekening koran.", 'statement_line_date');
            }
            if ((Money::cmp($dr, '0') > 0) === (Money::cmp($kr, '0') > 0)) {
                throw new CashBankException("Baris {$no}: isi tepat satu dari debit atau kredit dengan nilai lebih dari nol.", 'statement_line_amount');
            }
            $debit = Money::add($debit, $dr);
            $kredit = Money::add($kredit, $kr);
            $rows[] = ['line_no' => $no, 'tanggal' => $tgl, 'deskripsi' => isset($b['deskripsi']) ? mb_substr((string) $b['deskripsi'], 0, 500) : null, 'debit' => $dr, 'kredit' => $kr, 'saldo' => isset($b['saldo']) && $b['saldo'] !== '' ? Money::round((string) $b['saldo'], 4) : null];
        }

        $hitung = Money::sub(Money::add($awal, $kredit), $debit);
        if (Money::cmp($hitung, $akhir) !== 0) {
            $selisih = Money::round(Money::sub($akhir, $hitung), 4);
            $hitung = Money::round($hitung, 4);
            throw new CashBankException("Saldo tidak cocok: saldo awal + kredit - debit = {$hitung}, tetapi saldo akhir {$akhir} (selisih {$selisih}). Periksa saldo atau baris mutasi.", 'statement_unbalanced');
        }

        return DB::transaction(function () use ($d, $user, $bank, $mulai, $selesai, $awal, $akhir, $rows) {
            DB::table('bank_accounts')->where('company_id', $this->current->id())->where('id', $bank->getKey())->lockForUpdate()->first();

            $bentrok = DB::table('bank_statements')->where('company_id', $this->current->id())->where('bank_account_id', $bank->getKey())
                ->where('periode_mulai', '<=', $selesai)->where('periode_selesai', '>=', $mulai)->first();
            if ($bentrok) {
                throw new CashBankException("Periode tumpang tindih dengan rekening koran #{$bentrok->id} ({$bentrok->periode_mulai} s/d {$bentrok->periode_selesai}) untuk rekening ini.", 'statement_overlap', 409);
            }

            $st = BankStatement::create([
                'bank_account_id' => $bank->getKey(), 'periode_mulai' => $mulai, 'periode_selesai' => $selesai,
                'saldo_awal' => $awal, 'saldo_akhir' => $akhir, 'sumber' => ($d['sumber'] ?? 'manual') === 'impor' ? 'impor' : 'manual',
                'created_by' => $user->getKey(), 'updated_by' => $user->getKey(),
            ]);

            $now = now();
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('bank_statement_lines')->insert(array_map(fn ($r) => $r + [
                    'company_id' => $this->current->id(), 'bank_statement_id' => $st->getKey(), 'status_cocok' => 'belum',
                    'created_by' => $user->getKey(), 'created_at' => $now, 'updated_by' => $user->getKey(), 'updated_at' => $now,
                ], $chunk));
            }

            $this->audit->log('bank_statement', (int) $st->getKey(), 'create', null, ['bank_account_id' => $bank->getKey(), 'periode' => "{$mulai} s/d {$selesai}", 'jumlah_baris' => count($rows), 'sumber' => $st->sumber]);

            return $this->present($this->headerQuery()->where('s.id', $st->getKey())->first());
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $cid = $this->current->id();
            $st = DB::table('bank_statements')->where('company_id', $cid)->where('id', $id)->lockForUpdate()->first();
            abort_unless($st, 404);

            $rec = DB::table('bank_reconciliations')->where('company_id', $cid)->where('bank_account_id', $st->bank_account_id)->where('periode_selesai', $st->periode_selesai)->first();
            if ($rec) {
                throw new CashBankException("Rekening koran ini sudah dipakai sesi rekonsiliasi #{$rec->id}. Hapus sesinya dulu.", 'statement_in_use', 409);
            }

            DB::table('bank_statement_lines')->where('company_id', $cid)->where('bank_statement_id', $id)->delete();
            DB::table('bank_statements')->where('company_id', $cid)->where('id', $id)->delete();
            $this->audit->log('bank_statement', $id, 'delete', ['bank_account_id' => (int) $st->bank_account_id, 'periode' => "{$st->periode_mulai} s/d {$st->periode_selesai}"], null);
        });
    }

    // ------------------------------------------------------------------------------------------ internal

    private function headerQuery()
    {
        $cid = $this->current->id();

        return DB::table('bank_statements as s')
            ->join('bank_accounts as b', fn ($x) => $x->on('b.id', '=', 's.bank_account_id')->on('b.company_id', '=', 's.company_id'))
            ->where('s.company_id', $cid)
            ->select('s.id', 's.bank_account_id', 'b.nama_bank', 'b.no_rekening', 's.periode_mulai', 's.periode_selesai', 's.saldo_awal', 's.saldo_akhir', 's.sumber')
            ->selectRaw('(SELECT COUNT(*) FROM bank_statement_lines l WHERE l.bank_statement_id = s.id AND l.company_id = s.company_id) AS jumlah_baris')
            ->selectRaw('(SELECT r.id FROM bank_reconciliations r WHERE r.company_id = s.company_id AND r.bank_account_id = s.bank_account_id AND r.periode_selesai = s.periode_selesai LIMIT 1) AS rekonsiliasi_id')
            ->selectRaw('(SELECT r.status FROM bank_reconciliations r WHERE r.company_id = s.company_id AND r.bank_account_id = s.bank_account_id AND r.periode_selesai = s.periode_selesai LIMIT 1) AS rekonsiliasi_status');
    }

    private function present(object $r): array
    {
        return [
            'id' => (int) $r->id, 'bank_account_id' => (int) $r->bank_account_id, 'nama_bank' => $r->nama_bank, 'no_rekening' => $r->no_rekening,
            'periode_mulai' => (string) $r->periode_mulai, 'periode_selesai' => (string) $r->periode_selesai,
            'saldo_awal' => (string) $r->saldo_awal, 'saldo_akhir' => (string) $r->saldo_akhir, 'sumber' => $r->sumber, 'jumlah_baris' => (int) $r->jumlah_baris,
            'rekonsiliasi_id' => $r->rekonsiliasi_id !== null ? (int) $r->rekonsiliasi_id : null, 'rekonsiliasi_status' => $r->rekonsiliasi_status,
        ];
    }
}
