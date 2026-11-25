<?php

namespace App\Http\Requests\Api\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

/** Ubah lokasi aset. */
class UpdateAssetLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kode' => ['sometimes', 'string', 'max:30'],
            'nama' => ['sometimes', 'string', 'max:150'],
            'parent_id' => ['sometimes', 'nullable', 'integer'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }
}