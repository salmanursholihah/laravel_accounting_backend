<?php

namespace App\Http\Controllers\Web\Stock;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRule;
use App\Models\StockOpnameOrderLine;
use App\Models\StockOpnameResultLine;
use App\Services\Accounting\Approval\ApprovalService;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Accounting\Posting\PostingOrchestrator;
use App\Services\Platform\Access\PermissionChecker;
use App\Support\Web\LookupOptions;
use App\Support\Web\StockDocScreens;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use ReflectionMethod;

/**
 * Dokumen header-baris Persediaan di panel Web (Permintaan Barang, Pemindahan, Penyesuaian, Perintah dan Hasil Stok Opname,
 * Pekerjaan Pesanan, Penambahan Bahan Baku) plus Perintah Pembayaran. Jenis dokumen datang dari default route ('doc'); peta
 * layar ada di StockDocScreens. Aturan bisnis tetap di service dan orkestrator posting yang sama dengan API; controller ini
 * hanya merangkai formulir, hak akses, dan pesan galat. Ubah/hapus hanya untuk Draft.
 */
class StockDocumentController extends Controller
{
    private const ATTR = [
        'lines' => 'baris', 'materials' => 'bahan baku', 'tanggal' => 'tanggal', 'tanggal_rencana' => 'tanggal rencana',
        'kebutuhan_tanggal' => 'tanggal dibutuhkan', 'warehouse_id' => 'gudang', 'gudang_asal_id' => 'gudang asal', 'gudang_tujuan_id' => 'gudang tujuan',
        'item_hasil_id' => 'barang hasil', 'warehouse_hasil_id' => 'gudang hasil', 'qty_rencana' => 'qty rencana', 'work_order_id' => 'pekerjaan pesanan',
        'order_id' => 'perintah stok opname', 'rekening_id' => 'rekening', 'alasan' => 'alasan', 'mode' => 'cakupan barang', 'item_ids' => 'barang',
        'lines.*.item_id' => 'barang', 'lines.*.qty' => 'qty baris', 'lines.*.qty_selisih' => 'selisih qty baris', 'lines.*.qty_fisik' => 'qty fisik baris',
        'lines.*.harga_satuan' => 'harga satuan baris', 'lines.*.warehouse_id' => 'gudang baris', 'lines.*.purchase_invoice_id' => 'faktur pembelian',
        'lines.*.nominal' => 'nominal baris', 'materials.*.item_id' => 'bahan baku', 'materials.*.warehouse_id' => 'gudang bahan', 'materials.*.qty' => 'qty bahan',
    ];

