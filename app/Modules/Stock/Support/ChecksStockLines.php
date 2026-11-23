<?php

namespace App\Modules\Stock\Support;

use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\Warehouse;
use App\Modules\Stock\StockException;

trait ChecksStockLines
{
    protected function stockItem(int $id, int $n): Item
    {
        $item = Item::query()->find($id);
        if (! $item || ! $item->isBarang()) {
            throw StockException::invalid("Baris {$n}: barang tidak ditemukan atau bertipe jasa.", 'not_stock_item');
        }
        if (! $item->is_aktif) {
            throw StockException::inactive('Barang', $item->kode);
        }

        return $item;
    }

    protected function activeWarehouse(int $id, string $label = 'Gudang'): Warehouse
    {
        $wh = Warehouse::query()->find($id);
        if (! $wh) {
            throw StockException::invalid("{$label} tidak ditemukan.", 'warehouse_not_found');
        }
        if (! $wh->is_aktif) {
            throw StockException::inactive($label, $wh->kode);
        }

        return $wh;
    }

    protected function positiveQty(mixed $v, string $label): string
    {
        $q = bcadd((string) $v, '0', 4);
        if (bccomp($q, '0', 4) <= 0) {
            throw StockException::invalid("{$label}: qty harus lebih dari 0.", 'line_qty');
        }

        return $q;
    }
}
