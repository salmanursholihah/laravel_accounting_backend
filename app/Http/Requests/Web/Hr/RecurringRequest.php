<?php

namespace App\Http\Requests\Web\Hr;

use App\Services\Hr\Recurring\RecurringService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Simpan Transaksi Berulang dari formulir Web. Isi dokumen diketik sebagai JSON (kolom template_text) dan diubah menjadi
 * larik 'template' yang sama dengan isian API; komponen baris dinamis menyusul. Aturan dasar dari RecurringService::rules().
 */
class RecurringRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $dec = json_decode((string) $this->input('template_text'), true);
        $this->merge([
            'template' => is_array($dec) && $dec !== [] ? $dec : null,
            'interval' => $this->filled('interval') ? $this->input('interval') : 1,
        ]);
    }

    public function rules(): array
    {
        return array_merge(app(RecurringService::class)->rules(), [
            'nama' => ['required', 'string', 'max:120'],
            'doc_type' => ['required', 'in:' . implode(',', array_keys(RecurringService::TYPES))],
            'template' => ['required', 'array'],
            'frekuensi' => ['required', 'in:harian,mingguan,bulanan,tahunan'],
            'interval' => ['required', 'integer', 'between:1,365'],
            'mulai' => ['required', 'date'],
            'selesai' => ['nullable', 'date', 'after_or_equal:mulai'],
            'status' => ['sometimes', 'in:aktif,jeda'],
        ]);
    }

    public function messages(): array
    {
        return ['template.required' => 'Isi template harus berupa JSON objek yang valid dan tidak kosong.', 'template.array' => 'Isi template harus berupa JSON objek yang valid.'];
    }

    public function attributes(): array
    {
        return ['doc_type' => 'jenis dokumen', 'frekuensi' => 'frekuensi', 'mulai' => 'tanggal mulai', 'selesai' => 'tanggal selesai'];
    }
}
