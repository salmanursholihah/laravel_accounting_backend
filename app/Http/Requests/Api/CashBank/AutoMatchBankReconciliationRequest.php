<?php

namespace App\Http\Requests\Api\CashBank;

use Illuminate\Foundation\Http\FormRequest;

/** AutoMatch BankReconciliation (aturan dari BankReconciliationController::autoMatch). */
class AutoMatchBankReconciliationRequest extends FormRequest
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
