<?php

namespace App\Http\Requests\Api\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

/** Update FixedAsset (aturan dari FixedAssetController::update). */
class UpdateFixedAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['sometimes', 'string', 'max:150'],
            'category_id' => ['sometimes', 'integer'],
            'tanggal_perolehan' => ['sometimes', 'date'],
            'harga_perolehan' => ['sometimes'],
            'nilai_residu' => ['sometimes'],
            'umur_bulan' => ['sometimes', 'integer', 'between:1,600'],
            'keterangan' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
