<?php

namespace App\Http\Requests\Api\Sales;

use Illuminate\Foundation\Http\FormRequest;

/** Index SalesReceipt (aturan dari SalesReceiptController::index). */
class IndexSalesReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'in:draft,pending_approval,posted,void'],
            'contact_id' => ['sometimes', 'integer'],
            'dari' => ['sometimes', 'date'],
            'sampai' => ['sometimes', 'date', 'after_or_equal:dari'],
            'q' => ['sometimes', 'string', 'max:50'],
            'before_id' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
