<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\BudgetRequest;
use App\Services\Ledger\Budgets\BudgetPlanRealization;
use App\Services\Ledger\Budgets\BudgetPlanService;
use App\Services\Ledger\Budgets\BudgetRequestAttachmentService;
use App\Services\Ledger\Budgets\BudgetRequestImpact;
use App\Services\Ledger\Budgets\BudgetRequestMailer;
use App\Services\Ledger\Budgets\BudgetRequestPrinter;
use App\Services\Ledger\Budgets\BudgetRequestService;
use App\Support\Web\ResolvesAbilities;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Pengajuan Anggaran (RAB): susun, ajukan, lalu disetujui bertahap (Akuntan, kemudian Owner sebagai final).
 * Semua aturan ada di BudgetRequestService; controller hanya validasi input dan memilih tampilan.
 * Hak fitur `pengajuan_anggaran` mengatur siapa boleh membuka/menyusun; hak MEMUTUSKAN ditentukan role tahap (config/rab.php).
 */
class BudgetRequestController extends Controller
{
    use ResolvesAbilities;

    public const FITUR = 'pengajuan_anggaran';

    public const TAB = ['menunggu' => 'Menunggu saya', 'diajukan' => 'Diajukan saya', 'semua' => 'Semua'];

    public const STATUS = [
        BudgetRequest::DRAFT => ['draft', 'Draft'],
        BudgetRequest::MENUNGGU => ['pending', 'Menunggu persetujuan'],
        BudgetRequest::DISETUJUI => ['posted', 'Disetujui'],
        BudgetRequest::DITOLAK => ['bad', 'Ditolak'],
    ];

    private const PER_HALAMAN = 25;

    public function __construct(private BudgetRequestService $service, private BudgetRequestMailer $mailer, private BudgetRequestAttachmentService $attachments, private BudgetRequestImpact $impact, private BudgetPlanService $plans)
    {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $role = $this->service->roleNameOf($user);
        $penyetuju = in_array($role, array_column((array) config('rab.steps'), 'role'), true);

        $v = Validator::make($request->query(), ['tab' => ['nullable', 'in:menunggu,diajukan,semua'], 'sebelum' => ['nullable', 'integer', 'min:1']]);
        $tab = $v->fails() ? ($penyetuju ? 'menunggu' : 'diajukan') : ($v->validated()['tab'] ?? ($penyetuju ? 'menunggu' : 'diajukan'));
        $sebelum = $v->fails() ? null : ($v->validated()['sebelum'] ?? null);

        $rows = $this->service->listFor($user, $tab)->when($sebelum, fn ($q) => $q->where('id', '<', (int) $sebelum))
            ->limit(self::PER_HALAMAN + 1)->get();
        $berikutnya = $rows->count() > self::PER_HALAMAN ? $rows->get(self::PER_HALAMAN - 1)->id : null;
        $rows = $rows->take(self::PER_HALAMAN);

        return view('pages.budget-requests.index', [
            'rows' => $rows, 'tab' => $tab, 'tabs' => self::TAB, 'berikutnya' => $berikutnya, 'menunggu' => $this->service->waitingCount($user),
            'can' => $this->abilities($request, self::FITUR), 'status' => self::STATUS,
            'nama' => $this->names($rows->pluck('created_by')->merge($rows->pluck('diajukan_oleh'))->all()),
            'galat' => $v->fails() ? 'Pilihan tab atau halaman tidak valid.' : null,
        ]);
    }

