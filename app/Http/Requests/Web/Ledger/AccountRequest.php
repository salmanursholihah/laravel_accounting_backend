<?php

namespace App\Http\Requests\Web\Ledger;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Simpan Akun Perkiraan dari formulir Web. Aturan sama dengan API; aturan bisnis (induk, tipe, akun sistem) ada di AccountService. */
class AccountRequest extends FormRequest
{
    public const TIPE = [
        'asset' => 'Aset', 'liability' => 'Kewajiban', 'equity' => 'Ekuitas', 'revenue' => 'Pendapatan',
        'cogs' => 'Harga Pokok Penjualan', 'expense' => 'Beban', 'other_income' => 'Pendapatan Lain', 'other_expense' => 'Beban Lain',
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z\-.]+$/'],
            'nama' => ['required', 'string', 'max:190'],
            'tipe' => ['required', Rule::in(array_keys(self::TIPE))],
            'sub_tipe' => ['nullable', 'string', 'max:40'],
            'parent_id' => ['nullable', 'integer'],
            'is_header' => ['sometimes', 'boolean'],
            'saldo_normal' => ['nullable', 'in:debit,credit'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['kode' => 'kode akun', 'nama' => 'nama akun', 'tipe' => 'tipe', 'parent_id' => 'akun induk', 'saldo_normal' => 'saldo normal'];
    }
}
