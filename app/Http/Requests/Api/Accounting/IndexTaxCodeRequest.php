<?php

namespace App\Http\Requests\Api\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** Index TaxCode (aturan dari TaxCodeController::index). */
class IndexTaxCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['sometimes', 'date'],
            'jenis' => ['sometimes', 'in:ppn,ppnbm,pph'],
        ];
    }
}
