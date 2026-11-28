<?php

namespace App\Http\Controllers\Web\Alloc;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRule;
use App\Services\Accounting\Approval\ApprovalService;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Accounting\Posting\PostingOrchestrator;
use App\Services\Platform\Access\PermissionChecker;
use App\Support\Web\AllocDocScreens;
use App\Support\Web\AllocLookup;
use App\Support\Web\LookupOptions;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dokumen alokasi di panel Web: Penerimaan Penjualan, Pembayaran Pembelian, Uang Muka Penjualan/Pembelian.
 * Jenis dokumen dari default route 'doc'. Aturan bisnis tetap di service masing-masing dan orkestrator posting.
 * Alokasi kosong pada Penerimaan/Pembayaran = otomatis saat Posting (jatuh tempo terlama dulu). Ubah/hapus hanya untuk Draft.
 */
class AllocationDocumentController extends Controller
{
    private const ATTR = [
        'rekening_id' => 'rekening', 'rekening_penerimaan_id' => 'rekening penerimaan', 'rekening_pembayaran_id' => 'rekening pembayaran',
        'contact_id' => 'kontak', 'nominal' => 'nominal', 'tanggal' => 'tanggal', 'memo' => 'memo',
        'sales_order_id' => 'pesanan penjualan', 'purchase_order_id' => 'pesanan pembelian',
        'allocations.*.sales_invoice_id' => 'faktur', 'allocations.*.purchase_invoice_id' => 'faktur', 'allocations.*.nominal' => 'nominal alokasi',
    ];

