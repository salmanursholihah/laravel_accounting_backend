<?php

namespace App\Modules\Purchasing\Receipts;

use App\Models\User;
use App\Modules\Accounting\DocumentLinks\DocumentLinkService;
use App\Modules\Accounting\Posting\AbstractPostingHandler;
use App\Modules\Accounting\Posting\JournalRule;
use App\Modules\Accounting\Posting\PostingException;
use App\Modules\Accounting\Posting\PostingResult;
use App\Modules\Accounting\Posting\StockMovementResult;
use App\Modules\Accounting\Support\Money;
use App\Modules\Purchasing\Invoices\PurchaseInvoiceService;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Orders\PurchaseOrderService;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\ItemCategory;
use Illuminate\Database\Eloquent\Model;

/**
 * Posting Penerimaan Barang: stok masuk dengan biaya perolehan dari PO (tanpa PPN), jurnal
 * Dr Persediaan / Cr Barang Diterima Belum Ditagih. Qty terpenuhi di PO diperbarui di markPosted (baris PO dikunci);
 * void mengembalikannya. Nilai jurnal berasal dari hasil mutasi stok (ALG-05), sehingga selalu seimbang.
 */
class GoodsReceiptPostingHandler extends AbstractPostingHandler
{
    public const DOC = 'goods_receipt';

    public function journalRules(): array
    {
        return [
            new JournalRule(self::DOC, 'D', 'persediaan', '0', each: 'debit'),
            new JournalRule(self::DOC, 'K', 'barang_diterima_belum_ditagih', '0', each: 'kredit'),
        ];
    }

    public function docType(): string
    {
        return self::DOC;
    }

    public function feature(): string
    {
        return 'penerimaan_barang';
    }

    public function find(int $id, bool $lock = false): Model
    {
        $q = GoodsReceipt::query();
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->findOrFail($id)->load('lines');
    }

    public function tanggal(Model $doc): string
    {
        return $doc->tanggal->toDateString();
    }

    public function status(Model $doc): string
    {
        return (string) $doc->status;
    }

    public function validate(Model $doc, User $user): void
    {
        if ($doc->lines->isEmpty()) {
            throw PostingException::rule('Dokumen tidak punya baris.');
        }
        $po = PurchaseOrder::query()->find($doc->purchase_order_id);
        if (! $po || ! in_array($po->status, ['open', 'partial'], true)) {
            throw PostingException::rule('PO sudah tidak Open/Partial; penerimaan tidak bisa diposting.');
        }
        $this->assertQty($doc, false);
    }

    public function stockMovements(Model $doc): array
    {
        $items = Item::query()->whereIn('id', $doc->lines->pluck('item_id')->all())->get()->keyBy('id');
        $out = [];
        foreach ($doc->lines as $l) {
            $item = $items[$l->item_id];
            $qtyBase = PurchaseInvoiceService::toBaseQty($item, $l->unit_id ? (int) $l->unit_id : null, (string) $l->qty);
            $out[] = [
                'item_id' => (int) $item->getKey(), 'warehouse_id' => (int) $l->warehouse_id, 'arah' => 'in', 'qty' => $qtyBase,
                'harga_satuan' => Money::round(Money::div((string) $l->jumlah, $qtyBase)),
            ];
        }

        return $out;
    }

    public function ruleContext(Model $doc, ?array $taxes, StockMovementResult $stock): array
    {
        $items = Item::query()->whereIn('id', array_column($stock->lines, 'item_id'))->get()->keyBy('id');
        $cats = ItemCategory::query()->whereIn('id', $items->pluck('category_id')->filter()->all())->get()->keyBy('id');

        $debit = [];
        $kredit = [];
        foreach ($stock->lines as $s) {
            $item = $items[$s['item_id']];
            $akun = $item->akun_persediaan_id ?? ($item->category_id ? $cats[$item->category_id]->akun_persediaan_id : null);
            $memo = $item->kode . ' ' . $item->nama;
            $debit[] = ['amount' => $s['nilai'], 'account_id' => $akun, 'memo' => $memo];
            $kredit[] = ['amount' => $s['nilai'], 'account_id' => null, 'memo' => $memo];
        }

        return ['lists' => ['debit' => $debit, 'kredit' => $kredit], 'contact_id' => (int) $doc->contact_id];
    }

