<?php

namespace App\Http\Requests\Api\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** BalanceSheet FinancialReport (aturan dari FinancialReportController::balanceSheet). */
class BalanceSheetFinancialReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'period_id' => ['required', 'integer'],
            'mode' => ['sometimes', 'in:ringkas,rinci'],
            'bandingkan' => ['sometimes', 'in:sebelumnya,tahun_lalu'],
        ];
    }
}