    public function index(Request $request, LookupOptions $lookup, PermissionChecker $checker): View
    {
        $doc = $this->doc($request);
        $s = AllocDocScreens::get($doc);
        $f = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:draft,pending_approval,posted,void'],
            'dari' => ['sometimes', 'nullable', 'date'],
            'sampai' => ['sometimes', 'nullable', 'date', 'after_or_equal:dari'],
            'q' => ['sometimes', 'nullable', 'string', 'max:50'],
        ]);

        $q = ($s['model'])::query()->orderByDesc('id');
        if (! empty($f['status'])) {
            $q->where('status', $f['status']);
        }
        if (! empty($f['dari'])) {
            $q->where('tanggal', '>=', $f['dari']);
        }
        if (! empty($f['sampai'])) {
            $q->where('tanggal', '<=', $f['sampai']);
        }
        if (! empty($f['q'])) {
            $q->where('nomor', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%');
        }

        return view('pages.alloc.documents.index', [
            'doc' => $doc, 's' => $s, 'rows' => $q->paginate(25)->withQueryString(), 'filter' => $f,
            'banks' => $lookup->bankAccounts(false), 'contacts' => $lookup->contacts(false),
            'canCreate' => $checker->can($request->user(), $s['fitur'], 'create'),
        ]);
    }

    public function create(Request $request, LookupOptions $lookup, AllocLookup $alloc): View
    {
        $doc = $this->doc($request);
        $s = AllocDocScreens::get($doc);

        return $this->form($doc, $s, new ($s['model'])(['tanggal' => now()->toDateString()]), false, $lookup, $alloc);
    }

    public function store(Request $request): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = AllocDocScreens::get($doc);
        $data = $this->input($request, $s);

        try {
            $d = app($s['service'])->create($data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.alloc.{$doc}.show", $d->getKey())->with('success', "{$s['judul']} disimpan sebagai Draft.");
    }

    public function show(Request $request, int $id, LookupOptions $lookup, AllocLookup $alloc, PermissionChecker $checker): View
    {
        $doc = $this->doc($request);
        $s = AllocDocScreens::get($doc);
        $d = app($s['service'])->find($id);
        $u = $request->user();
        $draft = $d->status === 'draft';
        $nums = $s['kind'] === 'alloc' ? $alloc->invoiceNumbers($s['invoice_table'], $d->allocations->pluck($s['alloc_key'])->all()) : [];
        $orders = $s['kind'] === 'dp' && $d->{$s['order_col']}
            ? ($alloc->invoiceNumbers($s['order_table'], [(int) $d->{$s['order_col']}])[(int) $d->{$s['order_col']}] ?? null) : null;

        return view('pages.alloc.documents.show', [
            'doc' => $doc, 's' => $s, 'd' => $d, 'nums' => $nums, 'orderNo' => $orders,
            'banks' => $lookup->bankAccounts(false), 'contacts' => $lookup->contacts(false),
            'can' => [
                'update' => $draft && $checker->can($u, $s['fitur'], 'update', $d),
                'delete' => $draft && $checker->can($u, $s['fitur'], 'delete', $d),
                'post' => $draft && $checker->can($u, $s['fitur'], 'post', $d),
                'void' => $d->status === 'posted' && $checker->can($u, $s['fitur'], 'void', $d),
            ],
        ]);
    }

    public function edit(Request $request, int $id, LookupOptions $lookup, AllocLookup $alloc): View|RedirectResponse
    {
        $doc = $this->doc($request);
        $s = AllocDocScreens::get($doc);
        $d = app($s['service'])->find($id);
        if ($d->status !== 'draft') {
            return redirect()->route("web.alloc.{$doc}.show", $id)->with('error', 'Hanya dokumen Draft yang bisa diubah.');
        }

        return $this->form($doc, $s, $d, true, $lookup, $alloc);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = AllocDocScreens::get($doc);
        $data = $this->input($request, $s);

        try {
            app($s['service'])->update($id, $data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.alloc.{$doc}.show", $id)->with('success', "{$s['judul']} diperbarui.");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = AllocDocScreens::get($doc);

        try {
            app($s['service'])->delete($id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.alloc.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.alloc.{$doc}.index")->with('success', 'Draft dihapus.');
    }

    public function post(Request $request, int $id, PostingOrchestrator $orchestrator, ApprovalService $approvals, PostingHandlerRegistry $handlers): RedirectResponse
    {
        $doc = $this->doc($request);
        $h = $handlers->get($doc);
        $model = $h->find($id);

        try {
            if ($h->status($model) === 'draft' && $approvals->requirementFor($doc, $model, $request->user(), ApprovalRule::AKSI_POST)) {
                $approvals->submit($doc, $id, $request->user(), ApprovalRule::AKSI_POST);

                return redirect()->route("web.alloc.{$doc}.show", $id)->with('success', 'Diajukan, menunggu persetujuan.');
            }
            $r = $orchestrator->post($doc, $id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.alloc.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.alloc.{$doc}.show", $id)->with('success', "Diposting dengan nomor {$r->nomor}.");
    }

    public function void(Request $request, int $id, PostingOrchestrator $orchestrator, ApprovalService $approvals, PostingHandlerRegistry $handlers): RedirectResponse
    {
        $doc = $this->doc($request);
        $data = $request->validate(['alasan' => ['required', 'string', 'max:400']], [], ['alasan' => 'alasan pembatalan']);
        $h = $handlers->get($doc);
        $model = $h->find($id);

        try {
            if ($h->status($model) === 'posted' && $approvals->requirementFor($doc, $model, $request->user(), ApprovalRule::AKSI_VOID)) {
                $approvals->submit($doc, $id, $request->user(), ApprovalRule::AKSI_VOID, $data['alasan']);

                return redirect()->route("web.alloc.{$doc}.show", $id)->with('success', 'Pembatalan diajukan, menunggu persetujuan.');
            }
            $orchestrator->void($doc, $id, $data['alasan'], $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.alloc.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.alloc.{$doc}.show", $id)->with('success', 'Dokumen dibatalkan (Void).');
    }

    /** Dibaca dari route (bukan parameter method) karena urutan parameter route tidak terjamin. */
    private function doc(Request $request): string
    {
        $doc = (string) $request->route('doc');
        AllocDocScreens::get($doc);

        return $doc;
    }

    /** Formulir memakai nama bidang 'rekening' agar seragam; dipetakan ke nama bidang service. Baris alokasi kosong/nol dibuang. */
    private function input(Request $request, array $s): array
    {
        $request->merge([$s['bank_input'] => $request->input('rekening')]);
        if ($s['kind'] === 'alloc') {
            $rows = collect($request->input('allocations', []))
                ->filter(fn ($a) => is_array($a) && filled($a['nominal'] ?? null) && (float) $a['nominal'] > 0)
                ->map(fn ($a) => [$s['alloc_key'] => $a[$s['alloc_key']] ?? null, 'nominal' => $a['nominal']])
                ->values()->all();
            $request->merge(['allocations' => $rows]);
        } elseif (! filled($request->input($s['order_col']))) {
            $request->merge([$s['order_col'] => null]);
        }

        return $request->validate(app($s['service'])->rules(), [], self::ATTR);
    }

    private function form(string $doc, array $s, Model $d, bool $isEdit, LookupOptions $lookup, AllocLookup $alloc): View
    {
        $rows = [];
        if ($s['kind'] === 'alloc' && $isEdit) {
            $rows = $d->allocations->map(fn ($a) => [
                $s['alloc_key'] => (int) $a->{$s['alloc_key']},
                'nominal' => rtrim(rtrim((string) $a->nominal_dialokasikan, '0'), '.'),
            ])->all();
        }

        return view('pages.alloc.documents.form', [
            'doc' => $doc, 's' => $s, 'd' => $d, 'isEdit' => $isEdit, 'rows' => $rows,
            'banks' => $lookup->bankAccounts(), 'contacts' => $s['party'] === 'customers' ? $lookup->customers() : $lookup->suppliers(),
            'invoices' => $s['kind'] === 'alloc' ? $alloc->openInvoices($s['invoice_table']) : [],
            'orders' => $s['kind'] === 'dp' ? $alloc->openOrders($s['order_table']) : [],
        ]);
    }
}
