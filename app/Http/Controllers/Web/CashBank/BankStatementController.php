<?php

namespace App\Http\Controllers\Web\CashBank;

use App\Exceptions\CashBankException;
use App\Exceptions\QuotaException;
use App\Http\Controllers\Controller;
use App\Services\CashBank\Statements\BankStatementService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Plans\QuotaService;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\StatementImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Rekening Koran (UC-26), wizard Web: 1) pilih rekening, periode, saldo, dan berkas CSV (atau tempel teks); 2) petakan kolom lalu simpan; 3) tinjau.
 * Berkas hanya dibaca di server untuk wizard ini; baris sementara disimpan di sesi sampai dipetakan. Aturan simpan ada di BankStatementService.
 * Hak: fitur rekening_koran (lihat, buat, hapus), sama dengan API.
 */
class BankStatementController extends Controller
{
    private const SESSION = 'stmt_import';
    private const FITUR = 'rekening_koran';

    public function index(Request $request, BankStatementService $svc, PermissionChecker $checker): View
    {
        $f = $request->validate(['bank_account_id' => ['sometimes', 'nullable', 'integer'], 'before_id' => ['sometimes', 'nullable', 'integer']]);
        [$rows, $next] = $svc->list(! empty($f['bank_account_id']) ? (int) $f['bank_account_id'] : null, ! empty($f['before_id']) ? (int) $f['before_id'] : null, 25);

        return view('pages.cashbank.statements.index', [
            'f' => $f, 'rows' => $rows, 'next' => $next, 'banks' => $this->banks(),
            'can' => ['create' => $checker->can($request->user(), self::FITUR, 'create'), 'delete' => $checker->can($request->user(), self::FITUR, 'delete')],
        ]);
    }

    /** Langkah 1. */
    public function create(): View
    {
        return view('pages.cashbank.statements.upload', ['banks' => $this->banks()]);
    }

