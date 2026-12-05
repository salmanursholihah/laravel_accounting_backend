<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Controller;
use App\Services\Ledger\Budgets\BudgetRecapExport;
use App\Services\Ledger\Budgets\BudgetRecapService;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Rekap gabungan RAB Tahunan final (B31 tahap 3). Hanya baca. Lihat BudgetRecapService untuk aturan cakupan. */
class BudgetRecapController extends Controller
{
    public const FITUR = 'pengajuan_anggaran';

    public function __construct(private BudgetRecapService $recap, private BudgetRecapExport $export, private CurrentCompany $current)
    {
    }

    public function index(Request $request): View
    {
        [$tahun, $div] = $this->filters($request);
        $user = $request->user();

        return view('pages.budget-recap.index', [
            'r' => $this->recap->build($tahun, $div, $user), 'tahun' => $tahun, 'divisi' => $div,
            'tahunOpsi' => $this->recap->years(), 'divisiOpsi' => $this->recap->divisionOptions($user), 'bulan' => BudgetRecapService::BULAN,
            'lintas' => $this->recap->scopeFor($user) === null,
            'bisaCetak' => app(\App\Services\Platform\Access\PermissionChecker::class)->can($user, self::FITUR, 'print'),
        ]);
    }

    /** PDF: tampil di tab baru; ?unduh=1 untuk mengunduh. Butuh hak 'print'. */
    public function pdf(Request $request): \Illuminate\Http\Response
    {
        [$tahun, $div] = $this->filters($request);
        $user = $request->user();
        $r = $this->recap->build($tahun, $div, $user);
        $label = $div ? ($this->recap->divisionOptions($user)->firstWhere('id', $div)?->nama) : null;
        $mode = $request->boolean('unduh') ? 'attachment' : 'inline';

        return response($this->export->pdf($r, $user, $label), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$mode}; filename=\"" . $this->export->filename($tahun, 'pdf') . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function excel(Request $request): BinaryFileResponse
    {
        [$tahun, $div] = $this->filters($request);
        $path = $this->export->xlsx($this->recap->build($tahun, $div, $request->user()));

        return response()->download($path, $this->export->filename($tahun, 'xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** @return array{0:int,1:?int} */
    private function filters(Request $request): array
    {
        $f = $request->validate([
            'tahun' => ['sometimes', 'nullable', 'integer', 'between:2000,2100'],
            'divisi' => ['sometimes', 'nullable', 'integer', Rule::exists('divisions', 'id')->where('company_id', $this->current->id())],
        ]);

        return [(int) ($f['tahun'] ?? now()->year), ($f['divisi'] ?? null) ? (int) $f['divisi'] : null];
    }
}
