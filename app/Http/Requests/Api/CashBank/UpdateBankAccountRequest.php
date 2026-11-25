<?php

namespace App\Http\Requests\Api\CashBank;

use Illuminate\Foundation\Http\FormRequest;

/** Update BankAccount (aturan dari BankAccountController::update). */
class UpdateBankAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama_bank' => ['nullable', 'string', 'max:100'],
            'no_rekening' => ['nullable', 'string', 'max:50'],
            'atas_nama' => ['nullable', 'string', 'max:150'],
            'is_kas' => ['sometimes', 'boolean'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }
}
