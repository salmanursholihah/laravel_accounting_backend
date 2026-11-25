<?php

namespace App\Http\Requests\Api\CashBank;

use Illuminate\Foundation\Http\FormRequest;

/** Store BankReconciliation (aturan dari BankReconciliationController::store). */
class StoreBankReconciliationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'bank_statement_id' => ['required', 'integer'],
        ];
    }
}
