<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Controller;
use App\Models\BudgetRequest;
use App\Models\Division;
use App\Services\Ledger\Budgets\BudgetPlanReview;
use App\Services\Ledger\Budgets\BudgetPlanRevision;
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
 * RAB Tahunan berbasis item (format Excel RAB). Susun/ubah di sini; ajukan, setujui, tolak, tarik, lampiran, dan cetak memakai
 * route Pengajuan Anggaran (dokumen yang sama). Aturan ada di BudgetPlanService dan BudgetRequestService.
 */
class BudgetPlanController extends Controller
{
    use ResolvesAbilities;

    public const FITUR = 'pengajuan_anggaran';

    private const PER_HALAMAN = 25;

    private const KUNCI_ITEM = ['id', 'kategori', 'account_id', 'jenis_pengeluaran', 'uraian', 'spesifikasi', 'volume', 'satuan', 'harga_satuan', 'bulan_rencana', 'sumber_harga', 'is_online'];

    public function __construct(private BudgetPlanService $plans, private BudgetRequestService $workflow, private BudgetRequestMailer $mailer, private BudgetPlanRevision $revision)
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

        $rows = $this->workflow->listFor($user, $tab, BudgetRequest::TAHUNAN)->when($sebelum, fn ($q) => $q->where('id', '<', (int) $sebelum))
            ->limit(self::PER_HALAMAN + 1)->get();
        $berikutnya = $rows->count() > self::PER_HALAMAN ? $rows->get(self::PER_HALAMAN - 1)->id : null;
        $rows = $rows->take(self::PER_HALAMAN);

