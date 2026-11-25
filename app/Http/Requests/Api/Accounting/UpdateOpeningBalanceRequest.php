<?php

namespace App\Http\Requests\Api\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** Update OpeningBalance (aturan dari OpeningBalanceController::update). */
class UpdateOpeningBalanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rows' => ['present', 'array', 'max:2000'],
            'rows.*.account_id' => ['required', 'integer'],
            'rows.*.contact_id' => ['nullable', 'integer'],
            'rows.*.jumlah' => ['required', 'regex:/^-?\d+(\.\d{1,4})?$/'],
        ];
    }
}
