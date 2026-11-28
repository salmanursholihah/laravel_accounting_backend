<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRule;
use App\Services\Accounting\Approval\ApprovalService;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Accounting\Posting\PostingOrchestrator;
use App\Services\Hr\Payroll\PayrollService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\LookupOptions;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Pencatatan Gaji (UC-19), halaman Web. Satu dokumen = satu periode gaji, satu baris per karyawan.
 * Aturan bisnis ada di PayrollService dan PayrollPostingHandler; controller ini hanya merangkai formulir, hak akses, dan pesan galat.
 * Komponen gaji (tunjangan/potongan) diambil dari komponen tetap tiap karyawan; pengaturan komponen per baris belum ada di Web.
 * Alur: Draft -> Posting -> Void (dengan jalur persetujuan bila aturan approval berlaku), sama dengan dokumen lain.
 */
class PayrollRunController extends Controller
{
    private const DOC = 'payroll_run';
    private const FITUR = 'pencatatan_gaji';
    private const ATTR = [
        'tanggal' => 'tanggal', 'periode_gaji' => 'periode gaji', 'tanggal_bayar' => 'tanggal bayar',
        'rekening_pembayaran_id' => 'rekening pembayaran', 'memo' => 'memo',
        'lines.*.employee_id' => 'karyawan baris', 'lines.*.gaji_pokok' => 'gaji pokok baris',
    ];

    public function index(Request $request, PayrollService $svc, PermissionChecker $checker): View
    {
        $f = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:draft,pending_approval,posted,void'],
            'periode_gaji' => ['sometimes', 'nullable', 'date_format:Y-m'],
            'before_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        $res = $svc->list(array_filter($f, fn ($v) => $v !== null && $v !== '') + ['limit' => 25]);

        return view('pages.hr.payroll.index', [
            'f' => $f, 'rows' => $res['data'], 'next' => $res['next_before_id'],
            'canCreate' => $checker->can($request->user(), self::FITUR, 'create'),
        ]);
    }

    public function create(LookupOptions $lookup): View
    {
        return $this->form(null, false, $lookup);
    }

