<?php

namespace App\Http\Controllers\Web\Reports;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Warehouse;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Stock\Reports\StockReportService;
use App\Support\Web\LookupOptions;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Kartu Stok (StockReportService::stockCard). Hak mengikuti API: barang_per_gudang. Kolom harga/nilai hanya bila punya hak khusus lihat_hpp. */
class StockCardController extends Controller
{
    public function index(Request $request, StockReportService $svc, LookupOptions $lookup, PermissionChecker $checker): View
    {
        $f = $request->validate([
            'item_id' => ['sometimes', 'nullable', 'integer'],
            'warehouse_id' => ['sometimes', 'nullable', 'integer'],
            'dari' => ['sometimes', 'nullable', 'date'],
            'sampai' => ['sometimes', 'nullable', 'date', 'after_or_equal:dari'],
            'after_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        $f['dari'] = $f['dari'] ?? now()->startOfMonth()->toDateString();
        $f['sampai'] = $f['sampai'] ?? now()->toDateString();
        $withCost = $checker->can($request->user(), 'khusus', 'lihat_hpp');

        $data = null;
        if (! empty($f['item_id']) || ! empty($f['warehouse_id'])) {
            if (empty($f['item_id']) || empty($f['warehouse_id'])) {
                throw ValidationException::withMessages([empty($f['item_id']) ? 'item_id' : 'warehouse_id' => 'Pilih barang dan gudang.']);
            }
            // terfilter perusahaan aktif (BelongsToCompany); id perusahaan lain = tidak ditemukan
            if (Item::query()->find((int) $f['item_id']) === null) {
                throw ValidationException::withMessages(['item_id' => 'Barang tidak ditemukan.']);
            }
            if (Warehouse::query()->find((int) $f['warehouse_id']) === null) {
                throw ValidationException::withMessages(['warehouse_id' => 'Gudang tidak ditemukan.']);
            }
            $data = $svc->stockCard(
                (int) $f['item_id'], (int) $f['warehouse_id'], $f['dari'], $f['sampai'], $withCost,
                ! empty($f['after_id']) ? (int) $f['after_id'] : null, 100,
            );
        }

        return view('pages.reports.stock-card', [
            'f' => $f, 'data' => $data, 'withCost' => $withCost,
            'items' => $lookup->items(false), 'warehouses' => $lookup->warehouses(false),
        ]);
    }
}
