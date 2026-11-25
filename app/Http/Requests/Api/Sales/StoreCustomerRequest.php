<?php

namespace App\Http\Requests\Api\Sales;

use Illuminate\Foundation\Http\FormRequest;

/** Buat pelanggan (contact_id boleh diisi). */
class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'contact_id' => ['nullable', 'integer'],
            'kode' => ['sometimes', 'string', 'max:30'],
            'nama' => ['sometimes', 'string', 'max:190'],
            'alamat' => ['nullable', 'string'],
            'kota' => ['nullable', 'string', 'max:100'],
            'telepon' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'npwp' => ['nullable', 'string', 'max:25'],
            'is_aktif' => ['sometimes', 'boolean'],
            'customer_category_id' => ['nullable', 'integer'],
            'limit_kredit' => ['sometimes', 'numeric', 'min:0'],
            'payment_term_id' => ['nullable', 'integer'],
            'level_harga' => ['sometimes', 'integer', 'between:1,10'],
            'salesperson_id' => ['nullable', 'integer'],
            'akun_piutang_override_id' => ['nullable', 'integer'],
        ];
    }
}