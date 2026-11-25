<?php

namespace App\Http\Requests\Api\CashBank;

use Illuminate\Foundation\Http\FormRequest;

/** Show BankHistory (aturan dari BankHistoryController::show). */
class ShowBankHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'dari' => ['required', 'date'],
            'sampai' => ['required', 'date', 'after_or_equal:dari'],
            'cursor' => ['sometimes', 'string', 'max:60'],
            'limit' => ['sometimes', 'integer', 'between:1,500'],
        ];
    }
}
