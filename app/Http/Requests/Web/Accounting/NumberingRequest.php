<?php

namespace App\Http\Requests\Web\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/** Ubah penomoran dokumen dari formulir Web. Aturan sama dengan API (NumberingController::update); formatError dicek di controller. */
class NumberingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'prefix' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-_.]+$/'],
            'format' => ['required', 'string', 'max:100'],
            'reset' => ['required', 'in:none,yearly,monthly'],
        ];
    }
}