    public function store(Request $request, PayrollService $svc): RedirectResponse
    {
        $data = $this->input($request, $svc);

        try {
            $d = $svc->create($data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.hr.payroll.show', $d->getKey())->with('success', 'Pencatatan Gaji disimpan sebagai Draft.');
    }

    public function show(Request $request, int $id, PayrollService $svc, PostingHandlerRegistry $handlers, PermissionChecker $checker, LookupOptions $lookup): View
    {
        $d = $this->load($svc, $id);
        $model = $handlers->get(self::DOC)->find($id);
        $u = $request->user();
        $draft = $d['status'] === 'draft';

        return view('pages.hr.payroll.show', [
            'd' => $d, 'banks' => $lookup->bankAccounts(false),
            'can' => [
                'update' => $draft && $checker->can($u, self::FITUR, 'update', $model),
                'delete' => $draft && $checker->can($u, self::FITUR, 'delete', $model),
                'post' => $draft && $checker->can($u, self::FITUR, 'post', $model),
                'void' => $d['status'] === 'posted' && $checker->can($u, self::FITUR, 'void', $model),
            ],
        ]);
    }

    public function edit(int $id, PayrollService $svc, LookupOptions $lookup): View|RedirectResponse
    {
        $d = $this->load($svc, $id);
        if ($d['status'] !== 'draft') {
            return redirect()->route('web.hr.payroll.show', $id)->with('error', 'Hanya dokumen Draft yang bisa diubah.');
        }

        return $this->form($d, true, $lookup);
    }

    public function update(Request $request, int $id, PayrollService $svc): RedirectResponse
    {
        $data = $this->input($request, $svc);

        try {
            $svc->update($id, $data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.hr.payroll.show', $id)->with('success', 'Pencatatan Gaji diperbarui.');
    }

    public function destroy(Request $request, int $id, PayrollService $svc): RedirectResponse
    {
        try {
            $svc->delete($id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.hr.payroll.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.hr.payroll.index')->with('success', 'Draft dihapus.');
    }

    /** Posting memakai jalur yang sama dengan API: bila aturan approval berlaku, dokumen diajukan, bukan diposting. */
    public function post(Request $request, int $id, PostingOrchestrator $orchestrator, ApprovalService $approvals, PostingHandlerRegistry $handlers): RedirectResponse
    {
        $h = $handlers->get(self::DOC);
        $model = $h->find($id);

        try {
            if ($h->status($model) === 'draft' && $approvals->requirementFor(self::DOC, $model, $request->user(), ApprovalRule::AKSI_POST)) {
                $approvals->submit(self::DOC, $id, $request->user(), ApprovalRule::AKSI_POST);

                return redirect()->route('web.hr.payroll.show', $id)->with('success', 'Diajukan, menunggu persetujuan.');
            }
            $r = $orchestrator->post(self::DOC, $id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.hr.payroll.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.hr.payroll.show', $id)->with('success', "Diposting dengan nomor {$r->nomor}.");
    }

    public function void(Request $request, int $id, PostingOrchestrator $orchestrator, ApprovalService $approvals, PostingHandlerRegistry $handlers): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:400']], [], ['alasan' => 'alasan pembatalan']);
        $h = $handlers->get(self::DOC);
        $model = $h->find($id);

        try {
            if ($h->status($model) === 'posted' && $approvals->requirementFor(self::DOC, $model, $request->user(), ApprovalRule::AKSI_VOID)) {
                $approvals->submit(self::DOC, $id, $request->user(), ApprovalRule::AKSI_VOID, $data['alasan']);

                return redirect()->route('web.hr.payroll.show', $id)->with('success', 'Pembatalan diajukan, menunggu persetujuan.');
            }
            $orchestrator->void(self::DOC, $id, $data['alasan'], $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.hr.payroll.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.hr.payroll.show', $id)->with('success', 'Dokumen dibatalkan (Void).');
    }

    private function load(PayrollService $svc, int $id): array
    {
        try {
            return $svc->find($id);
        } catch (DomainException) {
            abort(404);
        }
    }

    /** Baris kosong dibuang; gaji pokok kosong berarti memakai gaji pokok di master karyawan. "Isi dari semua karyawan aktif" mengabaikan baris. */
    private function input(Request $request, PayrollService $svc): array
    {
        $all = $request->boolean('dari_karyawan');
        $lines = $all ? [] : collect($request->input('lines', []))
            ->filter(fn ($l) => is_array($l) && filled($l['employee_id'] ?? null))
            ->map(fn ($l) => ['employee_id' => $l['employee_id'], 'gaji_pokok' => filled($l['gaji_pokok'] ?? null) ? $l['gaji_pokok'] : null])
            ->values()->all();
        $request->merge(['lines' => $lines, 'dari_karyawan' => $all]);

        return $request->validate($svc->rules(), [], self::ATTR);
    }

    private function form(?array $d, bool $isEdit, LookupOptions $lookup): View
    {
        $rows = [];
        foreach (($d['lines'] ?? []) as $l) {
            $rows[] = ['employee_id' => $l['employee_id'], 'gaji_pokok' => rtrim(rtrim((string) $l['gaji_pokok'], '0'), '.')];
        }

        return view('pages.hr.payroll.form', [
            'd' => $d, 'isEdit' => $isEdit, 'rows' => $rows,
            'banks' => $lookup->bankAccounts(), 'employees' => $this->employees(),
        ]);
    }

    /** Karyawan aktif: id => nama. */
    private function employees(): array
    {
        return DB::table('employees as e')->join('contacts as k', 'k.id', '=', 'e.contact_id')
            ->where('e.company_id', app(CurrentCompany::class)->id())->where('e.status', 'aktif')->orderBy('k.nama')
            ->pluck('k.nama', 'e.id')->mapWithKeys(fn ($n, $id) => [(int) $id => $n])->all();
    }
}
