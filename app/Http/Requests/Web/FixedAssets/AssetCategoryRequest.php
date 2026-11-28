<?php

namespace App\Http\Requests\Web\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

/** Simpan Kategori Aset dari formulir Web. Aturan akun (tipe, aktif, bukan induk) ditegakkan AssetCategoryService. Kode tidak bisa diubah. */
class AssetCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return [
            'kode' => $create ? ['required', 'string', 'max:30'] : ['prohibited'],
            'nama' => ['required', 'string', 'max:150'],
            'akun_aset_id' => ['required', 'integer'],
            'akun_akumulasi_id' => ['required', 'integer'],
            'akun_beban_id' => ['required', 'integer'],
            'umur_default_bulan' => ['nullable', 'integer', 'between:1,600'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['akun_aset_id' => 'akun aset', 'akun_akumulasi_id' => 'akun akumulasi penyusutan', 'akun_beban_id' => 'akun beban penyusutan', 'umur_default_bulan' => 'umur default'];
    }
}
