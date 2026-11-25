<?php

namespace App\Http\Requests\Api\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

/** Index Supplier (aturan dari SupplierController::index). */
class IndexSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'string', 'max:50'],
            'aktif' => ['sometimes', 'boolean'],
            'after_id' => ['sometimes', 'integer'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
