<?php

namespace App\Http\Requests\Api\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** Store TaxCode (aturan dari TaxCodeController::store). */
class StoreTaxCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:30', 'regex:/^[0-9A-Za-z\-._]+$/'],
            'nama' => ['required', 'string', 'max:120'],
            'jenis' => ['required', 'in:ppn,ppnbm,pph'],
            'tarif' => ['required', 'numeric', 'between:0,1'],
            'dpp_pembilang' => ['sometimes', 'integer', 'min:1', 'max:65535'],
            'dpp_penyebut' => ['sometimes', 'integer', 'min:1', 'max:65535'],
            'akun_penjualan_id' => ['nullable', 'integer'],
            'akun_pembelian_id' => ['nullable', 'integer'],
            'berlaku_dari' => ['required', 'date'],
            'berlaku_sampai' => ['nullable', 'date', 'after_or_equal:berlaku_dari'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }
}
