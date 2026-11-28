<?php

namespace App\Http\Controllers\Web\CashBank;

use App\Exceptions\CashBankException;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\BankReconciliation;
use App\Services\CashBank\Reconciliation\BankReconciliationService;
use App\Services\CashBank\Statements\BankStatementService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Rekonsiliasi Bank (UC-27), halaman Web: mulai dari rekening koran, cocokkan otomatis (toleransi hari) atau manual, buat transaksi dari baris koran
 * (biaya admin, bunga), selesai, dan buka kembali. Semua aturan dan angka ada di BankReconciliationService, sama dengan API.
 * Hak: fitur rekonsiliasi_bank (lihat, buat = sesi baru dan transaksi baru, ubah = cocokkan/selesai/buka kembali, hapus).
 */
class BankReconciliationController extends Controller
{
    private const FITUR = 'rekonsiliasi_bank';

    public function index(Request $request, BankReconciliationService $svc, BankStatementService $statements, PermissionChecker $checker): View
    {
        $f = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:berjalan,selesai,dibuka_kembali'], 'before_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        $q = BankReconciliation::query()->orderByDesc('id');
        if (! empty($f['status'])) {
            $q->where('status', $f['status']);
        }
        if (! empty($f['before_id'])) {
            $q->where('id', '<', (int) $f['before_id']);
        }
        $rows = $q->limit(26)->get();
        $more = $rows->count() > 25;
        $rows = $rows->take(25);

        [$all] = $statements->list(null, null, 100);
        $open = collect($all)->filter(fn (array $s) => $s['rekonsiliasi_id'] === null)->mapWithKeys(fn (array $s) => [
            $s['id'] => "{$s['nama_bank']} {$s['no_rekening']}: " . $s['periode_mulai'] . ' s/d ' . $s['periode_selesai'],
        ])->all();

        return view('pages.cashbank.reconciliations.index', [
            'f' => $f, 'rows' => $rows->map(fn ($r) => $svc->figures($r))->all(), 'next' => $more ? (int) $rows->last()->id : null,
            'banks' => $this->banks(), 'open' => $open, 'canCreate' => $checker->can($request->user(), self::FITUR, 'create'),
        ]);
    }

