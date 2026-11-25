<?php

namespace App\Http\Requests\Api\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** Buat syarat pembayaran. */
class StorePaymentTermRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:80'],
            'jumlah_hari' => ['required', 'integer', 'between:0,3650'],
            'diskon_persen' => ['sometimes', 'numeric', 'between:0,100'],
            'diskon_hari' => ['sometimes', 'integer', 'between:0,3650'],
        ];
    }
}