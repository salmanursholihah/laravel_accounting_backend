<?php

namespace App\Http\Requests\Api\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

/** Store AssetCategory (aturan dari AssetCategoryController::store). */
class StoreAssetCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:30'],
            'nama' => ['required', 'string', 'max:150'],
            'akun_aset_id' => ['required', 'integer'],
            'akun_akumulasi_id' => ['required', 'integer'],
            'akun_beban_id' => ['required', 'integer'],
            'umur_default_bulan' => ['nullable', 'integer', 'between:1,600'],
        ];
    }
}
