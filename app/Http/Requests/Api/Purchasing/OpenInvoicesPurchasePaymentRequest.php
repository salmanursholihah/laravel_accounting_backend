<?php

namespace App\Http\Requests\Api\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

/** OpenInvoices PurchasePayment (aturan dari PurchasePaymentController::openInvoices). */
class OpenInvoicesPurchasePaymentRequest extends FormRequest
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
