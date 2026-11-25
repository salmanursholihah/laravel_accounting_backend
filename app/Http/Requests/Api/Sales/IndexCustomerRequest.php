<?php

namespace App\Http\Requests\Api\Sales;

use Illuminate\Foundation\Http\FormRequest;

/** Filter daftar pelanggan. */
class IndexCustomerRequest extends FormRequest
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