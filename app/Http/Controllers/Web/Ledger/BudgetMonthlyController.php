<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Controller;
use App\Models\BudgetRequest;
use App\Models\Division;
use App\Services\Ledger\Budgets\BudgetMonthlyService;
use App\Services\Ledger\Budgets\BudgetPlanService;
use App\Services\Ledger\Budgets\BudgetRequestMailer;
use App\Services\Ledger\Budgets\BudgetRequestService;
use App\Support\Web\ResolvesAbilities;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * RAB Bulanan: pilih item dari RAB Tahunan final divisi (sekali pakai) dan/atau tambah item di luar RAB. Susun/ubah di sini;
 * ajukan, setujui, tolak, tarik, lampiran memakai route Pengajuan Anggaran (dokumen yang sama). Aturan ada di BudgetMonthlyService.
 */
class BudgetMonthlyController extends Controller
{
    use ResolvesAbilities;

    public const FITUR = 'pengajuan_anggaran';

    private const PER_HALAMAN = 25;

    private const KUNCI_ITEM = ['id', 'kategori', 'account_id', 'jenis_pengeluaran', 'uraian', 'spesifikasi', 'volume', 'satuan', 'harga_satuan', 'sumber_harga', 'is_online'];

    public function __construct(private BudgetMonthlyService $monthly, private BudgetPlanService $plans, private BudgetRequestService $workflow, private BudgetRequestMailer $mailer)
    {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $role = $this->workflow->roleNameOf($user);
        $penyetuju = in_array($role, array_column((array) config('rab.steps'), 'role'), true);
        $default = $penyetuju ? 'menunggu' : 'diajukan';

        $v = Validator::make($request->query(), ['tab' => ['nullable', 'in:menunggu,diajukan,semua'], 'sebelum' => ['nullable', 'integer', 'min:1']]);
        $tab = $v->fails() ? $default : ($v->validated()['tab'] ?? $default);
        $sebelum = $v->fails() ? null : ($v->validated()['sebelum'] ?? null);

        $rows = $this->workflow->listFor($user, $tab, BudgetRequest::BULANAN)->when($sebelum, fn ($q) => $q->where('id', '<', (int) $sebelum))
            ->limit(self::PER_HALAMAN + 1)->get();
        $berikutnya = $rows->count() > self::PER_HALAMAN ? $rows->get(self::PER_HALAMAN - 1)->id : null;
        $rows = $rows->take(self::PER_HALAMAN);

        return view('pages.budget-monthly.index', [
            'rows' => $rows, 'tab' => $tab, 'tabs' => BudgetRequestController::TAB, 'berikutnya' => $berikutnya,
            'menunggu' => $this->workflow->waitingCount($user, BudgetRequest::BULANAN), 'can' => $this->abilities($request, self::FITUR),
            'status' => BudgetRequestController::STATUS, 'bulan' => BudgetController::BULAN,
            'divisi' => Division::query()->whereIn('id', $rows->pluck('division_id')->filter()->all())->get()->keyBy('id'),
            'nama' => $this->names($rows->pluck('created_by')->all()),
            'galat' => $v->fails() ? 'Pilihan tab atau halaman tidak valid.' : null,
        ]);
    }

