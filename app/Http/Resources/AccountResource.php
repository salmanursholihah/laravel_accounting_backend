<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Akun perkiraan. Bentuk JSON identik dengan present() lama; dipakai lewat ->resolve() agar tanpa pembungkus 'data' otomatis. */
class AccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'kode' => $this->kode, 'nama' => $this->nama, 'tipe' => $this->tipe, 'sub_tipe' => $this->sub_tipe,
            'parent_id' => $this->parent_id, 'saldo_normal' => $this->saldo_normal,
            'is_header' => $this->is_header, 'is_aktif' => $this->is_aktif,
        ];
    }
}