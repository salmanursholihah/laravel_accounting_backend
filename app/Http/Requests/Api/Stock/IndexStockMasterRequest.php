<?php

namespace App\Http\Requests\Api\Stock;

use Illuminate\Foundation\Http\FormRequest;

/** Index StockMaster (aturan dari StockMasterController::index). */
class IndexStockMasterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'string', 'max:50'],
            'is_aktif' => ['sometimes', 'boolean'],
            'tipe' => ['sometimes', 'in:barang,jasa'],
            'after_id' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
