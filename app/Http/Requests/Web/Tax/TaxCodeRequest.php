<?php

namespace App\Http\Requests\Web\Tax;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Simpan kode pajak dari formulir Web. Tarif diisi dalam persen (mis. 11) dan diubah ke pecahan (0.11) seperti di API.
 * Saat Ubah, kode dan jenis tidak bisa diganti (tidak dikirim formulir).
 */
class TaxCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $persen = $this->input('tarif_persen');
        $this->merge([
            'tarif' => is_numeric($persen) ? bcdiv((string) $persen, '100', 6) : $persen,
            'dpp_pembilang' => $this->filled('dpp_pembilang') ? $this->input('dpp_pembilang') : 1,
            'dpp_penyebut' => $this->filled('dpp_penyebut') ? $this->input('dpp_penyebut') : 1,
        ]);
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return [
            'kode' => $create ? ['required', 'string', 'max:30', 'regex:/^[0-9A-Za-z\-._]+$/'] : ['prohibited'],
            'jenis' => $create ? ['required', 'in:ppn,ppnbm,pph'] : ['prohibited'],
            'nama' => ['required', 'string', 'max:120'],
            'tarif_persen' => ['required', 'numeric', 'between:0,100'],
            'tarif' => ['required', 'numeric', 'between:0,1'],
            'dpp_pembilang' => ['integer', 'min:1', 'max:65535'],
            'dpp_penyebut' => ['integer', 'min:1', 'max:65535'],
            'akun_penjualan_id' => ['nullable', 'integer'],
            'akun_pembelian_id' => ['nullable', 'integer'],
            'berlaku_dari' => ['required', 'date'],
            'berlaku_sampai' => ['nullable', 'date', 'after_or_equal:berlaku_dari'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['tarif_persen' => 'tarif', 'dpp_pembilang' => 'DPP pembilang', 'dpp_penyebut' => 'DPP penyebut',
            'akun_penjualan_id' => 'akun penjualan', 'akun_pembelian_id' => 'akun pembelian',
            'berlaku_dari' => 'berlaku dari', 'berlaku_sampai' => 'berlaku sampai'];
    }
}
