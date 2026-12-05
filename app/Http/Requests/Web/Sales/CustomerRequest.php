<?php

namespace App\Http\Requests\Web\Sales;

use Illuminate\Foundation\Http\FormRequest;

/** Simpan/ubah pelanggan dari formulir Web. Aturan setara Api\Sales\StoreCustomerRequest, tetapi kode dan nama wajib. */
class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'limit_kredit' => $this->filled('limit_kredit') ? $this->input('limit_kredit') : '0',
            'level_harga' => $this->filled('level_harga') ? $this->input('level_harga') : 1,
        ]);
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
            'nik' => ['nullable', 'regex:/^\d{16}$/'],
            'nama_kontak' => ['nullable', 'string', 'max:150'],
            'ponsel' => ['nullable', 'string', 'max:30'],
            'is_aktif' => ['sometimes', 'boolean'],
            'customer_category_id' => ['nullable', 'integer'],
            'payment_term_id' => ['nullable', 'integer'],
            'limit_kredit' => ['required', 'numeric', 'min:0'],
            'level_harga' => ['required', 'integer', 'between:1,10'],
        ];
    }

    public function attributes(): array
    {
        return ['limit_kredit' => 'limit kredit', 'level_harga' => 'level harga', 'customer_category_id' => 'kategori', 'payment_term_id' => 'syarat pembayaran'];
    }
}
