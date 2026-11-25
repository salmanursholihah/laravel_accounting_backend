<?php

namespace App\Http\Requests\Api\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** Close PeriodClose (aturan dari PeriodCloseController::close). */
class ClosePeriodCloseRequest extends FormRequest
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
