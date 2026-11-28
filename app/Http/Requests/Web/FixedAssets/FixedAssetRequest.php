<?php

namespace App\Http\Requests\Web\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Simpan Aset Tetap dari formulir Web. Saat Ubah, kode tidak bisa diganti dan isian keuangan boleh tidak dikirim
 * (formulir mematikannya bila aset sudah punya jadwal penyusutan). Aturan bisnis ada di FixedAssetService.
 */
class FixedAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');
        $wajib = $create ? 'required' : 'sometimes';

        return [
            'kode' => $create ? ['required', 'string', 'max:30'] : ['prohibited'],
            'nama' => ['required', 'string', 'max:150'],
            'category_id' => [$wajib, 'integer'],
            'tanggal_perolehan' => [$wajib, 'date'],
            'harga_perolehan' => [$wajib, 'numeric', 'min:0'],
            'nilai_residu' => ['nullable', 'numeric', 'min:0'],
            'umur_bulan' => ['nullable', 'integer', 'between:1,600'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return ['category_id' => 'kategori', 'tanggal_perolehan' => 'tanggal perolehan', 'harga_perolehan' => 'harga perolehan', 'nilai_residu' => 'nilai residu', 'umur_bulan' => 'umur manfaat'];
    }
}
