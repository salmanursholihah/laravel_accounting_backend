<?php

namespace App\Http\Requests\Api\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** AccountHistory LedgerReport (aturan dari LedgerReportController::accountHistory). */
class AccountHistoryLedgerReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'account_id' => ['required', 'integer'],
            'dari' => ['required', 'date'],
            'sampai' => ['required', 'date', 'after_or_equal:dari'],
            'cursor' => ['sometimes', 'string', 'max:40'],
            'limit' => ['sometimes', 'integer', 'between:1,500'],
            'termasuk_penutup' => ['sometimes', 'boolean'],
        ];
    }
}
