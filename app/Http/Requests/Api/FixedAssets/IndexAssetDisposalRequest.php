<?php

namespace App\Http\Requests\Api\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

/** Index AssetDisposal (aturan dari AssetDisposalController::index). */
class IndexAssetDisposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'in:draft,pending_approval,posted,void'],
            'asset_id' => ['sometimes', 'integer'],
            'before_id' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
