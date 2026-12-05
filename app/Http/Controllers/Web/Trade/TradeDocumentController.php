<?php

namespace App\Http\Controllers\Web\Trade;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRule;
use App\Models\TaxCode;
use App\Services\Accounting\Approval\ApprovalService;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Accounting\Posting\PostingOrchestrator;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Sales\Quotations\SalesQuotationService;
use App\Support\Web\LookupOptions;
use App\Support\Web\TradeDocScreens;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use ReflectionMethod;

/**
 * Dokumen Penjualan dan Pembelian di panel Web: Penawaran, Pesanan, Pengiriman, Faktur, Retur (penjualan) dan
 * Pesanan, Penerimaan Barang, Faktur, Retur (pembelian). Jenis dokumen datang dari default route ('doc').
 * Aturan bisnis tetap di service dan orkestrator posting yang sama dengan API; controller ini hanya merangkai formulir,
 * hak akses, dan pesan galat. Ubah/hapus hanya untuk Draft.
 */
class TradeDocumentController extends Controller
{
    private const ATTR = [
        'lines' => 'baris', 'lines.*.item_id' => 'barang', 'lines.*.account_id' => 'akun baris', 'lines.*.qty' => 'qty baris',
        'lines.*.harga' => 'harga baris', 'lines.*.diskon_persen' => 'diskon baris', 'lines.*.tax_code_id' => 'kode pajak baris',
        'lines.*.warehouse_id' => 'gudang baris', 'lines.*.deskripsi' => 'deskripsi baris',
        'contact_id' => 'kontak', 'tanggal' => 'tanggal', 'diskon' => 'diskon header', 'biaya_kirim' => 'biaya kirim',
        'no_faktur_pemasok' => 'nomor faktur pemasok', 'no_faktur_pajak' => 'nomor faktur pajak', 'alasan' => 'alasan',
        'berlaku_sampai' => 'berlaku sampai', 'tanggal_kirim_diminta' => 'tanggal kirim diminta', 'tanggal_diharapkan' => 'tanggal diharapkan',
        'sales_order_id' => 'pesanan penjualan', 'purchase_order_id' => 'pesanan pembelian',
        'sales_invoice_id' => 'faktur penjualan', 'purchase_invoice_id' => 'faktur pembelian',
        'jenis_koreksi' => 'cara koreksi',
    ];

    public function index(Request $request, LookupOptions $lookup, PermissionChecker $checker): View
    {
        $doc = $this->doc($request);
        $s = TradeDocScreens::get($doc);
        $statuses = TradeDocScreens::statusLabels($s['flow']);
        $f = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:' . implode(',', array_keys($statuses))],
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

        return view('pages.trade.documents.index', [
            'doc' => $doc, 's' => $s, 'statuses' => $statuses, 'rows' => $q->paginate(25)->withQueryString(), 'filter' => $f,
            'contacts' => $lookup->contacts(false),
            'canCreate' => $checker->can($request->user(), $s['fitur'], 'create'),
        ]);
    }

    /** Dokumen sumber (Pengiriman, Penerimaan Barang, Retur): tanpa ?sumber= tampil pemilih sumber, dengan ?sumber= tampil formulir berisi baris sumber. */
    public function create(Request $request, LookupOptions $lookup): View|RedirectResponse
    {
        $doc = $this->doc($request);
        $s = TradeDocScreens::get($doc);
        $blank = new ($s['model'])(['tanggal' => now()->toDateString()]);

        if ($s['mode'] === 'free') {
            return $this->form($doc, $s, $blank, false, $lookup, []);
        }

        $src = $s['source'];
        $sumber = (int) $request->query('sumber', 0);
        if ($sumber <= 0) {
            return $this->picker($doc, $s, $lookup);
        }

        try {
            $avail = $this->sourceLines($s, $sumber);
        } catch (DomainException $e) {
            return redirect()->route("web.trade.{$doc}.create")->with('error', $e->getMessage());
        }
        $blank->setAttribute($src['key'], $sumber);
        if ($avail['lines'] === []) {
            return redirect()->route("web.trade.{$doc}.create")->with('error', "{$src['label']} ini tidak punya baris yang bisa diproses.");
        }

        return $this->form($doc, $s, $blank, false, $lookup, $avail['lines'], $avail['contact_id'] ?? null);
    }

    public function store(Request $request): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = TradeDocScreens::get($doc);
        $data = $this->input($request, $s);

