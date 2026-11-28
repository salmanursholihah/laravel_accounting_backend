<?php

namespace App\Http\Controllers\Web\Accounting;

use App\Exceptions\PeriodCloseException;
use App\Http\Controllers\Controller;
use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use App\Services\Accounting\Periods\Close\FiscalYearCloseService;
use App\Services\Accounting\Periods\Close\PeriodCloseService;
use App\Services\Platform\Access\PermissionChecker;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Proses Akhir Bulan (UC-11) dan Tutup Tahun Buku (UC-12 s.d. UC-14), halaman Web.
 * Alur: daftar periode -> checklist periode (hanya baca) -> tutup (hak khusus tutup_periode; peringatan butuh centang konfirmasi, gagal memblokir).
 * Periode terakhir tahun buku hanya ditutup lewat Tutup Tahun; membuka kembali tahun butuh hak khusus buka_kunci_periode dan alasan.
 * Semua aturan ada di PeriodCloseService dan FiscalYearCloseService, sama dengan API.
 */
class PeriodCloseController extends Controller
{
    public function index(Request $request, PermissionChecker $checker): View
    {
        return view('pages.accounting.close.index', [
            'years' => FiscalYear::query()->with('periods')->orderBy('tahun')->get(),
            'canClose' => $checker->can($request->user(), 'khusus', 'tutup_periode'),
        ]);
    }

    public function period(Request $request, int $id, PeriodCloseService $svc, PermissionChecker $checker): View
    {
        $period = AccountingPeriod::query()->findOrFail($id);

        return view('pages.accounting.close.period', [
            'period' => $period, 'check' => $svc->check($period), 'logs' => $svc->logs($period),
            'canClose' => $checker->can($request->user(), 'khusus', 'tutup_periode'),
            'isLast' => (int) $period->bulan === 12,
        ]);
    }

    public function close(Request $request, int $id, PeriodCloseService $svc): RedirectResponse
    {
        try {
            $svc->close($id, $request->user(), $request->boolean('konfirmasi'));
        } catch (PeriodCloseException $e) {
            return redirect()->route('web.close.period', $id)->with('error', $e->getMessage());
        } catch (DomainException $e) {
            return redirect()->route('web.close.period', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.close.period', $id)->with('success', 'Periode ditutup dan dikunci.');
    }

    public function year(Request $request, int $id, FiscalYearCloseService $svc, PermissionChecker $checker): View
    {
        $fy = FiscalYear::query()->findOrFail($id);

        try {
            $preview = $svc->preview($id);
        } catch (DomainException $e) {
            // tahun yang sudah ditutup mungkin tidak punya pratinjau; tampilkan halaman tanpa checklist
            if ($fy->status !== 'closed') {
                throw $e;
            }
            $preview = [];
        }

        return view('pages.accounting.close.year', [
            'fy' => $fy, 'preview' => $preview,
            'canClose' => $checker->can($request->user(), 'khusus', 'tutup_periode'),
            'canReopen' => $checker->can($request->user(), 'khusus', 'buka_kunci_periode'),
        ]);
    }

    public function closeYear(Request $request, int $id, FiscalYearCloseService $svc): RedirectResponse
    {
        try {
            $r = $svc->close($id, $request->user(), $request->boolean('konfirmasi'));
        } catch (DomainException $e) {
            return redirect()->route('web.close.year', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.close.year', $id)->with('success', "Tahun buku {$r['tahun']} ditutup." . ($r['tahun_berikutnya_dibuat'] ? ' Tahun buku berikutnya dibuat.' : ''));
    }

    public function reopenYear(Request $request, int $id, FiscalYearCloseService $svc): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:400']], [], ['alasan' => 'alasan']);

        try {
            $r = $svc->reopen($id, $request->user(), $d['alasan']);
        } catch (DomainException $e) {
            return redirect()->route('web.close.year', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.close.year', $id)->with('success', "Tahun buku {$r['tahun']} dibuka kembali; jurnal penutup dibalik.");
    }
}
