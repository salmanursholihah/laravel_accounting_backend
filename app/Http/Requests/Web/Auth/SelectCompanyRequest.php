<?php

namespace App\Http\Requests\Web\Auth;

use Illuminate\Foundation\Http\FormRequest;

/** Pilih perusahaan aktif (public_id ULID 26 karakter), aturan sama dengan Api\Platform\SelectCompanyRequest. */
class SelectCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'company_id' => ['required', 'string', 'size:26'],
        ];
    }
}