        try {
            $d = app($s['service'])->create($data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.trade.{$doc}.show", $d->getKey())->with('success', "{$s['judul']} disimpan sebagai Draft.");
    }

    public function show(Request $request, int $id, LookupOptions $lookup, PermissionChecker $checker): View
    {
        $doc = $this->doc($request);
        $s = TradeDocScreens::get($doc);
        $svc = app($s['service']);
        $d = $this->found($svc, $id);
        $u = $request->user();
        $draft = $d->status === 'draft';
        $f = $s['fitur'];

        if ($s['flow'] === 'open') {
            $can = [
                'update' => $draft && $checker->can($u, $f, 'update', $d),
                'delete' => $draft && $checker->can($u, $f, 'delete', $d),
                'open' => $draft && $checker->can($u, $f, 'update', $d),
                'cancel' => in_array($d->status, ['open', 'partial'], true) && $checker->can($u, $f, 'update', $d),
                'close' => in_array($d->status, ['open', 'partial'], true) && $checker->can($u, $f, 'update', $d),
                'to_order' => $doc === 'sales_quotation' && $d->status === 'open' && $checker->can($u, 'pesanan_penjualan', 'create'),
                'post' => false, 'void' => false,
            ];
        } else {
            $can = [
                'update' => $draft && $checker->can($u, $f, 'update', $d),
                'delete' => $draft && $checker->can($u, $f, 'delete', $d),
                'post' => $draft && $checker->can($u, $f, 'post', $d),
                'void' => $d->status === 'posted' && $checker->can($u, $f, 'void', $d),
                'open' => false, 'cancel' => false, 'close' => false, 'to_order' => false,
            ];
        }

        $sourceDoc = null;
        if ($s['mode'] === 'source') {
            $key = $s['source']['key'];
            $row = ($s['source']['model'])::query()->find($d->{$key});
            $sourceDoc = $row ? ['id' => $row->getKey(), 'nomor' => $row->nomor ?: '(belum bernomor)', 'doc' => $s['source']['doc'], 'label' => $s['source']['label']] : null;
        }

        return view('pages.trade.documents.show', [
            'doc' => $doc, 's' => $s, 'd' => $d, 'can' => $can, 'sourceDoc' => $sourceDoc,
            'refs' => ['salespeople' => $lookup->salespeople(), 'salescats' => $lookup->salesCategories(), 'fobs' => $lookup->fobTerms(), 'shipping' => $lookup->shippingMethods(), 'terms' => $lookup->paymentTerms()],
            'statuses' => TradeDocScreens::statusLabels($s['flow']),
            'contacts' => $lookup->contacts(false), 'items' => $lookup->items(false), 'accounts' => $lookup->postableAccounts(),
            'taxes' => TaxCode::query()->pluck('kode', 'id')->all(),
            'warnings' => ($draft && method_exists($svc, 'warnings')) ? $svc->warnings($d) : [],
        ]);
    }

    public function edit(Request $request, int $id, LookupOptions $lookup): View|RedirectResponse
    {
        $doc = $this->doc($request);
        $s = TradeDocScreens::get($doc);
        $d = $this->found(app($s['service']), $id);
        if ($d->status !== 'draft') {
            return redirect()->route("web.trade.{$doc}.show", $id)->with('error', 'Hanya dokumen Draft yang bisa diubah.');
        }

        $prefill = [];
        $contactId = null;
        if ($s['mode'] === 'source') {
            try {
                $avail = $this->sourceLines($s, (int) $d->{$s['source']['key']});
            } catch (DomainException $e) {
                return redirect()->route("web.trade.{$doc}.show", $id)->with('error', $e->getMessage());
            }
            $prefill = $this->withExistingQty($s, $d, $avail['lines']);
            $contactId = $avail['contact_id'] ?? null;
        }

        return $this->form($doc, $s, $d, true, $lookup, $prefill, $contactId);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = TradeDocScreens::get($doc);
        $data = $this->input($request, $s);

        try {
            app($s['service'])->update($id, $data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.trade.{$doc}.show", $id)->with('success', "{$s['judul']} diperbarui.");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = TradeDocScreens::get($doc);
        $svc = app($s['service']);

        try {
            // Tanda tangan delete() berbeda antar service: ada yang (id), ada yang (id, user).
            (new ReflectionMethod($svc, 'delete'))->getNumberOfParameters() >= 2
                ? $svc->delete($id, $request->user())
                : $svc->delete($id);
        } catch (DomainException $e) {
            if (($e->errorCode ?? null) === 'not_found') {
                abort(404); // dokumen tidak terlihat (mis. milik orang lain): sama seperti halaman detail
            }

            return redirect()->route("web.trade.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.trade.{$doc}.index")->with('success', 'Draft dihapus.');
    }

    // ---------------------------------------------------------------------------------- alur Open (Penawaran, Pesanan)

    public function open(Request $request, int $id): RedirectResponse
    {
        return $this->lifecycle($request, $id, fn ($svc, $u) => $svc->open($id, $u), function ($m) {
            return "Dokumen dibuka dengan nomor {$m->nomor}.";
        });
    }

    public function close(Request $request, int $id): RedirectResponse
    {
        return $this->lifecycle($request, $id, fn ($svc, $u) => $svc->close($id, $u), fn () => 'Dokumen ditutup.');
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:400']], [], ['alasan' => 'alasan pembatalan']);

        return $this->lifecycle($request, $id, fn ($svc, $u) => $svc->cancel($id, $data['alasan'], $u), fn () => 'Dokumen dibatalkan.');
    }

    /** Salin Penawaran Open menjadi Pesanan Penjualan draft. */
    public function toOrder(Request $request, int $id): RedirectResponse
    {
        $doc = $this->doc($request);
        abort_unless($doc === 'sales_quotation', 404);

        try {
            $so = app(SalesQuotationService::class)->toOrder($id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.trade.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.trade.sales_order.show', $so->getKey())->with('success', 'Pesanan draft dibuat dari penawaran.');
    }

    // ---------------------------------------------------------------------------------- alur Posting (Faktur, Pengiriman, Retur, Penerimaan Barang)

    /** Posting memakai jalur yang sama dengan API: bila aturan approval berlaku, dokumen diajukan, bukan diposting. */
    public function post(Request $request, int $id, PostingOrchestrator $orchestrator, ApprovalService $approvals, PostingHandlerRegistry $handlers): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = TradeDocScreens::get($doc);
        abort_unless($s['flow'] === 'post', 404);
        $h = $handlers->get($doc);
        $model = $h->find($id);

        try {
            if ($h->status($model) === 'draft' && $approvals->requirementFor($doc, $model, $request->user(), ApprovalRule::AKSI_POST)) {
                $approvals->submit($doc, $id, $request->user(), ApprovalRule::AKSI_POST);

                return redirect()->route("web.trade.{$doc}.show", $id)->with('success', 'Diajukan, menunggu persetujuan.');
            }
            $r = $orchestrator->post($doc, $id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.trade.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.trade.{$doc}.show", $id)->with('success', "Diposting dengan nomor {$r->nomor}.");
    }

    public function void(Request $request, int $id, PostingOrchestrator $orchestrator, ApprovalService $approvals, PostingHandlerRegistry $handlers): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = TradeDocScreens::get($doc);
        abort_unless($s['flow'] === 'post', 404);
        $data = $request->validate(['alasan' => ['required', 'string', 'max:400']], [], ['alasan' => 'alasan pembatalan']);
        $h = $handlers->get($doc);
        $model = $h->find($id);

        try {
            if ($h->status($model) === 'posted' && $approvals->requirementFor($doc, $model, $request->user(), ApprovalRule::AKSI_VOID)) {
                $approvals->submit($doc, $id, $request->user(), ApprovalRule::AKSI_VOID, $data['alasan']);

                return redirect()->route("web.trade.{$doc}.show", $id)->with('success', 'Pembatalan diajukan, menunggu persetujuan.');
            }
            $orchestrator->void($doc, $id, $data['alasan'], $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.trade.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.trade.{$doc}.show", $id)->with('success', 'Dokumen dibatalkan (Void).');
    }

    // ---------------------------------------------------------------------------------- batch3: pratinjau jurnal

    /**
     * Pratinjau Jurnal dari isi form (Batch 3, Tahap 7). Draft dibuat/diperbarui DI DALAM transaksi pratinjau lalu
     * dibatalkan penuh, sehingga tidak ada draft, nomor, jurnal, atau stok yang tersimpan.
     */
    public function previewJournal(Request $request, \App\Services\Accounting\Posting\PostingPreviewService $preview, PermissionChecker $checker): View
    {
        $doc = $this->doc($request);
        $s = TradeDocScreens::get($doc);
        abort_unless($s['flow'] === 'post', 404);
        $editId = $request->filled('draft_id') ? (int) $request->input('draft_id') : null;
        abort_unless($checker->can($request->user(), $s['fitur'], $editId ? 'update' : 'create'), 403);

        $data = $this->input($request, $s);
        $svc = app($s['service']);
        $result = $preview->dryRun($doc, function () use ($svc, $data, $request, $editId) {
            if ($editId) {
                $svc->update($editId, $data, $request->user());

                return $editId;
            }

            return (int) $svc->create($data, $request->user())->getKey();
        }, $request->user());

        return view('pages.partials._journal_preview', ['r' => $result]);
    }

    /** Pratinjau Jurnal untuk draft yang sudah tersimpan (halaman show). */
    public function previewSaved(Request $request, int $id, \App\Services\Accounting\Posting\PostingPreviewService $preview): View
    {
        $doc = $this->doc($request);
        $s = TradeDocScreens::get($doc);
        abort_unless($s['flow'] === 'post', 404);
        $this->found(app($s['service']), $id);

        return view('pages.partials._journal_preview', ['r' => $preview->dryRunSaved($doc, $id, $request->user())]);
    }

    // ---------------------------------------------------------------------------------- pembantu

    /** Jenis dokumen dari default route. Dibaca dari route (bukan parameter method) karena urutan parameter route tidak terjamin. */
    private function doc(Request $request): string
    {
        $doc = (string) $request->route('doc');
        TradeDocScreens::get($doc);

        return $doc;
    }

    /** Cari dokumen lewat service; tidak ketemu (termasuk milik perusahaan lain) menjadi 404. */
    private function found(object $svc, int $id): Model
    {
        try {
            return $svc->find($id);
        } catch (DomainException) {
            abort(404);
        }
    }

    /** Jalankan aksi siklus Open (open/close/cancel) dan kembali ke halaman dokumen. */
    private function lifecycle(Request $request, int $id, callable $run, callable $okMessage): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = TradeDocScreens::get($doc);
        abort_unless($s['flow'] === 'open', 404);

        try {
            $m = $run(app($s['service']), $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.trade.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.trade.{$doc}.show", $id)->with('success', $okMessage($m));
    }

    /**
     * Validasi memakai aturan service yang sama dengan API. Baris kosong dibuang; kolom opsional bertanda 'sometimes'
     * yang dikirim kosong dihapus dulu (nilai null lolos 'sometimes' lalu gagal di regex).
     */
    private function input(Request $request, array $s): array
    {
        $rules = app($s['service'])->rules();

        foreach (array_keys($rules) as $key) {
            if (! str_contains($key, '.') && in_array('sometimes', (array) $rules[$key], true) && blank($request->input($key))) {
                $request->request->remove($key);
            }
        }
        foreach ($s['fields'] as $fld) {
            if (($fld['type'] ?? '') === 'checkbox') {
                $request->merge([$fld['name'] => $request->boolean($fld['name'])]);
            }
        }

        $raw = collect($request->input('lines', []))->filter(fn ($l) => is_array($l));
        if ($s['mode'] === 'source') {
            $lines = $raw->filter(fn ($l) => is_numeric(str_replace(',', '.', (string) ($l['qty'] ?? ''))) && (float) str_replace(',', '.', (string) $l['qty']) > 0);
        } else {
            $lines = $raw->filter(fn ($l) => filled($l['item_id'] ?? null) || filled($l['account_id'] ?? null) || filled($l['deskripsi'] ?? null) || filled($l['qty'] ?? null) || filled($l['harga'] ?? null))
                // Pajak kosong = ikut pengaturan barang (kunci dibuang); "none" = sengaja tanpa pajak (kunci ada, nilai null).
                ->map(function ($l) {
                    if (blank($l['tax_code_id'] ?? null)) {
                        unset($l['tax_code_id']);
                    } elseif ($l['tax_code_id'] === 'none') {
                        $l['tax_code_id'] = null;
                    }

                    return $l;
                });
        }
        $request->merge(['lines' => $lines->values()->all()]);

        return $request->validate($rules, [], self::ATTR);
    }

    /** Baris sumber dinormalkan: no, item_id, account_id, deskripsi, max, info. @return array{lines: list<array>, contact_id: ?int} */
    private function sourceLines(array $s, int $sourceId): array
    {
        $src = $s['source'];
        $raw = app($s['service'])->{$src['helper']}($sourceId);
        $head = $raw['faktur'] ?? $raw;
        $out = [];
        foreach ($raw['lines'] as $l) {
            if ((float) ($l[$src['max']] ?? 0) <= 0) {
                continue;
            }
            $info = [];
            foreach ($src['info'] as $k => $label) {
                $info[] = $label . ' ' . $this->n($l[$k] ?? '0');
            }
            $out[] = [
                'no' => (int) $l[$src['no']], 'item_id' => $l['item_id'] ?? null, 'account_id' => $l['account_id'] ?? null,
                'deskripsi' => $l['deskripsi'] ?? null, 'max' => $this->n($l[$src['max']]), 'info' => implode(' · ', $info),
            ];
        }

        return ['lines' => $out, 'contact_id' => isset($head['contact_id']) ? (int) $head['contact_id'] : null];
    }

    /** Edit dokumen sumber: isi qty dari baris draft (dicocokkan lewat nomor baris sumber), sisanya kosong. */
    private function withExistingQty(array $s, Model $d, array $lines): array
    {
        $src = $s['source'];
        $byNo = [];
        foreach ($d->lines as $l) {
            $srcLine = ($src['line_model'])::query()->find($l->{$src['line_fk']});
            if ($srcLine) {
                $byNo[(int) $srcLine->line_no] = $this->n($l->qty);
            }
        }
        foreach ($lines as &$l) {
            $l['qty'] = $byNo[$l['no']] ?? '';
        }
        unset($l);

        return $lines;
    }

    private function picker(string $doc, array $s, LookupOptions $lookup): View
    {
        $src = $s['source'];
        $rows = ($src['model'])::query()->whereIn('status', $src['statuses'])->orderByDesc('id')->limit(200)->get();
        $contacts = $lookup->contacts(false);
        $options = [];
        foreach ($rows as $r) {
            $options[$r->getKey()] = ($r->nomor ?: '#' . $r->getKey()) . ' — ' . ($contacts[$r->contact_id] ?? '—') . ' — ' . \Carbon\Carbon::parse($r->tanggal)->format('d/m/Y');
        }

        return view('pages.trade.documents.pick', ['doc' => $doc, 's' => $s, 'options' => $options]);
    }

    private function form(string $doc, array $s, Model $d, bool $isEdit, LookupOptions $lookup, array $prefill, ?int $sourceContact = null): View
    {
        $rows = [];
        if ($s['mode'] === 'free' && $isEdit) {
            $rows = $d->lines->map(fn ($l) => [
                'item_id' => $l->item_id, 'account_id' => $l->account_id, 'deskripsi' => $l->deskripsi, 'qty' => $this->n($l->qty),
                'harga' => $this->n($l->harga), 'diskon_persen' => (float) $l->diskon_persen > 0 ? $this->n($l->diskon_persen) : '',
                'tax_code_id' => $l->tax_code_id ?? 'none', 'warehouse_id' => $l->warehouse_id,
            ])->all();
        }

        $lookups = [
            'terms' => $lookup->paymentTerms(), 'warehouses' => $lookup->warehouses(), 'shipping' => $lookup->shippingMethods(),
            'salespeople' => $lookup->salespeople(), 'salescats' => $lookup->salesCategories(), 'fobs' => $lookup->fobTerms(),
        ];
        $contactId = $d->contact_id ?? $sourceContact;
        if ($contactId === null && $s['mode'] === 'source') {
            $contactId = (($s['source']['model'])::query()->find($d->{$s['source']['key']}))?->contact_id;
        }

        return view('pages.trade.documents.form', [
            'doc' => $doc, 's' => $s, 'd' => $d, 'isEdit' => $isEdit, 'rows' => $rows, 'prefill' => $prefill, 'lookups' => $lookups,
            'contactId' => $contactId,
            'partners' => $s['side'] === 'sales' ? $lookup->customers() : $lookup->suppliers(),
            'contacts' => $lookup->contacts(false),
            'items' => $lookup->items(), 'accounts' => $lookup->postableAccounts(),
            'taxes' => $s['tax'] ? $lookup->taxCodes($s['tax']) : [],
            'sourceNomor' => $s['mode'] === 'source' ? (($s['source']['model'])::query()->find($d->{$s['source']['key']})?->nomor) : null,
        ]);
    }

    /** Angka dari DB (mis. "2.5000") menjadi "2.5"; pecahan nol dibuang. */
    private function n(mixed $v): string
    {
        $t = (string) $v;
        if (str_contains($t, '.')) {
            $t = rtrim(rtrim($t, '0'), '.');
        }

        return $t === '' ? '0' : $t;
    }
}
