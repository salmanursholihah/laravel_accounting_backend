<?php

namespace App\Http\Requests\Api\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** __invoke VatReturn (aturan dari VatReturnController::__invoke). */
class VatReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'masa' => ['required', 'date_format:Y-m'],
            'rinci' => ['sometimes', 'boolean'],
        ];
    }
}
