<?php

namespace App\Http\Requests\Api\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

/** Filter riwayat pindah aset. */
class IndexAssetTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'asset_id' => ['sometimes', 'integer'],
            'before_id' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}