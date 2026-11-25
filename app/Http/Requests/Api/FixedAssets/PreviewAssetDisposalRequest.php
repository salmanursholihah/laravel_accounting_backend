<?php

namespace App\Http\Requests\Api\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

/** Preview AssetDisposal (aturan dari AssetDisposalController::preview). */
class PreviewAssetDisposalRequest extends FormRequest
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
            'nilai_pelepasan' => ['sometimes', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'akun_penerimaan_id' => ['nullable', 'integer'],
        ];
    }
}
