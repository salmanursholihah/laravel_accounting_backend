<?php

namespace App\Http\Requests\Api\CashBank;

use Illuminate\Foundation\Http\FormRequest;

/** Suggestions BankReconciliation (aturan dari BankReconciliationController::suggestions). */
class SuggestionsBankReconciliationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'toleransi_hari' => ['sometimes', 'integer', 'between:0,30'],
        ];
    }
}