    /** Langkah 1: pilih divisi dan tahun (GET). Langkah 2: form berisi item RAB Tahunan yang masih bebas. */
    public function create(Request $request): View
    {
        $user = $request->user();
        $divisi = $this->plans->divisionOptions($user);
        $own = $this->plans->divisionOf($user);
        $divId = $this->plans->mayChooseDivision($user) ? (int) $request->query('division_id', $own ?? 0) : (int) ($own ?? 0);
        if (! isset($divisi[$divId])) {
            $divId = count($divisi) === 1 ? (int) array_key_first($divisi) : 0;
        }
        $tahunList = $divId ? $this->monthly->yearsFor($divId) : [];
        $tahun = (int) $request->query('tahun', $tahunList[0] ?? 0);
        $plan = $divId && in_array($tahun, $tahunList, true) ? $this->monthly->activePlan($divId, $tahun) : null;

        return view('pages.budget-monthly.form', $this->formData($user, null, $plan, [
            'division_id' => $divId, 'tahun' => $tahun, 'bulan' => (int) now()->month, 'keterangan' => null, 'chosen' => [], 'extra' => [],
        ]) + ['divisi' => $divisi, 'tahunList' => $tahunList]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $this->validated($request);

        try {
            $req = $this->monthly->create($d, $request->user());
            if ($request->input('aksi') === 'ajukan') {
                return $this->afterSubmit($req->id, $request);
            }
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.ledger.budget-requests.show', $req->id)->with('success', 'RAB Bulanan disimpan sebagai draft.');
    }

    public function edit(Request $request, int $id): View|RedirectResponse
    {
        $req = BudgetRequest::query()->with('items')->where('jenis', BudgetRequest::BULANAN)->findOrFail($id);
        if (! $req->isEditable()) {
            return redirect()->route('web.ledger.budget-requests.show', $id)->with('error', 'RAB ini tidak bisa diubah pada statusnya sekarang.');
        }
        $plan = BudgetRequest::query()->find($req->rab_tahunan_id);

        return view('pages.budget-monthly.form', $this->formData($request->user(), $req, $plan, [
            'division_id' => $req->division_id, 'tahun' => $req->tahun, 'bulan' => $req->bulan, 'keterangan' => $req->keterangan,
            'chosen' => $this->monthly->chosenPlanItems($req), 'extra' => $this->monthly->extraRows($req),
        ]) + ['divisi' => [], 'tahunList' => []]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $d = $this->validated($request);

        try {
            $this->monthly->update($id, $d, $request->user());
            if ($request->input('aksi') === 'ajukan') {
                return $this->afterSubmit($id, $request);
            }
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.ledger.budget-requests.show', $id)->with('success', 'RAB Bulanan diperbarui.');
    }

    // ------------------------------------------------------------------

    private function afterSubmit(int $id, Request $request): RedirectResponse
    {
        try {
            $r = $this->workflow->submit($id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.ledger.budget-requests.show', $id)->with('error', $e->getMessage());
        }
        $this->mailer->notify($r, $request->user());

        $msg = $r->status === BudgetRequest::DISETUJUI
            ? "RAB Bulanan {$r->nomor} langsung disetujui dan ditambahkan ke Anggaran (tidak ada tahap yang perlu persetujuan lain)."
            : "RAB Bulanan {$r->nomor} diajukan dan menunggu persetujuan.";

        return redirect()->route('web.ledger.budget-requests.show', $id)->with('success', $msg);
    }

    /** Header divalidasi di sini; isi item divalidasi menyeluruh oleh service (pesan galat per item). */
    private function validated(Request $request): array
    {
        $h = $request->validate([
            'division_id' => ['nullable', 'integer'],
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
            'bulan' => ['required', 'integer', 'between:1,12'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ], ['bulan.required' => 'Pilih bulan RAB Bulanan.']);

        $plan = [];
        foreach ((array) $request->input('plan', []) as $pid => $p) {
            if (is_array($p) && ($p['pilih'] ?? '') === '1') {
                $plan[] = [
                    'plan_item_id' => (int) $pid,
                    'volume' => str_replace(',', '.', trim((string) ($p['volume'] ?? ''))),
                    'harga_satuan' => str_replace(',', '.', trim((string) ($p['harga_satuan'] ?? ''))),
                ];
            }
        }

        $items = collect((array) $request->input('items', []))->filter(fn ($i) => is_array($i))
            ->map(function ($i) {
                $o = [];
                foreach (self::KUNCI_ITEM as $k) {
                    $o[$k] = trim((string) ($i[$k] ?? ''));
                }
                foreach (['volume', 'harga_satuan'] as $k) {
                    $o[$k] = str_replace(',', '.', $o[$k]);
                }

                return $o;
            })
            ->filter(fn ($i) => $i['kategori'] !== '' || $i['uraian'] !== '' || $i['harga_satuan'] !== '' || $i['spesifikasi'] !== '' || $i['sumber_harga'] !== '')
            ->values()->all();

        return $h + ['plan' => $plan, 'items' => $items];
    }

    /** @return array<int,string> id pengguna => nama */
    private function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        return $ids === [] ? [] : DB::table('users')->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    private function formData($user, ?BudgetRequest $req, ?BudgetRequest $plan, array $row): array
    {
        $bisa = $this->plans->mayAssignAccounts($user);

        return [
            'req' => $req, 'plan' => $plan, 'row' => $row, 'bulan' => BudgetController::BULAN,
            'tersedia' => $plan ? $this->monthly->availableItems($plan) : collect(),
            'bisaIsiAkun' => $bisa, 'akun' => $bisa ? $this->plans->accountOptions() : [], 'kategori' => $this->plans->categorySuggestions(),
        ];
    }
}
