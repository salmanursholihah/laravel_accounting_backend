<?php

namespace App\Http\Requests\Web\Hr;

use App\Services\Hr\Employees\EmployeeService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Simpan Karyawan dari formulir Web. Komponen gaji tetap dikirim sebagai komponen[id_komponen] = nominal
 * (kosong atau 0 = tidak dipakai) lalu diubah ke daftar components yang dipahami EmployeeService.
 * Tambah: pilih kontak yang ada (contact_id) ATAU isi kode dan nama untuk kontak baru.
 */
class EmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $components = collect((array) $this->input('komponen', []))
            ->filter(fn ($n) => is_scalar($n) && is_numeric($n) && (float) $n > 0)
            ->map(fn ($n, $id) => ['component_id' => (int) $id, 'nominal' => (string) $n])
            ->values()->all();

        $this->merge([
            'components' => $components,
            'gaji_pokok' => $this->filled('gaji_pokok') ? $this->input('gaji_pokok') : '0',
            'status' => $this->filled('status') ? $this->input('status') : 'aktif',
        ]);
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return array_merge(app(EmployeeService::class)->rules(), [
            'contact_id' => $create ? ['nullable', 'integer'] : ['prohibited'],
            'kode' => $create ? ['nullable', 'required_without:contact_id', 'string', 'max:30'] : ['required', 'string', 'max:30'],
            'nama' => $create ? ['nullable', 'required_without:contact_id', 'string', 'max:150'] : ['required', 'string', 'max:150'],
        ]);
    }

    public function attributes(): array
    {
        return ['contact_id' => 'kontak', 'gaji_pokok' => 'gaji pokok', 'tanggal_masuk' => 'tanggal masuk', 'components.*.nominal' => 'nominal komponen'];
    }
}
