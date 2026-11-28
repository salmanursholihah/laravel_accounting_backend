<?php

namespace App\Http\Requests\Web\Hr;

use App\Services\Hr\Contacts\ContactService;
use Illuminate\Foundation\Http\FormRequest;

/** Simpan Kontak dari formulir Web. Aturan dasar dari ContactService::rules(); kode dan nama wajib di formulir. */
class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_merge(app(ContactService::class)->rules(), [
            'kode' => ['required', 'string', 'max:30'],
            'nama' => ['required', 'string', 'max:150'],
        ]);
    }
}
