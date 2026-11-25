<?php

namespace App\Http\Requests\Api\Stock;

use Illuminate\Foundation\Http\FormRequest;

/** PerWarehouse StockReport (aturan dari StockReportController::perWarehouse). */
class PerWarehouseStockReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'warehouse_id' => ['sometimes', 'integer'],
            'item_id' => ['sometimes', 'integer'],
            'hanya_ada_stok' => ['sometimes', 'boolean'],
            'q' => ['sometimes', 'string', 'max:50'],
            'after_item_id' => ['sometimes', 'integer'],
            'after_warehouse_id' => ['sometimes', 'integer'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
