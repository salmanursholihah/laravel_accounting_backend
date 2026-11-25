<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Syarat pembayaran. Bentuk JSON identik dengan present() lama; dipakai lewat ->resolve() agar tanpa pembungkus 'data' otomatis. */
class PaymentTermResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'nama' => $this->nama, 'jumlah_hari' => $this->jumlah_hari,
            'diskon_persen' => (string) $this->diskon_persen, 'diskon_hari' => $this->diskon_hari, 'is_aktif' => $this->is_aktif,
        ];
    }
}