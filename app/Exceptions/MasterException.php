<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;

/** Pelanggaran aturan master sederhana (Pengiriman, FOB, Kategori Pelanggan/Penjualan/Pemasok). */
class MasterException extends DomainException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => 'master_rule'], 422);
    }
}
