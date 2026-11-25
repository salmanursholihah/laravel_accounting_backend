<?php

namespace App\Http\Requests\Api\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

/** Update AssetCategory (aturan dari AssetCategoryController::update). */
class UpdateAssetCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['sometimes', 'string', 'max:150'],
            'is_aktif' => ['sometimes', 'boolean'],
            'akun_aset_id' => ['sometimes', 'integer'],
            'akun_akumulasi_id' => ['sometimes', 'integer'],
            'akun_beban_id' => ['sometimes', 'integer'],
            'umur_default_bulan' => ['sometimes', 'nullable', 'integer', 'between:1,600'],
        ];
    }
}
