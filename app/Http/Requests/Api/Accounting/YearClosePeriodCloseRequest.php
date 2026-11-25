<?php

namespace App\Http\Requests\Api\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** YearClose PeriodClose (aturan dari PeriodCloseController::yearClose). */
class YearClosePeriodCloseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'konfirmasi' => ['sometimes', 'boolean'],
        ];
    }
}
