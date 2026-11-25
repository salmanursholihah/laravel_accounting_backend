<?php

namespace App\Http\Requests\Api\Sales;

use Illuminate\Foundation\Http\FormRequest;

/** OpenInvoices SalesReceipt (aturan dari SalesReceiptController::openInvoices). */
class OpenInvoicesSalesReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'contact_id' => ['required', 'integer'],
            'nominal' => ['sometimes', 'regex:/^\d+(\.\d{1,4})?$/'],
            'tanggal' => ['sometimes', 'date'],
        ];
    }
}
