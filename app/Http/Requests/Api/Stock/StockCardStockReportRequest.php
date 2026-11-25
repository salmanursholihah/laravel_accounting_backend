<?php

namespace App\Http\Requests\Api\Stock;

use Illuminate\Foundation\Http\FormRequest;

/** StockCard StockReport (aturan dari StockReportController::stockCard). */
class StockCardStockReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'item_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer'],
            'dari' => ['required', 'date'],
            'sampai' => ['required', 'date', 'after_or_equal:dari'],
            'after_id' => ['sometimes', 'integer'],
            'limit' => ['sometimes', 'integer', 'between:1,200'],
        ];
    }
}
