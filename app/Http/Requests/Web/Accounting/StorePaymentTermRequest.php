<?php

namespace App\Http\Requests\Web\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah syarat pembayaran dari formulir Web. Aturan = Api\Accounting\StorePaymentTermRequest;
 * isian diskon yang dikosongkan di formulir dianggap 0 (formulir selalu mengirim semua kolom).
 */
class StorePaymentTermRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'diskon_persen' => $this->filled('diskon_persen') ? $this->input('diskon_persen') : '0',
            'diskon_hari' => $this->filled('diskon_hari') ? $this->input('diskon_hari') : '0',
        ]);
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

    public function attributes(): array
    {
        return [
            'nama' => 'nama',
            'jumlah_hari' => 'jumlah hari',
            'diskon_persen' => 'diskon pelunasan',
            'diskon_hari' => 'hari diskon',
        ];
    }
}
