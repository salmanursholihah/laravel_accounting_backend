<?php

namespace App\Http\Requests\Api\Stock;

use Illuminate\Foundation\Http\FormRequest;

/** Update OpeningStock (aturan dari OpeningStockController::update). */
class UpdateOpeningStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rows' => ['present', 'array', 'max:5000'],
            'rows.*.item_id' => ['required', 'integer'],
            'rows.*.warehouse_id' => ['required', 'integer'],
            'rows.*.qty' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'rows.*.harga_satuan' => ['required', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
        ];
    }
}
