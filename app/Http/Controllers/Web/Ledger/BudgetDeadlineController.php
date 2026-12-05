<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Controller;
use App\Models\BudgetDeadline;
use App\Models\BudgetDeadlineOpening;
use App\Models\Division;
use App\Services\Ledger\Budgets\BudgetDeadlineService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Penutupan usulan RAB per tahun (B31 tahap 1). Hanya pengelola (Owner/Admin, config rab.penutupan.pengelola). */
class BudgetDeadlineController extends Controller
{
    public function __construct(private BudgetDeadlineService $deadlines)
    {
    }

    public function index(Request $request): View
    {
        $this->authorizeManage($request);

        $divisi = Division::query()->orderBy('kode')->get()->keyBy('id');

        return view('pages.budget-deadlines.index', [
            'rows' => BudgetDeadline::query()->orderByDesc('tahun')->get(),
            'bukaKembali' => BudgetDeadlineOpening::query()->orderByDesc('tahun')->orderByDesc('id')->get(),
            'divisi' => $divisi,
            'divisiAktif' => $divisi->where('is_aktif', true),
            'tahunDefault' => (int) now()->year + 1,
            'hariIni' => now()->startOfDay(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);
        $d = $request->validate([
            'tahun' => ['required', 'integer', 'between:2000,2100'],
            'buka_pada' => ['nullable', 'date_format:Y-m-d'],
            'tutup_pada' => ['required', 'date_format:Y-m-d'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ], ['tutup_pada.required' => 'Tanggal tutup wajib diisi.']);

        try {
            $this->deadlines->save((int) $d['tahun'], $d['buka_pada'] ?? null, $d['tutup_pada'], $d['catatan'] ?? null, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.ledger.budget-deadlines.index')->with('success', "Deadline usulan RAB {$d['tahun']} disimpan.");
    }

    public function reopen(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);
        $d = $request->validate([
            'division_id' => ['required', 'integer'],
            'tahun' => ['required', 'integer', 'between:2000,2100'],
            'sampai' => ['required', 'date_format:Y-m-d'],
            'alasan' => ['required', 'string', 'max:255'],
        ], ['alasan.required' => 'Alasan membuka kembali wajib diisi.']);

        try {
            $this->deadlines->reopen((int) $d['division_id'], (int) $d['tahun'], $d['sampai'], $d['alasan'], $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.ledger.budget-deadlines.index')->with('success', 'Divisi dibuka kembali.');
    }

    public function revoke(Request $request, int $id): RedirectResponse
    {
        $this->authorizeManage($request);

        try {
            $this->deadlines->revokeOpening($id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.ledger.budget-deadlines.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.ledger.budget-deadlines.index')->with('success', 'Pembukaan kembali dicabut.');
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless($this->deadlines->mayManage($request->user()), 403, 'Hanya Owner atau Admin yang boleh mengatur penutupan usulan RAB.');
    }
}