    public function store(Request $request, BankReconciliationService $svc): RedirectResponse
    {
        $d = $request->validate(['bank_statement_id' => ['required', 'integer']], [], ['bank_statement_id' => 'rekening koran']);

        try {
            $rec = $svc->create((int) $d['bank_statement_id'], $request->user());
        } catch (CashBankException $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.cashbank.recon.show', $rec->getKey())->with('success', 'Sesi rekonsiliasi dibuat.');
    }

    public function show(Request $request, int $id, BankReconciliationService $svc, PermissionChecker $checker): View
    {
        $rec = BankReconciliation::query()->findOrFail($id);
        $u = $request->user();
        $editable = $rec->status !== 'selesai';

        return view('pages.cashbank.reconciliations.show', [
            'f' => $svc->figures($rec), 'w' => $svc->worklist($id), 'bank' => $this->banks()[(int) $rec->bank_account_id] ?? '—',
            'accounts' => Account::query()->where('is_header', false)->where('is_aktif', true)->orderBy('kode')->get(['id', 'kode', 'nama'])
                ->mapWithKeys(fn ($a) => [(int) $a->id => "{$a->kode} - {$a->nama}"])->all(),
            'can' => [
                'update' => $checker->can($u, self::FITUR, 'update'), 'create' => $checker->can($u, self::FITUR, 'create'),
                'delete' => $checker->can($u, self::FITUR, 'delete'), 'editable' => $editable,
            ],
        ]);
    }

    public function destroy(Request $request, int $id, BankReconciliationService $svc): RedirectResponse
    {
        try {
            $svc->delete($id, $request->user());
        } catch (CashBankException $e) {
            return redirect()->route('web.cashbank.recon.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.cashbank.recon.index')->with('success', 'Sesi rekonsiliasi dihapus.');
    }

    public function autoMatch(Request $request, int $id, BankReconciliationService $svc): RedirectResponse
    {
        $d = $request->validate(['toleransi' => ['nullable', 'integer', 'between:0,30']], [], ['toleransi' => 'toleransi hari']);

        return $this->run($id, function () use ($svc, $id, $d, $request) {
            $r = $svc->autoMatch($id, isset($d['toleransi']) ? (int) $d['toleransi'] : null, $request->user());

            return "{$r['dicocokkan']} pasangan dicocokkan otomatis; " . count($r['saran']) . ' saran belum diterapkan (cocokkan manual).';
        });
    }

    public function match(Request $request, int $id, BankReconciliationService $svc): RedirectResponse
    {
        $d = $request->validate(
            ['bank_statement_line_id' => ['required', 'integer'], 'journal_line_id' => ['required', 'integer']], [],
            ['bank_statement_line_id' => 'baris rekening koran', 'journal_line_id' => 'baris buku'],
        );

        return $this->run($id, function () use ($svc, $id, $d, $request) {
            $svc->matchManual($id, (int) $d['bank_statement_line_id'], (int) $d['journal_line_id'], $request->user());

            return 'Pasangan dicocokkan.';
        });
    }

    public function unmatch(Request $request, int $id, int $itemId, BankReconciliationService $svc): RedirectResponse
    {
        return $this->run($id, function () use ($svc, $id, $itemId, $request) {
            $svc->unmatch($id, $itemId, $request->user());

            return 'Pasangan dibatalkan.';
        });
    }

    public function transaction(Request $request, int $id, BankReconciliationService $svc): RedirectResponse
    {
        $d = $request->validate(
            ['bank_statement_line_id' => ['required', 'integer'], 'account_id' => ['required', 'integer'], 'memo' => ['nullable', 'string', 'max:500']], [],
            ['bank_statement_line_id' => 'baris rekening koran', 'account_id' => 'akun lawan', 'memo' => 'memo'],
        );

        return $this->run($id, function () use ($svc, $id, $d, $request) {
            $r = $svc->createTransaction($id, (int) $d['bank_statement_line_id'], (int) $d['account_id'], $d['memo'] ?? null, $request->user());

            return "Transaksi dibuat dan diposting ({$r['nomor']}), lalu dipasangkan.";
        });
    }

    public function complete(Request $request, int $id, BankReconciliationService $svc): RedirectResponse
    {
        return $this->run($id, function () use ($svc, $id, $request) {
            $svc->complete($id, $request->user());

            return 'Rekonsiliasi selesai dan dikunci.';
        });
    }

    public function reopen(Request $request, int $id, BankReconciliationService $svc): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:400']], [], ['alasan' => 'alasan']);

        return $this->run($id, function () use ($svc, $id, $d, $request) {
            $svc->reopen($id, $d['alasan'], $request->user());

            return 'Rekonsiliasi dibuka kembali.';
        });
    }

    /** Jalankan aksi sesi; galat bisnis jadi pesan, sukses jadi pesan hasil. */
    private function run(int $id, callable $action): RedirectResponse
    {
        try {
            $msg = $action();
        } catch (DomainException $e) {
            return redirect()->route('web.cashbank.recon.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.cashbank.recon.show', $id)->with('success', $msg);
    }

    /** id rekening => "Bank (no. rekening)". */
    private function banks(): array
    {
        return DB::table('bank_accounts')->where('company_id', app(CurrentCompany::class)->id())->orderBy('nama_bank')
            ->get(['id', 'nama_bank', 'no_rekening'])->mapWithKeys(fn ($b) => [(int) $b->id => trim($b->nama_bank . ' ' . ($b->no_rekening ? "({$b->no_rekening})" : ''))])->all();
    }
}
