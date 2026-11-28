<?php

namespace App\Http\Requests\Web\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

/** Simpan/ubah pemasok dari formulir Web. Aturan setara pemasok di API; kode dan nama wajib. */
class SupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:30'],
            'nama' => ['required', 'string', 'max:190'],
            'alamat' => ['nullable', 'string'],
            'kota' => ['nullable', 'string', 'max:100'],
            'telepon' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'npwp' => ['nullable', 'string', 'max:25'],
            'is_aktif' => ['sometimes', 'boolean'],
            'supplier_category_id' => ['nullable', 'integer'],
            'payment_term_id' => ['nullable', 'integer'],
            'no_rekening' => ['nullable', 'string', 'max:60'],
        ];
    }

    public function attributes(): array
    {
        return ['supplier_category_id' => 'kategori', 'payment_term_id' => 'syarat pembayaran', 'no_rekening' => 'nomor rekening'];
    }
}
