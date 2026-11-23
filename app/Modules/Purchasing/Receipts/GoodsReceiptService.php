<?php

namespace App\Modules\Purchasing\Receipts;

use App\Models\User;
use App\Modules\Accounting\Approval\ApprovalService;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\Money;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Purchasing\Invoices\PurchaseInvoiceService;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\GoodsReceiptLine;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\PurchasingException;
use App\Modules\Stock\Models\Item;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Draft Penerimaan Barang (UC-40). Hanya dari PO Open/Partial. Klien mengirim po_line_no + qty (satuan baris PO);
 * harga, diskon, pajak, satuan, dan biaya perolehan diambil dari PO sehingga Penerimaan tidak bisa mengubah nilai.
 * Biaya perolehan baris = jumlah baris PO (setelah diskon baris) x porsi qty x (DPP / subtotal PO) agar diskon header
 * ikut teralokasi; PPN tidak ikut (PPN muncul di Faktur). Qty dibatasi sisa PO yang belum diterima.
 */
class GoodsReceiptService
{
    public const DOC = 'goods_receipt';

    public function __construct(private AuditLogger $audit, private PeriodService $periods)
    {
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'purchase_order_id' => ['required', 'integer'],
            'gudang_id' => ['nullable', 'integer'],
            'no_surat_jalan_pemasok' => ['nullable', 'string', 'max:80'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.po_line_no' => ['required', 'integer', 'min:1'],
            'lines.*.qty' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'lines.*.warehouse_id' => ['nullable', 'integer'],
            'lines.*.deskripsi' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function find(int $id): GoodsReceipt
    {
        return GoodsReceipt::query()->with('lines')->find($id) ?? throw PurchasingException::notFound('Penerimaan barang');
    }

    /** Baris PO yang masih bisa diterima (layar pilih barang). */
    public function receivable(int $poId): array
    {
        $po = PurchaseOrder::query()->find($poId) ?? throw PurchasingException::notFound('Pesanan pembelian');
        $items = Item::query()->whereIn('id', PurchaseOrderLine::query()->where('purchase_order_id', $poId)->pluck('item_id')->filter())->get()->keyBy('id');

        return [
            'purchase_order_id' => (int) $po->id, 'nomor' => $po->nomor, 'status' => $po->status,
            'lines' => PurchaseOrderLine::query()->where('purchase_order_id', $poId)->where('qty_sisa', '>', 0)->orderBy('line_no')->get()->map(fn ($l) => [
                'po_line_no' => (int) $l->line_no, 'item_id' => (int) $l->item_id, 'kode' => $items[$l->item_id]->kode ?? null, 'deskripsi' => $l->deskripsi,
                'unit_id' => $l->unit_id, 'qty_po' => (string) $l->qty, 'qty_diterima' => (string) $l->qty_diterima, 'qty_sisa' => (string) $l->qty_sisa, 'warehouse_id' => $l->warehouse_id,
            ])->values()->all(),
        ];
    }

    public function create(array $data, User $user): GoodsReceipt
    {
        return DB::transaction(function () use ($data, $user) {
            [$header, $lines] = $this->prepare($data);
            $doc = GoodsReceipt::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'create', null, $header + ['lines' => $lines], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    public function update(int $id, array $data, User $user): GoodsReceipt
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = GoodsReceipt::query()->lockForUpdate()->find($id) ?? throw PurchasingException::notFound('Penerimaan barang');
            $doc = app(ApprovalService::class)->releaseIfPending($doc, self::DOC);
            if ($doc->status !== 'draft') {
                throw PurchasingException::notDraft((string) $doc->status);
            }
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw PurchasingException::conflict();
            }
            if ((int) $data['purchase_order_id'] !== (int) $doc->purchase_order_id) {
                throw new PurchasingException('PO tidak bisa diganti. Hapus draf lalu buat baru.', 'po_locked');
            }
            [$header, $lines] = $this->prepare($data);
            $doc->forceFill($header + ['version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            GoodsReceiptLine::query()->where('goods_receipt_id', $doc->getKey())->delete();
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'update', null, $header + ['lines' => $lines], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $doc = GoodsReceipt::query()->lockForUpdate()->find($id) ?? throw PurchasingException::notFound('Penerimaan barang');
            if ($doc->status !== 'draft') {
                throw PurchasingException::notDraft((string) $doc->status);
            }
            $this->audit->log(self::DOC, $id, 'delete', $doc->getAttributes(), null, null, null, (int) $user->getKey());
            GoodsReceiptLine::query()->where('goods_receipt_id', $id)->delete();
            $doc->delete();
        });
    }

    /** Biaya perolehan (tanpa PPN) untuk qty yang diterima dari satu baris PO. */
    public static function costOf(PurchaseOrder $po, PurchaseOrderLine $pl, string $qty): string
    {
        $num = Money::mul(Money::mul((string) $pl->jumlah, $qty), (string) $po->dpp);
        $den = Money::mul((string) $pl->qty, (string) $po->subtotal);
        if (Money::isZero($den)) {
            return '0';
        }

        return Money::round(Money::div($num, $den));
    }

    /** @return array{0: array, 1: list<array>} */
    private function prepare(array $d): array
    {
        $tanggal = Carbon::parse($d['tanggal'])->toDateString();
        $this->periods->assertPostable($tanggal);

        $po = PurchaseOrder::query()->lockForUpdate()->find((int) $d['purchase_order_id']) ?? throw PurchasingException::notFound('Pesanan pembelian');
        if (! in_array($po->status, ['open', 'partial'], true)) {
            throw new PurchasingException("PO {$po->nomor} berstatus {$po->status}; penerimaan hanya dari PO Open atau Partial.", 'po_not_open');
        }
        if ($tanggal < $po->tanggal->toDateString()) {
            throw new PurchasingException('Tanggal penerimaan tidak boleh lebih awal dari tanggal PO.', 'date_before_po');
        }

        $header_wh = isset($d['gudang_id']) ? (int) $d['gudang_id'] : null;
        $poLines = PurchaseOrderLine::query()->where('purchase_order_id', $po->getKey())->get()->keyBy('line_no');
        $items = Item::query()->whereIn('id', $poLines->pluck('item_id')->filter()->all())->get()->keyBy('id');

        $lines = [];
        $seen = [];
        $perLine = [];
        foreach (array_values($d['lines'] ?? []) as $i => $l) {
            $n = $i + 1;
            $pl = $poLines->get((int) $l['po_line_no']) ?? throw new PurchasingException("Baris {$n}: baris PO #{$l['po_line_no']} tidak ada.", 'po_line_not_found');
            $item = $pl->item_id ? $items[$pl->item_id] : null;
            if (! $item || ! $item->isBarang()) {
                throw new PurchasingException("Baris {$n}: baris PO #{$pl->line_no} bukan barang persediaan.", 'not_stock_line');
            }
            if (isset($seen[$pl->line_no])) {
                throw new PurchasingException("Baris {$n}: baris PO #{$pl->line_no} dobel.", 'duplicate_line');
            }
            $seen[$pl->line_no] = true;

            $qty = Money::round((string) $l['qty']);
            if (Money::cmp($qty, '0') <= 0) {
                throw new PurchasingException("Baris {$n}: qty harus lebih dari 0.", 'line_qty');
            }
            if (Money::cmp($qty, (string) $pl->qty_sisa) > 0) {
                throw new PurchasingException("Baris {$n}: qty {$qty} melebihi sisa PO {$pl->qty_sisa}.", 'qty_exceeds_po');
            }
            PurchaseInvoiceService::toBaseQty($item, $pl->unit_id ? (int) $pl->unit_id : null, $qty);

            $whId = (int) ($l['warehouse_id'] ?? $header_wh ?? $pl->warehouse_id ?? 0);
            $wh = DB::table('warehouses')->where('company_id', $po->company_id)->where('id', $whId)->first();
            if (! $wh || ! $wh->is_aktif) {
                throw new PurchasingException("Baris {$n}: gudang tidak ditemukan atau nonaktif.", 'warehouse_invalid');
            }

            $lines[] = [
                'line_no' => $n, 'po_line_id' => (int) $pl->getKey(), 'item_id' => (int) $item->getKey(), 'deskripsi' => $l['deskripsi'] ?? $pl->deskripsi,
                'qty' => $qty, 'unit_id' => $pl->unit_id, 'harga' => (string) $pl->harga, 'diskon_persen' => (string) $pl->diskon_persen,
                'tax_code_id' => $pl->tax_code_id, 'jumlah' => self::costOf($po, $pl, $qty), 'warehouse_id' => $whId, 'qty_terpenuhi' => '0', 'qty_sisa' => '0',
            ];
        }
        if ($lines === []) {
            throw new PurchasingException('Penerimaan harus punya minimal satu baris.', 'no_lines');
        }

        return [[
            'tanggal' => $tanggal, 'contact_id' => (int) $po->contact_id, 'kode_mata_uang' => $po->kode_mata_uang, 'kurs' => $po->kurs,
            'purchase_order_id' => (int) $po->getKey(), 'gudang_id' => $header_wh, 'no_surat_jalan_pemasok' => $d['no_surat_jalan_pemasok'] ?? null, 'memo' => $d['memo'] ?? null,
        ], $lines];
    }

    private function writeLines(GoodsReceipt $doc, array $lines): void
    {
        foreach ($lines as $l) {
            GoodsReceiptLine::query()->create($l + ['company_id' => $doc->company_id, 'goods_receipt_id' => $doc->getKey()]);
        }
    }
}
