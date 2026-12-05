<?php

namespace App\Services\Stock\Reservations;

use App\Exceptions\StockException;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reservasi stok per baris Pesanan Penjualan. Reservasi efektif = MIN(qty ditahan, qty_sisa baris) dan hanya untuk
 * pesanan berstatus open/partial, sehingga pengiriman, pembatalan, dan penutupan pesanan otomatis melepas tahanan
 * tanpa kait ke kode lain. Stok tersedia = saldo - reservasi efektif pesanan lain.
 */
class StockReservationService
{
    public function __construct(private CurrentCompany $current)
    {
    }

    /** Qty efektif yang ditahan pada (barang, gudang), tanpa pesanan/baris tertentu. */
    public function reservedByOthers(int $itemId, int $warehouseId, ?int $excludeOrderId = null, ?int $excludeLineId = null): string
    {
        if (! Schema::hasTable('stock_reservations')) {
            return '0';
        }
        $q = DB::table('stock_reservations as r')
            ->join('sales_orders_lines as l', fn ($j) => $j->on('l.id', '=', 'r.sales_order_line_id')->on('l.company_id', '=', 'r.company_id'))
            ->join('sales_orders as o', fn ($j) => $j->on('o.id', '=', 'l.sales_order_id')->on('o.company_id', '=', 'l.company_id'))
            ->where('r.company_id', $this->current->id())
            ->where('r.item_id', $itemId)->where('r.warehouse_id', $warehouseId)
            ->whereIn('o.status', ['open', 'partial']);
        if ($excludeOrderId !== null) {
            $q->where('r.sales_order_id', '!=', $excludeOrderId);
        }
        if ($excludeLineId !== null) {
            $q->where('r.sales_order_line_id', '!=', $excludeLineId);
        }

        return (string) ($q->selectRaw('COALESCE(SUM(LEAST(r.qty, GREATEST(l.qty_sisa, 0))), 0) as total')->value('total') ?? '0');
    }

    public function reserve(int $lineId, string $qty): void
    {
        $cid = $this->current->id();
        if (! preg_match('/^\d+(\.\d{1,4})?$/', $qty) || (float) $qty <= 0) {
            throw new StockException('Qty yang ditahan harus lebih dari 0.', 'reservation_qty');
        }

        DB::transaction(function () use ($cid, $lineId, $qty) {
            $l = DB::table('sales_orders_lines as l')->join('sales_orders as o', fn ($j) => $j->on('o.id', '=', 'l.sales_order_id')->on('o.company_id', '=', 'l.company_id'))
                ->where('l.company_id', $cid)->where('l.id', $lineId)->lockForUpdate()
                ->first(['l.id', 'l.sales_order_id', 'l.item_id', 'l.warehouse_id', 'l.qty_sisa', 'o.status']);
            if (! $l || ! in_array($l->status, ['open', 'partial'], true)) {
                throw new StockException('Baris pesanan tidak ditemukan atau pesanannya tidak lagi berjalan.', 'reservation_line');
            }
            $tipe = $l->item_id ? DB::table('items')->where('company_id', $cid)->where('id', $l->item_id)->value('tipe') : null;
            if ($tipe !== 'barang' || ! $l->warehouse_id) {
                throw new StockException('Hanya baris barang dengan gudang yang bisa ditahan stoknya.', 'reservation_line');
            }
            if ((float) $qty > (float) $l->qty_sisa) {
                throw new StockException("Qty ditahan melebihi sisa pesanan ({$l->qty_sisa}).", 'reservation_over_order');
            }

            $saldo = (string) (DB::table('stock_balances')->where('company_id', $cid)->where('item_id', $l->item_id)->where('warehouse_id', $l->warehouse_id)->value('qty_saldo') ?? '0');
            $lain = $this->reservedByOthers((int) $l->item_id, (int) $l->warehouse_id, null, (int) $l->id);
            $tersedia = (float) $saldo - (float) $lain;
            if ((float) $qty > $tersedia + 0.00005) {
                throw new StockException('Stok tersedia tidak cukup untuk ditahan: tersedia ' . rtrim(rtrim(number_format(max($tersedia, 0), 4, '.', ''), '0'), '.') . '.', 'reservation_insufficient');
            }

            DB::table('stock_reservations')->updateOrInsert(
                ['company_id' => $cid, 'sales_order_line_id' => $lineId],
                ['sales_order_id' => $l->sales_order_id, 'item_id' => $l->item_id, 'warehouse_id' => $l->warehouse_id, 'qty' => $qty,
                    'created_by' => auth()->id(), 'updated_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()],
            );
        });
    }

    public function release(int $lineId): void
    {
        DB::table('stock_reservations')->where('company_id', $this->current->id())->where('sales_order_line_id', $lineId)->delete();
    }
}