    public function markPosted(Model $doc, PostingResult $result, User $user): void
    {
        $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($doc->purchase_order_id);
        $this->assertQty($doc, true);

        $links = app(DocumentLinkService::class);
        foreach ($doc->lines as $l) {
            $pl = PurchaseOrderLine::query()->findOrFail($l->po_line_id);
            $pl->forceFill([
                'qty_diterima' => Money::round(Money::add((string) $pl->qty_diterima, (string) $l->qty)),
                'qty_sisa' => Money::round(Money::sub((string) $pl->qty_sisa, (string) $l->qty)),
            ])->save();
            $links->link('purchase_order', (int) $po->getKey(), self::DOC, (int) $doc->getKey(), (string) $l->qty, (string) $l->jumlah, (int) $pl->getKey(), (int) $l->getKey());
        }
        PurchaseOrderService::refreshStatus($po);

        $doc->forceFill([
            'nomor' => $result->nomor, 'status' => 'posted', 'journal_id' => $result->journalIds[0] ?? null,
            'diposting_oleh' => $user->getKey(), 'diposting_pada' => now(), 'updated_by' => $user->getKey(),
        ])->save();
    }

    public function blockers(Model $doc): array
    {
        return app(DocumentLinkService::class)->activeDescendants(self::DOC, (int) $doc->getKey());
    }

    public function restoreSources(Model $doc): void
    {
        $po = PurchaseOrder::query()->lockForUpdate()->find($doc->purchase_order_id);
        foreach ($doc->lines as $l) {
            $pl = PurchaseOrderLine::query()->lockForUpdate()->find($l->po_line_id);
            if ($pl) {
                $pl->forceFill([
                    'qty_diterima' => Money::round(Money::sub((string) $pl->qty_diterima, (string) $l->qty)),
                    'qty_sisa' => Money::round(Money::add((string) $pl->qty_sisa, (string) $l->qty)),
                ])->save();
            }
        }
        if ($po) {
            PurchaseOrderService::refreshStatus($po);
        }
    }

    public function markVoid(Model $doc, string $reason, User $user): void
    {
        $doc->forceFill(['status' => 'void', 'void_oleh' => $user->getKey(), 'void_pada' => now(), 'alasan_void' => $reason, 'updated_by' => $user->getKey()])->save();
    }

    public function eventPayload(Model $doc): array
    {
        return ['contact_id' => (int) $doc->contact_id, 'purchase_order_id' => (int) $doc->purchase_order_id];
    }

    public function journalMemo(Model $doc): ?string
    {
        return $doc->memo ?: ($doc->no_surat_jalan_pemasok ? 'SJ ' . $doc->no_surat_jalan_pemasok : null);
    }

    /** Qty penerimaan tidak boleh melebihi sisa PO (dengan $lock = baris PO dikunci, dipakai saat posting). */
    private function assertQty(Model $doc, bool $lock): void
    {
        $q = PurchaseOrderLine::query()->whereIn('id', $doc->lines->pluck('po_line_id')->all());
        $pls = ($lock ? $q->lockForUpdate() : $q)->get()->keyBy('id');
        foreach ($doc->lines as $l) {
            $pl = $pls[$l->po_line_id] ?? null;
            if (! $pl || Money::cmp((string) $l->qty, (string) $pl->qty_sisa) > 0) {
                throw PostingException::rule("Baris {$l->line_no}: qty {$l->qty} melebihi sisa PO " . ($pl->qty_sisa ?? '0') . '.');
            }
        }
    }
}
