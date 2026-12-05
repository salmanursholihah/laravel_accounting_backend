<?php

namespace App\Exceptions;

/** Batas paket terlampaui (pengguna, perusahaan, transaksi, ukuran berkas). Turunan AccessException agar ditangani sama. */
class QuotaException extends AccessException
{
    public function __construct(string $message, public readonly string $limit = 'quota')
    {
        parent::__construct($message, 422);
    }
}
