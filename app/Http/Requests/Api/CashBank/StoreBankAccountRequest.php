<?php

namespace App\Http\Requests\Api\CashBank;

use Illuminate\Foundation\Http\FormRequest;

/** Store BankAccount (aturan dari BankAccountController::store). */
class StoreBankAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'account_id' => ['required_without:akun_baru', 'nullable', 'integer'],
            'akun_baru' => ['required_without:account_id', 'nullable', 'array'],
            'akun_baru.kode' => ['required_with:akun_baru', 'string', 'max:20'],
            'akun_baru.nama' => ['required_with:akun_baru', 'string', 'max:190'],
            'akun_baru.parent_id' => ['nullable', 'integer'],
            'nama_bank' => ['nullable', 'string', 'max:100'],
            'no_rekening' => ['nullable', 'string', 'max:50'],
            'atas_nama' => ['nullable', 'string', 'max:150'],
            'is_kas' => ['sometimes', 'boolean'],
        ];
    }
}
