<?php

namespace App\Http\Requests\Api\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** TrialBalance LedgerReport (aturan dari LedgerReportController::trialBalance). */
class TrialBalanceLedgerReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'period_id' => ['required', 'integer'],
            'termasuk_penutup' => ['sometimes', 'boolean'],
        ];
    }
}
