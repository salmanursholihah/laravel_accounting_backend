<?php

namespace App\Http\Requests\Web\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Pendaftaran mandiri: akun baru + perusahaan pertamanya (pendaftar menjadi Owner). */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
            'tanggal_mulai_pembukuan' => $this->input('tanggal_mulai_pembukuan') ?: now()->startOfYear()->toDateString(),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'max:200', 'confirmed', Password::min(8)->letters()->numbers()],
            'nama_perusahaan' => ['required', 'string', 'max:190'],
            'template' => ['required', 'in:dagang,jasa,manufaktur'],
            'is_pkp' => ['sometimes', 'boolean'],
            'tanggal_mulai_pembukuan' => ['required', 'date', 'after:2000-01-01', 'before:' . now()->addYear()->toDateString()],
            'setuju' => ['accepted'],
            'website' => ['prohibited'], // kolom jebakan untuk bot; manusia tidak melihatnya
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar. Silakan masuk atau gunakan Lupa kata sandi.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'nama_perusahaan.required' => 'Nama perusahaan wajib diisi.',
            'template.required' => 'Pilih jenis usaha.',
            'template.in' => 'Jenis usaha tidak valid.',
            'tanggal_mulai_pembukuan.required' => 'Tanggal mulai pembukuan wajib diisi.',
            'setuju.accepted' => 'Anda perlu menyetujui syarat penggunaan.',
            'website.prohibited' => 'Pendaftaran ditolak.',
        ];
    }
}
