<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetTransfer;
use App\Services\Ledger\Budgets\BudgetTransferService;
use App\Support\Web\ResolvesAbilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Transfer Anggaran: memindahkan nominal antar baris anggaran aktif. Daftar, buat, dan batalkan. */
class BudgetTransferController extends Controller
{
    use ResolvesAbilities;

    public function __construct(private BudgetTransferService $service)
    {
    }

    public function index(Request $request): View
    {
        return view('pages.budget-transfers.index', [
            'rows' => BudgetTransfer::query()->orderByDesc('tanggal')->orderByDesc('id')->limit(200)->get(),
            'labels' => $this->labels(false),
            'can' => $this->abilities($request, 'transfer_anggaran'),
        ]);
    }

    public function create(): View
    {
        return view('pages.budget-transfers.form', ['labels' => $this->labels(true), 'row' => ['tanggal' => now()->toDateString()]]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'tanggal' => ['required', 'date'],
            'budget_asal_id' => ['required', 'integer'],
            'budget_tujuan_id' => ['required', 'integer', 'different:budget_asal_id'],
            'nominal' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->service->create($d, $request->user());
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.ledger.budget-transfers.index')->with('success', 'Transfer anggaran disimpan.');
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        try {
            $this->service->cancel($id, $request->user());
        } catch (\DomainException $e) {
            return redirect()->route('web.ledger.budget-transfers.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.ledger.budget-transfers.index')->with('success', 'Transfer anggaran dibatalkan.');
    }

    /** @return array<int,string> Label baris anggaran: nama, tahun/bulan, akun. */
    private function labels(bool $hanyaAktif): array
    {
        $akun = Account::query()->get()->keyBy('id');

        return Budget::query()->when($hanyaAktif, fn ($q) => $q->where('is_aktif', true))->orderBy('nama')->orderBy('tahun')->orderBy('periode')->get()
            ->mapWithKeys(function (Budget $b) use ($akun) {
                $a = $akun->get($b->account_id);
                $bln = BudgetController::BULAN[$b->periode] ?? $b->periode;
                $nom = number_format((float) $b->nominal, 2, ',', '.');

                return [$b->id => "{$b->nama} · {$b->tahun} {$bln} · " . ($a ? "{$a->kode} {$a->nama}" : '?') . " · Rp {$nom}"];
            })->all();
    }
}