    public function index(Request $request, LookupOptions $lookup, PermissionChecker $checker): View
    {
        $doc = $this->doc($request);
        $s = StockDocScreens::get($doc);
        $f = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:' . implode(',', array_keys($s['statuses']))],
            'dari' => ['sometimes', 'nullable', 'date'],
            'sampai' => ['sometimes', 'nullable', 'date', 'after_or_equal:dari'],
            'q' => ['sometimes', 'nullable', 'string', 'max:50'],
        ]);

        $col = $s['date'];
        $q = ($s['model'])::query()->orderByDesc('id');
        if (! empty($f['status'])) {
            $q->where('status', $f['status']);
        }
        if (! empty($f['dari'])) {
            $q->where($col, '>=', $f['dari']);
        }
        if (! empty($f['sampai'])) {
            $q->where($col, '<=', $f['sampai']);
        }
        if (! empty($f['q'])) {
            $q->where('nomor', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%');
        }

        return view('pages.stock.documents.index', [
            'doc' => $doc, 's' => $s, 'rows' => $q->paginate(25)->withQueryString(), 'filter' => $f,
            'lookups' => $this->lookups($s, $lookup, false),
            'canCreate' => $checker->can($request->user(), $s['fitur'], 'create'),
        ]);
    }

    public function create(Request $request, LookupOptions $lookup): View|RedirectResponse
    {
        $doc = $this->doc($request);
        $s = StockDocScreens::get($doc);
        $blank = new ($s['model'])([$s['date'] => now()->toDateString()]);

        if ($s['mode'] === 'order') {
            return view('pages.stock.documents.order-form', ['doc' => $doc, 's' => $s, 'lookups' => $this->lookups($s, $lookup, true)]);
        }
        if ($s['mode'] === 'opname') {
            $orderId = (int) $request->query('perintah', 0);
            if ($orderId <= 0) {
                return view('pages.stock.documents.pick', ['doc' => $doc, 's' => $s, 'options' => $lookup->runningOpnameOrders()]);
            }
            if (! array_key_exists($orderId, $lookup->runningOpnameOrders())) {
                return redirect()->route("web.stockdoc.{$doc}.create")->with('error', 'Perintah Stok Opname tidak ditemukan atau sudah tidak berjalan.');
            }
            $blank->setAttribute('order_id', $orderId);

            return $this->form($doc, $s, $blank, false, $lookup);
        }

        return $this->form($doc, $s, $blank, false, $lookup);
    }

    public function store(Request $request): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = StockDocScreens::get($doc);
        $data = $this->input($request, $s);

        try {
            $d = app($s['service'])->create($data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        $msg = $s['flow'] === 'order' ? "{$s['judul']} dibuat dengan nomor {$d->nomor}." : "{$s['judul']} disimpan sebagai Draft.";

        return redirect()->route("web.stockdoc.{$doc}.show", $d->getKey())->with('success', $msg);
    }

    public function show(Request $request, int $id, LookupOptions $lookup, PermissionChecker $checker): View
    {
        $doc = $this->doc($request);
        $s = StockDocScreens::get($doc);
        $d = $this->found(app($s['service']), $id);
        $u = $request->user();
        $f = $s['fitur'];
        $st = $d->status;
        $draft = $st === 'draft';
        $actions = $s['actions'] ?? [];

        $can = array_fill_keys(['update', 'delete', 'open', 'close', 'cancel', 'execute', 'post', 'void', 'hasil'], false);
        if ($s['mode'] !== 'order') {
            $can['update'] = $draft && $checker->can($u, $f, 'update', $d);
            $can['delete'] = $draft && $checker->can($u, $f, 'delete', $d);
        }
        if ($s['flow'] === 'open') {
            $can['open'] = $draft && $checker->can($u, $f, 'update', $d);
            $running = $st === 'open' && $checker->can($u, $f, 'update', $d);
            $can['close'] = $running && in_array('close', $actions, true);
            $can['cancel'] = $running && in_array('cancel', $actions, true);
            $can['execute'] = $running && in_array('execute', $actions, true) && $checker->can($u, 'pembayaran_pembelian', 'create');
        } elseif ($s['flow'] === 'order') {
            $can['cancel'] = $st === 'berjalan' && $checker->can($u, $f, 'update', $d);
            $can['hasil'] = $st === 'berjalan' && $checker->can($u, 'hasil_stok_opname', 'create');
        } else {
            $can['post'] = $draft && $checker->can($u, $f, 'post', $d);
            $can['void'] = $st === 'posted' && $checker->can($u, $f, 'void', $d);
        }

        $refs = [];
        foreach ($s['show'] as $e) {
            if (($e[2] ?? '') !== 'ref') {
                continue;
            }
            $row = ($e[3]['model'])::query()->find($d->{$e[0]});
            $refs[$e[0]] = $row ? ['nomor' => $row->nomor ?: '(belum bernomor)', 'url' => route($e[3]['route'], $row->getKey())] : null;
        }

        $lines = $d->{$s['lines_rel']};
        $invoices = [];
        if ($doc === 'payment_order') {
            $invoices = DB::table('purchase_invoices')->whereIn('id', $lines->pluck('purchase_invoice_id')->all())->pluck('nomor', 'id')->all();
        }

        return view('pages.stock.documents.show', [
            'doc' => $doc, 's' => $s, 'd' => $d, 'can' => $can, 'lines' => $lines, 'refs' => $refs, 'invoices' => $invoices,
            'lookups' => $this->lookups($s, $lookup, false),
        ]);
    }

    public function edit(Request $request, int $id, LookupOptions $lookup): View|RedirectResponse
    {
        $doc = $this->doc($request);
        $s = StockDocScreens::get($doc);
        abort_if($s['mode'] === 'order', 404);
        $d = $this->found(app($s['service']), $id);
        if ($d->status !== 'draft') {
            return redirect()->route("web.stockdoc.{$doc}.show", $id)->with('error', 'Hanya dokumen Draft yang bisa diubah.');
        }

        return $this->form($doc, $s, $d, true, $lookup);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = StockDocScreens::get($doc);
        abort_if($s['mode'] === 'order', 404);
        $data = $this->input($request, $s);

        try {
            app($s['service'])->update($id, $data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.stockdoc.{$doc}.show", $id)->with('success', "{$s['judul']} diperbarui.");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = StockDocScreens::get($doc);
        abort_if($s['mode'] === 'order', 404);
        $svc = app($s['service']);

        try {
            (new ReflectionMethod($svc, 'delete'))->getNumberOfParameters() >= 2 ? $svc->delete($id, $request->user()) : $svc->delete($id);
        } catch (DomainException $e) {
            return redirect()->route("web.stockdoc.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.stockdoc.{$doc}.index")->with('success', 'Draft dihapus.');
    }

    // ---------------------------------------------------------------------------------- alur Open (Permintaan Barang, Perintah Pembayaran)

    public function open(Request $request, int $id): RedirectResponse
    {
        return $this->lifecycle($request, $id, 'open', fn ($svc, $u) => $svc->open($id, $u), fn ($m) => "Dokumen dibuka dengan nomor {$m->nomor}.");
    }

    public function close(Request $request, int $id): RedirectResponse
    {
        return $this->lifecycle($request, $id, 'close', fn ($svc, $u) => $svc->close($id, $u), fn () => 'Dokumen ditutup.');
    }

    /** Batal: Permintaan Barang dan Perintah Pembayaran butuh alasan; Perintah Stok Opname tidak (service-nya cancel($id, $user)). */
    public function cancel(Request $request, int $id): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = StockDocScreens::get($doc);
        if ($s['flow'] === 'order') {
            return $this->lifecycle($request, $id, null, fn ($svc, $u) => $svc->cancel($id, $u), fn () => 'Perintah dibatalkan.');
        }
        $data = $request->validate(['alasan' => ['required', 'string', 'max:400']], [], ['alasan' => 'alasan pembatalan']);

        return $this->lifecycle($request, $id, 'cancel', fn ($svc, $u) => $svc->cancel($id, $data['alasan'], $u), fn () => 'Dokumen dibatalkan.');
    }

    /** Perintah Pembayaran: buat Draft Pembayaran Pembelian per pemasok. */
    public function execute(Request $request, int $id): RedirectResponse
    {
        return $this->lifecycle($request, $id, 'execute', fn ($svc, $u) => $svc->execute($id, $u), fn () => 'Dieksekusi: Draft Pembayaran Pembelian dibuat per pemasok. Posting-nya di Pembayaran Pembelian.');
    }

    // ---------------------------------------------------------------------------------- alur Posting (Pemindahan, Penyesuaian, Hasil Opname, Pekerjaan, Penambahan Bahan)

    /** Posting memakai jalur yang sama dengan API: bila aturan approval berlaku, dokumen diajukan, bukan diposting. */
    public function post(Request $request, int $id, PostingOrchestrator $orchestrator, ApprovalService $approvals, PostingHandlerRegistry $handlers): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = StockDocScreens::get($doc);
        abort_unless($s['flow'] === 'post', 404);
        $h = $handlers->get($doc);
        $model = $h->find($id);

        try {
            if ($h->status($model) === 'draft' && $approvals->requirementFor($doc, $model, $request->user(), ApprovalRule::AKSI_POST)) {
                $approvals->submit($doc, $id, $request->user(), ApprovalRule::AKSI_POST);

                return redirect()->route("web.stockdoc.{$doc}.show", $id)->with('success', 'Diajukan, menunggu persetujuan.');
            }
            $r = $orchestrator->post($doc, $id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.stockdoc.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.stockdoc.{$doc}.show", $id)->with('success', "Diposting dengan nomor {$r->nomor}.");
    }

    public function void(Request $request, int $id, PostingOrchestrator $orchestrator, ApprovalService $approvals, PostingHandlerRegistry $handlers): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = StockDocScreens::get($doc);
        abort_unless($s['flow'] === 'post', 404);
        $data = $request->validate(['alasan' => ['required', 'string', 'max:400']], [], ['alasan' => 'alasan pembatalan']);
        $h = $handlers->get($doc);
        $model = $h->find($id);

        try {
            if ($h->status($model) === 'posted' && $approvals->requirementFor($doc, $model, $request->user(), ApprovalRule::AKSI_VOID)) {
                $approvals->submit($doc, $id, $request->user(), ApprovalRule::AKSI_VOID, $data['alasan']);

                return redirect()->route("web.stockdoc.{$doc}.show", $id)->with('success', 'Pembatalan diajukan, menunggu persetujuan.');
            }
            $orchestrator->void($doc, $id, $data['alasan'], $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.stockdoc.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.stockdoc.{$doc}.show", $id)->with('success', 'Dokumen dibatalkan (Void).');
    }

    // ---------------------------------------------------------------------------------- batch3: pratinjau jurnal

    /**
     * Pratinjau Jurnal dari isi form (Batch 3, Tahap 7). Draft dibuat/diperbarui DI DALAM transaksi pratinjau lalu
     * dibatalkan penuh, sehingga tidak ada draft, nomor, jurnal, atau stok yang tersimpan.
     */
    public function previewJournal(Request $request, \App\Services\Accounting\Posting\PostingPreviewService $preview, PermissionChecker $checker): View
    {
        $doc = $this->doc($request);
        $s = StockDocScreens::get($doc);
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
        $s = StockDocScreens::get($doc);
        abort_unless($s['flow'] === 'post', 404);
        $this->found(app($s['service']), $id);

        return view('pages.partials._journal_preview', ['r' => $preview->dryRunSaved($doc, $id, $request->user())]);
    }

    // ---------------------------------------------------------------------------------- pembantu

    /** Jenis dokumen dari default route. Dibaca dari route (bukan parameter method) karena urutan parameter route tidak terjamin. */
    private function doc(Request $request): string
    {
        $doc = (string) $request->route('doc');
        StockDocScreens::get($doc);

        return $doc;
    }

    /** Cari dokumen lewat service; tidak ketemu (termasuk milik perusahaan lain) menjadi 404. */
    private function found(object $svc, int $id): Model
    {
        try {
            return $svc->find($id);
        } catch (DomainException|ModelNotFoundException) {
            abort(404);
        }
    }

    /** Jalankan aksi siklus (open/close/cancel/execute) dan kembali ke halaman dokumen. $action null = tidak ada pembatasan aksi (Perintah Stok Opname). */
    private function lifecycle(Request $request, int $id, ?string $action, callable $run, callable $okMessage): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = StockDocScreens::get($doc);
        abort_unless($s['flow'] === 'open' || $s['flow'] === 'order', 404);
        if ($action !== null && $action !== 'open') {
            abort_unless(in_array($action, $s['actions'] ?? [], true), 404);
        }

        try {
            $m = $run(app($s['service']), $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.stockdoc.{$doc}.show", $id)->with('error', $e->getMessage());
        } catch (ModelNotFoundException) {
            abort(404);
        }

        return redirect()->route("web.stockdoc.{$doc}.show", $id)->with('success', $okMessage($m));
    }

    /**
     * Validasi memakai aturan service yang sama dengan API. Baris kosong dibuang; teks kosong menjadi null; kolom opsional bertanda
     * 'sometimes' yang kosong dihapus dulu. Hasil Stok Opname: baris tanpa qty fisik dianggap belum dihitung (dilewati).
     */
    private function input(Request $request, array $s): array
    {
        $rules = app($s['service'])->rules();

        foreach (array_keys($rules) as $key) {
            if (str_contains($key, '.')) {
                continue;
            }
            $v = $request->input($key);
            if (in_array('sometimes', (array) $rules[$key], true) && blank($v)) {
                $request->request->remove($key);
            } elseif (is_string($v) && trim($v) === '') {
                $request->merge([$key => null]);
            }
        }

        if ($s['mode'] === 'order') {
            if ($request->input('mode') !== 'pilihan') {
                $request->request->remove('item_ids');
            }

            return $request->validate($rules, [], self::ATTR);
        }

        $key = $s['lines_key'];
        $raw = collect($request->input($key, []))->filter(fn ($l) => is_array($l));
        if ($s['mode'] === 'opname') {
            $lines = $raw->filter(fn ($l) => filled($l['item_id'] ?? null) && filled($l['qty_fisik'] ?? null));
        } else {
            $cols = array_column($s['columns'], 'key');
            $lines = $raw->filter(fn ($l) => collect($cols)->contains(fn ($c) => filled($l[$c] ?? null)));
        }
        $lines = $lines->map(function ($l) {
            foreach ($l as $k => $v) {
                if (is_string($v) && trim($v) === '') {
                    $l[$k] = null;
                }
            }

            return $l;
        });
        $request->merge([$key => $lines->values()->all()]);

        return $request->validate($rules, [], self::ATTR);
    }

    /** Pilihan dropdown yang dibutuhkan layar. $forForm: hanya yang aktif/relevan untuk dipilih; selain itu semua (untuk menampilkan nama). */
    private function lookups(array $s, LookupOptions $l, bool $forForm): array
    {
        $need = [];
        if ($forForm) {
            foreach (['fields', 'columns'] as $k) {
                foreach ($s[$k] ?? [] as $c) {
                    if (is_string($c['options'] ?? null)) {
                        $need[$c['options']] = true;
                    }
                }
            }
        }
        foreach (['show', 'line_show', 'index'] as $k) {
            foreach ($s[$k] ?? [] as $c) {
                if (($c[2] ?? '') === 'lookup') {
                    $need[$c[3]] = true;
                }
            }
        }
        if ($forForm && $s['mode'] === 'order') {
            $need['warehouses'] = $need['items'] = true;
        }

        $out = [];
        foreach (array_keys($need) as $key) {
            $out[$key] = match ($key) {
                'items' => $l->items($forForm),
                'warehouses' => $l->warehouses($forForm),
                'bank' => $l->bankAccounts($forForm),
                'contacts' => $l->contacts(false),
                'work_orders' => $l->runningWorkOrders(),
                'opname_orders' => $l->runningOpnameOrders(),
                'purchase_invoices' => $l->openPurchaseInvoices(),
                default => [],
            };
        }
        return $out;
    }

    private function form(string $doc, array $s, Model $d, bool $isEdit, LookupOptions $lookup): View
    {
        $lookups = $this->lookups($s, $lookup, true);
        $rows = [];
        $orderRows = [];

        if ($s['mode'] === 'lines' && $isEdit) {
            foreach ($d->{$s['lines_rel']} as $l) {
                $row = [];
                foreach ($s['columns'] as $c) {
                    $v = $l->{$c['key']};
                    $row[$c['key']] = ($c['type'] ?? '') === 'number' ? ($v === null ? '' : $this->n($v)) : $v;
                }
                $rows[] = $row;
            }
            // Pilihan yang sedang dipakai draft tetap muncul walau sudah tidak masuk daftar (mis. barang dinonaktifkan).
            $lookups = $this->withCurrent($s, $d, $lookups, $lookup);
        }

        if ($s['mode'] === 'opname') {
            $existing = [];
            if ($isEdit) {
                foreach (StockOpnameResultLine::query()->where('result_id', $d->getKey())->get() as $l) {
                    $existing[(int) $l->item_id] = ['qty_fisik' => $this->n($l->qty_fisik), 'harga_satuan' => $l->harga_satuan === null ? '' : $this->n($l->harga_satuan)];
                }
            }
            foreach (StockOpnameOrderLine::query()->where('order_id', $d->order_id)->orderBy('item_id')->get() as $l) {
                $orderRows[] = [
                    'item_id' => (int) $l->item_id, 'qty_sistem' => $this->n($l->qty_sistem),
                    'qty_fisik' => $existing[(int) $l->item_id]['qty_fisik'] ?? '', 'harga_satuan' => $existing[(int) $l->item_id]['harga_satuan'] ?? '',
                ];
            }
            $lookups['items'] = $lookup->items(false);
        }

        $orderNomor = null;
        if ($s['mode'] === 'opname') {
            $orderNomor = ($s['source']['model'])::query()->find($d->order_id)?->nomor;
        }

        return view('pages.stock.documents.form', [
            'doc' => $doc, 's' => $s, 'd' => $d, 'isEdit' => $isEdit, 'rows' => $rows, 'orderRows' => $orderRows,
            'lookups' => $lookups, 'orderNomor' => $orderNomor,
        ]);
    }

    /** Tambahkan pilihan yang dipakai dokumen ini bila tidak ada di daftar form (barang/gudang nonaktif). */
    private function withCurrent(array $s, Model $d, array $lookups, LookupOptions $lookup): array
    {
        foreach (['items' => 'item_id', 'warehouses' => 'warehouse_id'] as $name => $col) {
            if (! isset($lookups[$name])) {
                continue;
            }
            $full = $name === 'items' ? $lookup->items(false) : $lookup->warehouses(false);
            foreach ($d->{$s['lines_rel']} as $l) {
                $id = (int) ($l->{$col} ?? 0);
                if ($id > 0 && ! isset($lookups[$name][$id]) && isset($full[$id])) {
                    $lookups[$name][$id] = $full[$id];
                }
            }
        }

        return $lookups;
    }

    /** Angka dari DB (mis. "2.5000") menjadi "2.5"; pecahan nol dibuang. */
    private function n(mixed $v): string
    {
        $t = (string) $v;
        if (str_contains($t, '.')) {
            $t = rtrim(rtrim($t, '0'), '.');
        }

        return $t === '' || $t === '-' ? '0' : $t;
    }
}
