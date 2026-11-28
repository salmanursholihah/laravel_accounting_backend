<?php

namespace App\Http\Requests\Web\Hr;

use App\Services\Hr\Payroll\SalaryComponentService;
use Illuminate\Foundation\Http\FormRequest;

/** Simpan komponen Gaji/Tunjangan dari formulir Web. Aturan dasar dari SalaryComponentService::rules(). */
class SalaryComponentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_merge(app(SalaryComponentService::class)->rules(), [
            'kode' => ['required', 'string', 'max:30'],
            'nama' => ['required', 'string', 'max:120'],
            'tipe' => ['required', 'in:' . implode(',', SalaryComponentService::TIPE)],
        ]);
    }
}
