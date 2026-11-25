<?php

namespace App\Http\Requests\Api\Sales;

use Illuminate\Foundation\Http\FormRequest;

/** SetSalesperson Commission (aturan dari CommissionController::setSalesperson). */
class SetSalespersonCommissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'salesperson_id' => ['present', 'nullable', 'integer'],
        ];
    }
}
