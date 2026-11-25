<?php

namespace App\Http\Requests\Api\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** GeneralLedger FinancialReport (aturan dari FinancialReportController::generalLedger). */
class GeneralLedgerFinancialReportRequest extends FormRequest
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
            'cursor' => ['sometimes', 'string', 'max:20'],
            'limit' => ['sometimes', 'integer', 'between:1,200'],
            'termasuk_penutup' => ['sometimes', 'boolean'],
        ];
    }
}
