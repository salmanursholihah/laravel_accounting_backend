<?php

namespace App\Services\Stock\Reports;

use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pemenuhan Pesanan (hanya baca): baris Pesanan Penjualan berstatus open/partial yang masih punya sisa,
 * dibandingkan dengan saldo stok di gudang barisnya. Angka diambil dari kolom qty_terpenuhi, qty_dikirim, dan qty_sisa.
 */
class OrderFulfillmentService
{
    public function __construct(private CurrentCompany $current)
    {
    }

    /** @param array{warehouse_id?: int|string|null, q?: string|null, hanya_kurang?: bool} $f @return Collection<int, object> */
    public function list(array $f = []): Collection
    {
        $cid = $this->current->id();
        $q = DB::table('sales_orders_lines as l')
            ->join('sales_orders as o', fn ($j) => $j->on('o.id', '=', 'l.sales_order_id')->on('o.company_id', '=', 'l.company_id'))
            ->join('items as i', fn ($j) => $j->on('i.id', '=', 'l.item_id')->on('i.company_id', '=', 'l.company_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'o.contact_id')->on('c.company_id', '=', 'o.company_id'))
            ->leftJoin('warehouses as w', fn ($j) => $j->on('w.id', '=', 'l.warehouse_id')->on('w.company_id', '=', 'l.company_id'))
            ->leftJoin('stock_balances as sb', fn ($j) => $j->on('sb.item_id', '=', 'l.item_id')->on('sb.warehouse_id', '=', 'l.warehouse_id')->on('sb.company_id', '=', 'l.company_id'))
            ->where('l.company_id', $cid)
            ->whereIn('o.status', ['open', 'partial'])
            ->whereNotNull('l.item_id')
            ->where('i.tipe', 'barang')
            ->leftJoin('stock_reservations as rs', fn ($j) => $j->on('rs.sales_order_line_id', '=', 'l.id')->on('rs.company_id', '=', 'l.company_id'))
            ->where('l.qty_sisa', '>', 0);

        if (! empty($f['warehouse_id'])) {
            $q->where('l.warehouse_id', (int) $f['warehouse_id']);
        }
        if (! empty($f['q'])) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $f['q']) . '%';
            $q->where(fn ($w) => $w->where('o.nomor', 'like', $like)->orWhere('c.nama', 'like', $like)
                ->orWhere('i.kode', 'like', $like)->orWhere('i.nama', 'like', $like));
        }
        if (! empty($f['hanya_kurang'])) {
            $q->whereRaw('COALESCE(sb.qty_saldo, 0) < l.qty_sisa');
        }

        return $q->orderBy('o.tanggal')->orderBy('o.id')->orderBy('l.line_no')->limit(300)->get([
            'o.id as order_id', 'o.nomor', 'o.tanggal', 'o.tanggal_kirim_diminta', 'o.status', 'c.nama as pelanggan',
            'i.kode', 'i.nama as barang', 'w.nama as gudang',
            'l.id as line_id', 'l.qty', 'l.qty_terpenuhi', 'l.qty_dikirim', 'l.qty_sisa', DB::raw('COALESCE(sb.qty_saldo, 0) as qty_stok'),
            DB::raw('COALESCE(LEAST(rs.qty, l.qty_sisa), 0) as qty_ditahan'),
            DB::raw("(SELECT COALESCE(SUM(LEAST(r2.qty, GREATEST(l2.qty_sisa, 0))), 0) FROM stock_reservations r2
                JOIN sales_orders_lines l2 ON l2.id = r2.sales_order_line_id AND l2.company_id = r2.company_id
                JOIN sales_orders o2 ON o2.id = l2.sales_order_id AND o2.company_id = l2.company_id
                WHERE r2.company_id = l.company_id AND r2.item_id = l.item_id AND r2.warehouse_id = l.warehouse_id
                AND o2.status IN ('open', 'partial')) as qty_ditahan_total"),
        ]);
    }
}
