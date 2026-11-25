<?php

namespace App\Http\Requests\Api\CashBank;

use Illuminate\Foundation\Http\FormRequest;

/** Transaction BankReconciliation (aturan dari BankReconciliationController::transaction). */
class TransactionBankReconciliationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'bank_statement_line_id' => ['required', 'integer'],
            'account_id' => ['required', 'integer'],
            'memo' => ['nullable', 'string', 'max:500'],
        ];
    }
}
