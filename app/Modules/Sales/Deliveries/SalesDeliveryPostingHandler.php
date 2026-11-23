<?php

namespace App\Modules\Sales\Deliveries;

use App\Models\User;
use App\Modules\Accounting\DocumentLinks\DocumentLinkService;
use App\Modules\Accounting\Posting\AbstractPostingHandler;
use App\Modules\Accounting\Posting\JournalRule;
use App\Modules\Accounting\Posting\PostingException;
use App\Modules\Accounting\Posting\PostingResult;
use App\Modules\Accounting\Posting\StockMovementResult;
use App\Modules\Accounting\Support\Money;
use App\Modules\Sales\Invoices\SalesInvoiceService;
use App\Modules\Sales\Models\SalesDelivery;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\Orders\SalesOrderService;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\ItemCategory;
use Illuminate\Database\Eloquent\Model;

/**
 * Posting Pengiriman Pesanan: stok keluar pada HPP rata-rata saat kirim (ALG-05) dan jurnal
 * Dr Barang Terkirim Belum Ditagih / Cr Persediaan (Tahap 4). qty_dikirim/qty_sisa Pesanan diperbarui di markPosted
 * (baris Pesanan dikunci); void mengembalikannya. PENTING: sampai B6b (Faktur dari Pengiriman) akun perantara itu belum terlunasi.
 */
class SalesDeliveryPostingHandler extends AbstractPostingHandler
{
    public const DOC = 'sales_delivery';

    public function journalRules(): array
    {
        return [
            new JournalRule(self::DOC, 'D', 'barang_terkirim_belum_ditagih', '0', each: 'debit'),
            new JournalRule(self::DOC, 'K', 'persediaan', '0', each: 'kredit'),
        ];
    }

    public function docType(): string
    {
        return self::DOC;
    }

    public function feature(): string
    {
        return 'pengiriman_pesanan';
    }

    public function find(int $id, bool $lock = false): Model
    {
        $q = SalesDelivery::query();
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
        $so = SalesOrder::query()->find($doc->sales_order_id);
        if (! $so || ! in_array($so->status, ['open', 'partial'], true)) {
            throw PostingException::rule('Pesanan sudah tidak Open/Partial; pengiriman tidak bisa diposting.');
        }
        $this->assertQty($doc, false);
    }

    public function stockMovements(Model $doc): array
    {
        $items = Item::query()->whereIn('id', $doc->lines->pluck('item_id')->all())->get()->keyBy('id');
        $out = [];
        foreach ($doc->lines as $l) {
            $item = $items[$l->item_id];
            $out[] = [
                'item_id' => (int) $item->getKey(), 'warehouse_id' => (int) $l->warehouse_id, 'arah' => 'out',
                'qty' => SalesInvoiceService::toBaseQty($item, $l->unit_id ? (int) $l->unit_id : null, (string) $l->qty),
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
            $debit[] = ['amount' => $s['nilai'], 'account_id' => null, 'memo' => $memo];
            $kredit[] = ['amount' => $s['nilai'], 'account_id' => $akun, 'memo' => $memo];
        }

        return ['lists' => ['debit' => $debit, 'kredit' => $kredit], 'contact_id' => (int) $doc->contact_id];
    }

    public function markPosted(Model $doc, PostingResult $result, User $user): void
    {
        $so = SalesOrder::query()->lockForUpdate()->findOrFail($doc->sales_order_id);
        $this->assertQty($doc, true);

        $links = app(DocumentLinkService::class);
        // B6b: simpan HPP saat kirim per baris (urutan gerakan stok = urutan baris) sebagai dasar Cr Barang Terkirim di Faktur
        foreach ($doc->lines->values() as $i => $l) {
            $l->forceFill(['hpp_nilai' => $result->stock->lines[$i]['nilai'] ?? '0', 'qty_ditagih' => '0', 'hpp_ditagih' => '0'])->save();
        }
        $doc->forceFill(['status_faktur' => 'belum'])->save();
        foreach ($doc->lines as $l) {
            $sl = SalesOrderLine::query()->findOrFail($l->so_line_id);
            $sl->forceFill([
                'qty_dikirim' => Money::round(Money::add((string) $sl->qty_dikirim, (string) $l->qty)),
                'qty_sisa' => Money::round(Money::sub((string) $sl->qty_sisa, (string) $l->qty)),
            ])->save();
            $links->link('sales_order', (int) $so->getKey(), self::DOC, (int) $doc->getKey(), (string) $l->qty, (string) $l->jumlah, (int) $sl->getKey(), (int) $l->getKey());
        }
        SalesOrderService::refreshStatus($so);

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
        $so = SalesOrder::query()->lockForUpdate()->find($doc->sales_order_id);
        foreach ($doc->lines as $l) {
            $sl = SalesOrderLine::query()->lockForUpdate()->find($l->so_line_id);
            if ($sl) {
                $sl->forceFill([
                    'qty_dikirim' => Money::round(Money::sub((string) $sl->qty_dikirim, (string) $l->qty)),
                    'qty_sisa' => Money::round(Money::add((string) $sl->qty_sisa, (string) $l->qty)),
                ])->save();
            }
        }
        if ($so) {
            SalesOrderService::refreshStatus($so);
        }
    }

    public function markVoid(Model $doc, string $reason, User $user): void
    {
        $doc->forceFill(['status' => 'void', 'void_oleh' => $user->getKey(), 'void_pada' => now(), 'alasan_void' => $reason, 'updated_by' => $user->getKey()])->save();
    }

    public function eventPayload(Model $doc): array
    {
        return ['contact_id' => (int) $doc->contact_id, 'sales_order_id' => (int) $doc->sales_order_id];
    }

    public function journalMemo(Model $doc): ?string
    {
        return $doc->memo ?: ($doc->no_resi ? 'Resi ' . $doc->no_resi : null);
    }

    /** Qty pengiriman tidak boleh melebihi sisa Pesanan (dengan $lock = baris Pesanan dikunci, dipakai saat posting). */
    private function assertQty(Model $doc, bool $lock): void
    {
        $q = SalesOrderLine::query()->whereIn('id', $doc->lines->pluck('so_line_id')->all())->orderBy('id');
        $sls = ($lock ? $q->lockForUpdate() : $q)->get()->keyBy('id');
        foreach ($doc->lines as $l) {
            $sl = $sls[$l->so_line_id] ?? null;
            if (! $sl || Money::cmp((string) $l->qty, (string) $sl->qty_sisa) > 0) {
                throw PostingException::rule("Baris {$l->line_no}: qty {$l->qty} melebihi sisa pesanan " . ($sl->qty_sisa ?? '0') . '.');
            }
        }
    }
}
