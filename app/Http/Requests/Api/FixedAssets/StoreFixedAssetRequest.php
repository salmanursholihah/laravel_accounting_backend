<?php

namespace App\Http\Requests\Api\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

/** Store FixedAsset (aturan dari FixedAssetController::store). */
class StoreFixedAssetRequest extends FormRequest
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
            'category_id' => ['required', 'integer'],
            'tanggal_perolehan' => ['required', 'date'],
            'harga_perolehan' => ['required'],
            'nilai_residu' => ['sometimes'],
            'umur_bulan' => ['sometimes', 'integer', 'between:1,600'],
            'keterangan' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
