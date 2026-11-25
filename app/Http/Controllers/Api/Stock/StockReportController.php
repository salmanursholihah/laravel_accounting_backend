<?php

namespace App\Http\Controllers\Api\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Stock\PerWarehouseStockReportRequest;
use App\Http\Requests\Api\Stock\StockCardStockReportRequest;
use App\Services\Platform\Access\PermissionChecker;
use App\Models\Item;
use App\Models\Warehouse;
use App\Services\Stock\Reports\StockReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockReportController extends Controller
{
    public function __construct(private StockReportService $reports, private PermissionChecker $permissions)
    {
    }

    /** HPP dan nilai persediaan hanya untuk pemegang hak khusus lihat_hpp (Tahap 2 bagian 4). */
    private function withCost(Request $request): bool
    {
        return $this->permissions->can($request->user(), 'khusus', 'lihat_hpp');
    }

    public function perWarehouse(PerWarehouseStockReportRequest $request): JsonResponse
    {
        $f = $request->validated();

        return response()->json($this->reports->perWarehouse($f, $this->withCost($request)));
    }

    public function stockCard(StockCardStockReportRequest $request): JsonResponse
    {
        $f = $request->validated();
        // barang/gudang harus milik perusahaan aktif (CompanyScope): 404 bila tidak
        Item::query()->findOrFail((int) $f['item_id']);
        Warehouse::query()->findOrFail((int) $f['warehouse_id']);

        return response()->json($this->reports->stockCard(
            (int) $f['item_id'], (int) $f['warehouse_id'], $request->date('dari')->toDateString(), $request->date('sampai')->toDateString(),
            $this->withCost($request), isset($f['after_id']) ? (int) $f['after_id'] : null, (int) ($f['limit'] ?? 100),
        ));
    }
}