    public function create(): View
    {
        return view('pages.budget-requests.form', $this->formData(null, ['tahun' => (int) now()->year, 'lines' => []]));
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $this->validated($request);

        try {
            $req = $this->service->create($d, $request->user());
            if ($request->input('aksi') === 'ajukan') {
                return $this->afterSubmit($req->id, $request);
            }
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.ledger.budget-requests.show', $req->id)->with('success', 'RAB disimpan sebagai draft.');
    }

    public function show(Request $request, int $id): View
    {
        $req = BudgetRequest::query()->with(['lines', 'items', 'approvals'])->findOrFail($id);
        $tahunan = in_array($req->jenis, [BudgetRequest::TAHUNAN, BudgetRequest::BULANAN], true);
        $akun = Account::query()->whereIn('id', $req->lines->pluck('account_id'))->get()->keyBy('id');
        $aktif = $this->service->activeStep($req);
        $lampiran = $this->attachments->list($req);

        return view('pages.budget-requests.show', [
            'req' => $req, 'akun' => $akun, 'bulan' => BudgetController::BULAN, 'status' => self::STATUS,
            'act' => $this->service->actionsFor($req, $request->user()), 'aktif' => $aktif,
            'akhir' => $aktif !== null && ! $req->approvals->contains(fn ($s) => $s->ronde === $req->ronde && $s->urutan > $aktif->urutan && $s->status === 'menunggu'),
            'riwayat' => $req->approvals->groupBy('ronde')->sortKeysDesc(),
            'lampiran' => $lampiran,
            'bisaCetak' => app(\App\Services\Platform\Access\PermissionChecker::class)->can($request->user(), self::FITUR, 'print'),
            'dampak' => $req->status === BudgetRequest::DISETUJUI || $req->jenis !== BudgetRequest::RINGKAS ? [] : $this->impact->forRequest($req),
            'plan' => $tahunan ? $this->plans->showData($req, $request->user()) + $this->realisasi($req) : null,
            'bisaMonitor' => app(\App\Services\Platform\Access\PermissionChecker::class)->can($request->user(), 'monitor_anggaran', 'view'),
            'bisaBuat' => app(\App\Services\Platform\Access\PermissionChecker::class)->can($request->user(), self::FITUR, 'create'),
            'nama' => $this->names([$req->created_by, $req->diajukan_oleh, ...$req->approvals->pluck('keputusan_oleh')->all(), ...$lampiran->pluck('created_by')->all()]),
        ]);
    }

    /** Angka tambahan halaman detail: realisasi bulanan (RAB Tahunan final) atau perbandingan dengan RAB Tahunan acuan (RAB Bulanan). @return array<string,mixed> */
    private function realisasi(BudgetRequest $req): array
    {
        $r = app(BudgetPlanRealization::class);
        if ($req->jenis === BudgetRequest::TAHUNAN) {
            return $req->status === BudgetRequest::DISETUJUI && ! $req->isSuperseded() ? ['realisasi' => $r->forPlan($req)] : [];
        }

        return ['banding' => $r->forMonthly($req)];
    }

    /** PDF RAB. Tampil di tab baru (inline); tambahkan ?unduh=1 untuk mengunduh. Butuh hak 'print'. */
    public function print(Request $request, BudgetRequestPrinter $printer, int $id): \Illuminate\Http\Response
    {
        $req = BudgetRequest::query()->findOrFail($id);
        $pdf = $printer->pdf($req, $request->user());
        $mode = $request->boolean('unduh') ? 'attachment' : 'inline';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$mode}; filename=\"{$printer->filename($req)}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function edit(int $id): View|RedirectResponse
    {
        $req = BudgetRequest::query()->with('lines')->findOrFail($id);
        if ($req->jenis === BudgetRequest::TAHUNAN) {
            return redirect()->route('web.ledger.budget-plans.edit', $id);
        }
        if ($req->jenis === BudgetRequest::BULANAN) {
            return redirect()->route('web.ledger.budget-monthly.edit', $id);
        }
        if (! $req->isEditable()) {
            return redirect()->route('web.ledger.budget-requests.show', $id)->with('error', 'RAB ini tidak bisa diubah pada statusnya sekarang.');
        }

        return view('pages.budget-requests.form', $this->formData($req, [
            'judul' => $req->judul, 'tahun' => $req->tahun, 'keterangan' => $req->keterangan,
            'lines' => $req->lines->map(fn ($l) => ['account_id' => $l->account_id, 'periode' => $l->periode, 'nominal' => rtrim(rtrim((string) $l->nominal, '0'), '.'), 'catatan' => $l->catatan])->all(),
        ]));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        if (BudgetRequest::query()->whereKey($id)->where('jenis', '!=', BudgetRequest::RINGKAS)->exists()) {
            return redirect()->route('web.ledger.budget-requests.show', $id)->with('error', 'Jenis RAB ini diubah lewat menunya sendiri.');
        }
        $d = $this->validated($request);

        try {
            $this->service->update($id, $d, $request->user());
            if ($request->input('aksi') === 'ajukan') {
                return $this->afterSubmit($id, $request);
            }
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.ledger.budget-requests.show', $id)->with('success', 'RAB diperbarui.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        try {
            $this->service->delete($id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.ledger.budget-requests.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.ledger.budget-requests.index')->with('success', 'Draft RAB dihapus.');
    }

    public function submit(Request $request, int $id): RedirectResponse
    {
        return $this->afterSubmit($id, $request);
    }

    public function withdraw(Request $request, int $id): RedirectResponse
    {
        return $this->run($id, fn () => $this->service->withdraw($id, $request->user()), 'Pengajuan ditarik. RAB kembali menjadi draft.');
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['catatan' => ['nullable', 'string', 'max:500']]);

        return $this->run($id, function () use ($id, $request, $d) {
            $r = $this->service->approve($id, $request->user(), $d['catatan'] ?? null);
            $this->mailer->notify($r, $request->user());

            return $r->status === BudgetRequest::DISETUJUI ? ($r->jenis === BudgetRequest::RINGKAS ? 'approved_final_ringkas' : 'approved_final') : 'approved_step';
        }, null, [
            'approved_final' => 'Persetujuan final diberikan.',
            'approved_final_ringkas' => 'Persetujuan final diberikan. Anggaran sudah diterapkan ke menu Anggaran.',
            'approved_step' => 'Disetujui. RAB diteruskan ke tahap berikutnya.',
        ]);
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:500']], ['alasan.required' => 'Alasan penolakan wajib diisi.']);

        return $this->run($id, function () use ($id, $request, $d) {
            $r = $this->service->reject($id, $request->user(), $d['alasan']);
            $this->mailer->notify($r, $request->user());
        }, 'RAB ditolak dan dikembalikan ke pengaju.');
    }

    // ------------------------------------------------------------------

    private function afterSubmit(int $id, Request $request): RedirectResponse
    {
        try {
            $r = $this->service->submit($id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.ledger.budget-requests.show', $id)->with('error', $e->getMessage());
        }
        $this->mailer->notify($r, $request->user());

        $msg = $r->status === BudgetRequest::DISETUJUI
            ? "RAB {$r->nomor} langsung disetujui dan diterapkan (tidak ada tahap yang perlu persetujuan lain)."
            : "RAB {$r->nomor} diajukan dan menunggu persetujuan.";

        return redirect()->route('web.ledger.budget-requests.show', $id)->with('success', $msg);
    }

    /** @param string|null $ok pesan sukses tetap; atau $map[kunci hasil closure] */
    private function run(int $id, callable $fn, ?string $ok, array $map = []): RedirectResponse
    {
        try {
            $res = $fn();
        } catch (DomainException $e) {
            return redirect()->route('web.ledger.budget-requests.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.ledger.budget-requests.show', $id)->with('success', $ok ?? ($map[$res] ?? 'Selesai.'));
    }

    /** Validasi header + baris. Baris kosong dibuang; koma desimal diubah menjadi titik. */
    private function validated(Request $request): array
    {
        $lines = collect((array) $request->input('lines', []))
            ->filter(fn ($l) => is_array($l))
            ->map(fn ($l) => [
                'account_id' => trim((string) ($l['account_id'] ?? '')), 'periode' => trim((string) ($l['periode'] ?? '')),
                'nominal' => str_replace(',', '.', trim((string) ($l['nominal'] ?? ''))), 'catatan' => trim((string) ($l['catatan'] ?? '')),
            ])
            ->filter(fn ($l) => $l['account_id'] !== '' || $l['nominal'] !== '' || $l['catatan'] !== '' || $l['periode'] !== '')
            ->values()->all();
        $request->merge(['lines' => $lines]);

        return $request->validate([
            'judul' => ['required', 'string', 'max:150'],
            'tahun' => ['required', 'integer', 'between:2000,2100'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.account_id' => ['required', 'integer'],
            'lines.*.periode' => ['required', 'integer', 'between:1,12'],
            'lines.*.nominal' => ['required', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'lines.*.catatan' => ['nullable', 'string', 'max:255'],
        ], [
            'lines.required' => 'Isi minimal satu baris anggaran.', 'lines.min' => 'Isi minimal satu baris anggaran.',
            'lines.*.account_id.required' => 'Akun wajib dipilih pada setiap baris.',
            'lines.*.periode.required' => 'Bulan wajib dipilih pada setiap baris.',
            'lines.*.nominal.required' => 'Nominal wajib diisi pada setiap baris.',
            'lines.*.nominal.regex' => 'Nominal harus angka tanpa pemisah ribuan (contoh 1500000 atau 1500000.50).',
        ]);
    }

    /** @return array<int,string> id pengguna => nama (untuk tampilan pembuat, pengaju, dan pemutus). */
    private function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        return $ids === [] ? [] : DB::table('users')->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    private function formData(?BudgetRequest $req, array $row): array
    {
        return [
            'req' => $req, 'row' => $row, 'bulan' => BudgetController::BULAN,
            'akun' => Account::query()->where('is_header', false)->where('is_aktif', true)->whereIn('tipe', BudgetController::TIPE_AKUN)->orderBy('kode')->get()
                ->mapWithKeys(fn (Account $a) => [$a->id => "{$a->kode} - {$a->nama}"])->all(),
        ];
    }
}
