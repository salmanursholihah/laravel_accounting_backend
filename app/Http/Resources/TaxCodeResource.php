<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Kode pajak. Bentuk JSON identik dengan present() lama; dipakai lewat ->resolve() agar tanpa pembungkus 'data' otomatis. */
class TaxCodeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'kode' => $this->kode, 'nama' => $this->nama, 'jenis' => $this->jenis,
            'tarif' => (string) $this->tarif, 'dpp_pembilang' => $this->dpp_pembilang, 'dpp_penyebut' => $this->dpp_penyebut,
            'akun_penjualan_id' => $this->akun_penjualan_id, 'akun_pembelian_id' => $this->akun_pembelian_id,
            'berlaku_dari' => $this->berlaku_dari?->toDateString(), 'berlaku_sampai' => $this->berlaku_sampai?->toDateString(),
            'is_aktif' => $this->is_aktif,
        ];
    }
}