        return view('pages.budget-plans.index', [
            'rows' => $rows, 'tab' => $tab, 'tabs' => BudgetRequestController::TAB, 'berikutnya' => $berikutnya,
            'menunggu' => $this->workflow->waitingCount($user, BudgetRequest::TAHUNAN), 'can' => $this->abilities($request, self::FITUR),
            'status' => BudgetRequestController::STATUS,
            'divisi' => Division::query()->whereIn('id', $rows->pluck('division_id')->filter()->all())->get()->keyBy('id'),
            'nama' => $this->names($rows->pluck('created_by')->all()),
            'galat' => $v->fails() ? 'Pilihan tab atau halaman tidak valid.' : null,
        ]);
    }

    public function create(Request $request): View
    {
        return view('pages.budget-plans.form', $this->formData($request, null, [
            'tahun' => (int) now()->year + 1, 'cadangan_persen' => '10', 'items' => [], 'division_id' => $this->plans->divisionOf($request->user()),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $this->validated($request);

        try {
            $req = $this->plans->create($d, $request->user());
            if ($request->input('aksi') === 'ajukan') {
                return $this->afterSubmit($req->id, $request);
            }
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.ledger.budget-requests.show', $req->id)->with('success', 'RAB Tahunan disimpan sebagai draft.');
    }

    public function edit(Request $request, int $id): View|RedirectResponse
    {
        $req = BudgetRequest::query()->with('items')->where('jenis', BudgetRequest::TAHUNAN)->findOrFail($id);
        if (! $req->isEditable() && ! app(BudgetPlanReview::class)->mayReview($req, $request->user())) { // B31: reviewer boleh membuka form saat tahap review
            return redirect()->route('web.ledger.budget-requests.show', $id)->with('error', 'RAB ini tidak bisa diubah pada statusnya sekarang.');
        }

        return view('pages.budget-plans.form', $this->formData($request, $req, [
            'judul' => $req->judul, 'tahun' => $req->tahun, 'keterangan' => $req->keterangan, 'division_id' => $req->division_id,
            'cadangan_persen' => rtrim(rtrim((string) $req->cadangan_persen, '0'), '.'), 'items' => $this->plans->formRows($req),
        ]));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $d = $this->validated($request);

        try {
            $this->plans->update($id, $d, $request->user());
            if ($request->input('aksi') === 'ajukan') {
                return $this->afterSubmit($id, $request);
            }
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.ledger.budget-requests.show', $id)->with('success', 'RAB Tahunan diperbarui.');
    }

    /** Buat draft revisi dari RAB Tahunan yang sudah final, lalu buka form ubahnya. */
    public function revise(Request $request, int $id): RedirectResponse
    {
        try {
            $rev = $this->revision->create($id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.ledger.budget-requests.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.ledger.budget-plans.edit', $rev->id)
            ->with('success', "Revisi ke-{$rev->revisi_ke} dibuat sebagai draft. RAB lama tetap berlaku sampai revisi ini disetujui final.");
    }

    /** Akuntan/Owner (yang sedang bergiliran) mengisi kode akun per item. */
    public function assignAccounts(Request $request, int $id): RedirectResponse
    {
        $rows = collect((array) $request->input('akun', []))->filter(fn ($r) => is_array($r))
            ->map(fn ($r) => ['id' => (int) ($r['id'] ?? 0), 'account_id' => trim((string) ($r['account_id'] ?? '')), 'jenis_pengeluaran' => trim((string) ($r['jenis_pengeluaran'] ?? ''))])
            ->values()->all();

        try {
            $this->plans->assignAccounts($id, $rows, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.ledger.budget-requests.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.ledger.budget-requests.show', $id)->with('success', 'Kode akun disimpan.');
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
            ? "RAB Tahunan {$r->nomor} langsung disetujui (tidak ada tahap yang perlu persetujuan lain)."
            : "RAB Tahunan {$r->nomor} diajukan dan menunggu persetujuan.";

        return redirect()->route('web.ledger.budget-requests.show', $id)->with('success', $msg);
    }

    /** Validasi header + item. Item kosong dibuang; koma desimal diubah menjadi titik. */
    private function validated(Request $request): array
    {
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
        $request->merge(['items' => $items, 'cadangan_persen' => str_replace(',', '.', trim((string) $request->input('cadangan_persen', '0')))]);

        return $request->validate([
            'judul' => ['nullable', 'string', 'max:150'],
            'tahun' => ['required', 'integer', 'between:2000,2100'],
            'division_id' => ['nullable', 'integer'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'cadangan_persen' => ['nullable', 'regex:/^\d{1,3}(\.\d{1,4})?$/'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.kategori' => ['required', 'string', 'max:100'],
            'items.*.uraian' => ['required', 'string', 'max:255'],
            'items.*.volume' => ['required', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'items.*.harga_satuan' => ['required', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'items.*.bulan_rencana' => ['nullable', 'integer', 'between:1,12'],
            'items.*.satuan' => ['nullable', 'string', 'max:30'],
            'items.*.sumber_harga' => ['nullable', 'string', 'max:500'],
            'items.*.spesifikasi' => ['nullable', 'string', 'max:4000'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.account_id' => ['nullable', 'integer'],
            'items.*.jenis_pengeluaran' => ['nullable', 'string', 'max:100'],
            'items.*.is_online' => ['nullable', 'string', 'max:5'],
        ], [
            'items.required' => 'Isi minimal satu item.', 'items.min' => 'Isi minimal satu item.',
            'items.*.kategori.required' => 'Kategori wajib diisi pada setiap item.', 'items.*.uraian.required' => 'Uraian wajib diisi pada setiap item.',
            'items.*.volume.required' => 'Volume wajib diisi pada setiap item.', 'items.*.volume.regex' => 'Volume harus angka tanpa pemisah ribuan.',
            'items.*.harga_satuan.required' => 'Harga satuan wajib diisi pada setiap item.', 'items.*.harga_satuan.regex' => 'Harga satuan harus angka tanpa pemisah ribuan (contoh 1500000).',
            'cadangan_persen.regex' => 'Persen cadangan harus angka 0 sampai 100.',
        ]);
    }

    /** @return array<int,string> id pengguna => nama */
    private function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        return $ids === [] ? [] : DB::table('users')->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    private function formData(Request $request, ?BudgetRequest $req, array $row): array
    {
        $user = $request->user();

        return [
            'req' => $req, 'row' => $row, 'bulan' => BudgetController::BULAN, 'divisi' => $this->plans->divisionOptions($user),
            'bisaIsiAkun' => $this->plans->mayAssignAccounts($user), 'akun' => $this->plans->mayAssignAccounts($user) ? $this->plans->accountOptions() : [],
            'kategori' => $this->plans->categorySuggestions(),
        ];
    }
}
