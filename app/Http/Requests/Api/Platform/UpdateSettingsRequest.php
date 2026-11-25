<?php

namespace App\Http\Requests\Api\Platform;

use Illuminate\Foundation\Http\FormRequest;

/** Update Settings (aturan dari SettingsController::update). */
class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'izinkan_stok_minus' => ['sometimes', 'boolean'],
            'metode_persediaan' => ['sometimes', 'in:average,fifo'],
            'toleransi_kirim_persen' => ['sometimes', 'numeric', 'between:0,100'],
            'aturan_awal_penyusutan' => ['sometimes', 'in:acquisition_month,next_month'],
            'tanggal_void_periode_terkunci' => ['sometimes', 'in:today,next_open_period'],
            'kebijakan_draft_akhir_bulan' => ['sometimes', 'in:warn,block'],
            'mode_pajak' => ['sometimes', 'in:pkp,non_pkp'],
        ];
    }
}
