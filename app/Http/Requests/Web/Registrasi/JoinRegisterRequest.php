<?php

namespace App\Http\Requests\Web\Registrasi;

use App\Services\Registrasi\RegistrasiService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Jalur B: daftar mandiri karyawan dengan kode perusahaan. Role HANYA dari whitelist server (Rule::in). */
class JoinRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
            'kode_perusahaan' => RegistrasiService::normalisasiKode($this->input('kode_perusahaan')),
        ]);
    }

    public function rules(): array
    {
        $roles = array_keys(app(RegistrasiService::class)->roleMandiriOptions());

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190'], // sengaja TANPA unique: tidak membocorkan keberadaan akun
            'password' => ['required', 'string', 'max:200', 'confirmed', Password::min(8)->letters()->numbers()],
            'kode_perusahaan' => ['required', 'string', 'min:6', 'max:12'],
            'role_id' => ['required', 'integer', Rule::in($roles)],
            'setuju' => ['accepted'],
            'website' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'kode_perusahaan.required' => 'Kode perusahaan wajib diisi.',
            'kode_perusahaan.min' => RegistrasiService::PESAN_KODE_GENERIK,
            'kode_perusahaan.max' => RegistrasiService::PESAN_KODE_GENERIK,
            'role_id.required' => 'Pilih role.',
            'role_id.in' => 'Role tidak tersedia untuk pendaftaran mandiri.',
            'setuju.accepted' => 'Anda perlu menyetujui syarat penggunaan.',
            'website.prohibited' => 'Pendaftaran ditolak.',
        ];
    }
}
