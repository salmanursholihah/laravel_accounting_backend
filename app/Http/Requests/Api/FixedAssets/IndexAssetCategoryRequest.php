<?php

namespace App\Http\Requests\Api\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

/** Index AssetCategory (aturan dari AssetCategoryController::index). */
class IndexAssetCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }
}
