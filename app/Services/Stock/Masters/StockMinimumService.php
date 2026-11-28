<?php

namespace App\Services\Stock\Masters;

use App\Exceptions\MasterException;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Stok minimum per barang per gudang (kolom stok_minimum di stock_balances). Hanya menyentuh kolom itu; saldo dan nilai tidak diubah. */
class StockMinimumService
{
    public function __construct(private CurrentCompany $current, private AuditLogger $audit)
    {
    }

    public function rules(): array
    {
        return [
            'item_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer'],
            'stok_minimum' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
        ];
    }

    /** Barang yang punya minimum. $onlyBelow = hanya yang saldonya sudah sama atau di bawah minimum. @return Collection<int, object> */
    public function list(bool $onlyBelow = false): Collection
    {
        $q = DB::table('stock_balances as sb')
            ->join('items as i', fn ($j) => $j->on('i.id', '=', 'sb.item_id')->on('i.company_id', '=', 'sb.company_id'))
            ->join('warehouses as w', fn ($j) => $j->on('w.id', '=', 'sb.warehouse_id')->on('w.company_id', '=', 'sb.company_id'))
            ->where('sb.company_id', $this->current->id())->where('i.tipe', 'barang')->where('sb.stok_minimum', '>', 0);
        if ($onlyBelow) {
            $q->whereColumn('sb.qty_saldo', '<=', 'sb.stok_minimum');
        }

        return $q->orderByRaw('(sb.qty_saldo - sb.stok_minimum) asc')->orderBy('i.kode')->limit(500)
            ->get(['sb.item_id', 'sb.warehouse_id', 'i.kode', 'i.nama', 'w.nama as gudang', 'sb.qty_saldo', 'sb.stok_minimum']);
    }

    public function set(int $itemId, int $warehouseId, string $minimum, ?int $uid = null): void
    {
        $cid = $this->current->id();
        if (! DB::table('items')->where('company_id', $cid)->where('id', $itemId)->where('tipe', 'barang')->exists()) {
            throw new MasterException('Barang tidak ditemukan atau bukan barang stok.');
        }
        if (! DB::table('warehouses')->where('company_id', $cid)->where('id', $warehouseId)->exists()) {
            throw new MasterException('Gudang tidak ditemukan.');
        }
        DB::transaction(function () use ($cid, $itemId, $warehouseId, $minimum, $uid) {
            DB::table('stock_balances')->insertOrIgnore([
                'company_id' => $cid, 'item_id' => $itemId, 'warehouse_id' => $warehouseId,
                'qty_saldo' => 0, 'nilai_saldo' => 0, 'hpp_rata_rata' => 0, 'stok_minimum' => 0, 'perlu_hitung_ulang' => 0, 'updated_at' => now(),
            ]);
            $before = DB::table('stock_balances')->where('company_id', $cid)->where('item_id', $itemId)->where('warehouse_id', $warehouseId)->value('stok_minimum');
            DB::table('stock_balances')->where('company_id', $cid)->where('item_id', $itemId)->where('warehouse_id', $warehouseId)->update(['stok_minimum' => $minimum]);
            $this->audit->log('stock_minimum', $itemId, 'update', ['stok_minimum' => (string) $before, 'warehouse_id' => $warehouseId], ['stok_minimum' => $minimum, 'warehouse_id' => $warehouseId], null, null, $uid);
        });
    }
}
