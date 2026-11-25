<?php

namespace App\Http\Requests\Api\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** IncomeStatement FinancialReport (aturan dari FinancialReportController::incomeStatement). */
class IncomeStatementFinancialReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'dari_period_id' => ['required', 'integer'],
            'sampai_period_id' => ['sometimes', 'integer'],
            'mode' => ['sometimes', 'in:ringkas,rinci'],
            'bandingkan' => ['sometimes', 'in:sebelumnya,tahun_lalu'],
        ];
    }
}