    /** Langkah 1 -> 2: baca berkas, simpan baris sementara di sesi. */
    public function read(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'bank_account_id' => ['required', 'integer'], 'periode_mulai' => ['required', 'date'], 'periode_selesai' => ['required', 'date', 'after_or_equal:periode_mulai'],
            'saldo_awal' => ['required', 'regex:/^-?\d{1,15}(\.\d{1,4})?$/'], 'saldo_akhir' => ['required', 'regex:/^-?\d{1,15}(\.\d{1,4})?$/'],
            'berkas' => ['nullable', 'file', 'max:2048'], 'tempel' => ['nullable', 'string', 'max:500000'],
        ], [], ['bank_account_id' => 'rekening', 'periode_mulai' => 'periode mulai', 'periode_selesai' => 'periode selesai', 'saldo_awal' => 'saldo awal', 'saldo_akhir' => 'saldo akhir', 'berkas' => 'berkas']);

        // SA-11: batas ukuran berkas paket (berkas unggahan maupun teks tempelan)
        if ($request->file('berkas') || ! empty($d['tempel'])) {
            try {
                app(QuotaService::class)->assertFileSize(app(CurrentCompany::class)->id(), $request->file('berkas') ? (int) $request->file('berkas')->getSize() : strlen((string) $d['tempel']));
            } catch (QuotaException $e) {
                return back()->withInput()->withErrors(['berkas' => $e->getMessage()]);
            }
        }

        $content = $request->file('berkas') ? (string) file_get_contents($request->file('berkas')->getRealPath()) : (string) ($d['tempel'] ?? '');
        if (trim($content) === '') {
            return back()->withInput()->withErrors(['berkas' => 'Pilih berkas CSV atau tempel isinya.']);
        }

        $rows = StatementImport::parse($content);
        $header = $request->boolean('ada_judul', true);
        if (count($rows) - ($header ? 1 : 0) < 1) {
            return back()->withInput()->withErrors(['berkas' => 'Tidak ada baris data yang terbaca.']);
        }
        if (count($rows) > StatementImport::MAX_BARIS + 1) {
            return back()->withInput()->withErrors(['berkas' => 'Maksimal ' . StatementImport::MAX_BARIS . ' baris per rekening koran. Pecah per periode.']);
        }

        $request->session()->put(self::SESSION, [
            'meta' => ['bank_account_id' => (int) $d['bank_account_id'], 'periode_mulai' => $d['periode_mulai'], 'periode_selesai' => $d['periode_selesai'], 'saldo_awal' => $d['saldo_awal'], 'saldo_akhir' => $d['saldo_akhir'], 'ada_judul' => $header],
            'rows' => $rows,
        ]);

        return redirect()->route('web.cashbank.statements.map');
    }

    /** Langkah 2. */
    public function map(Request $request): View|RedirectResponse
    {
        $s = $request->session()->get(self::SESSION);
        if (! $s) {
            return redirect()->route('web.cashbank.statements.create')->with('error', 'Sesi impor habis. Mulai lagi dari langkah 1.');
        }
        $rows = $s['rows'];
        $header = $s['meta']['ada_judul'] ? array_shift($rows) : null;
        $cols = max(array_map('count', $s['rows']));
        $names = [];
        for ($i = 0; $i < $cols; $i++) {
            $names[$i] = ($header[$i] ?? '') !== '' ? "Kolom " . ($i + 1) . ': ' . $header[$i] : 'Kolom ' . ($i + 1);
        }

        return view('pages.cashbank.statements.map', [
            'meta' => $s['meta'], 'names' => $names, 'preview' => array_slice($rows, 0, 6), 'total' => count($rows),
            'guess' => $header ? StatementImport::guess($header) : array_fill_keys(['tanggal', 'deskripsi', 'debit', 'kredit', 'saldo', 'jumlah'], null),
            'bank' => $this->banks()[$s['meta']['bank_account_id']] ?? '—',
        ]);
    }

    /** Langkah 2 -> simpan. */
    public function store(Request $request, BankStatementService $svc): RedirectResponse
    {
        $s = $request->session()->get(self::SESSION);
        if (! $s) {
            return redirect()->route('web.cashbank.statements.create')->with('error', 'Sesi impor habis. Mulai lagi dari langkah 1.');
        }
        $in = $request->validate([
            'map' => ['required', 'array'], 'map.*' => ['nullable', 'integer', 'min:0'],
            'mode' => ['required', 'in:dua_kolom,satu_kolom'],
            'format_tanggal' => ['required', 'in:' . implode(',', array_keys(StatementImport::DATE_FORMATS))],
            'format_angka' => ['required', 'in:' . implode(',', array_keys(StatementImport::NUMBER_FORMATS))],
        ]);

        $rows = $s['rows'];
        if ($s['meta']['ada_judul']) {
            array_shift($rows);
        }
        $map = [];
        foreach (['tanggal', 'deskripsi', 'debit', 'kredit', 'saldo', 'jumlah'] as $k) {
            $map[$k] = isset($in['map'][$k]) && $in['map'][$k] !== '' ? (int) $in['map'][$k] : null;
        }

        try {
            $baris = StatementImport::mapRows($rows, $map, $in['format_tanggal'], $in['format_angka'], $in['mode']);
            $st = $svc->create($s['meta'] + ['sumber' => 'impor', 'baris' => $baris], $request->user());
        } catch (InvalidArgumentException|CashBankException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        $request->session()->forget(self::SESSION);

        return redirect()->route('web.cashbank.statements.show', $st['id'])->with('success', 'Rekening koran disimpan (' . count($baris) . ' baris).');
    }

    public function show(int $id, BankStatementService $svc, PermissionChecker $checker, Request $request): View
    {
        return view('pages.cashbank.statements.show', ['st' => $svc->show($id), 'canDelete' => $checker->can($request->user(), self::FITUR, 'delete')]);
    }

    public function destroy(Request $request, int $id, BankStatementService $svc): RedirectResponse
    {
        try {
            $svc->delete($id, $request->user());
        } catch (CashBankException $e) {
            return redirect()->route('web.cashbank.statements.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.cashbank.statements.index')->with('success', 'Rekening koran dihapus.');
    }

    /** Rekening bank aktif (bukan kas): id => "Bank - no. rekening". */
    private function banks(): array
    {
        return DB::table('bank_accounts')->where('company_id', app(CurrentCompany::class)->id())->where('is_kas', false)->where('is_aktif', true)->orderBy('nama_bank')
            ->get(['id', 'nama_bank', 'no_rekening'])->mapWithKeys(fn ($b) => [(int) $b->id => trim($b->nama_bank . ' ' . ($b->no_rekening ? "({$b->no_rekening})" : ''))])->all();
    }
}
