<?php

namespace App\Http\Requests\Api\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

/** Preview AssetChange (aturan dari AssetChangeController::preview). */
class PreviewAssetChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'asset_id' => ['required', 'integer'],
            'tanggal' => ['required', 'date'],
            'tambah_harga' => ['sometimes', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'umur_baru' => ['nullable', 'integer', 'between:1,600'],
            'residu_baru' => ['nullable', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'akun_sumber_id' => ['nullable', 'integer'],
        ];
    }
}
