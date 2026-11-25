<?php

namespace App\Http\Requests\Api\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

/** Index PurchaseInvoice (aturan dari PurchaseInvoiceController::index). */
class IndexPurchaseInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'in:draft,pending_approval,posted,void'],
            'status_pembayaran' => ['sometimes', 'in:belum,sebagian,lunas'],
            'contact_id' => ['sometimes', 'integer'],
            'dari' => ['sometimes', 'date'],
            'sampai' => ['sometimes', 'date', 'after_or_equal:dari'],
            'q' => ['sometimes', 'string', 'max:50'],
            'no_faktur_pemasok' => ['sometimes', 'string', 'max:80'],
            'before_id' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
