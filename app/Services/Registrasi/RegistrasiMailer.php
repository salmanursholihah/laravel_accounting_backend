<?php

namespace App\Services\Registrasi;

use App\Jobs\Registrasi\SendRegistrasiMail;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Pintu tunggal pengiriman email registrasi. Dikirim lewat antrean setelah transaksi DB selesai. */
class RegistrasiMailer
{
    public function kirim(string $templat, string $email, array $vars, string $footer = 'Email ini dikirim otomatis oleh sistem.'): void
    {
        try {
            SendRegistrasiMail::dispatch($templat, $email, $vars, $footer)->afterCommit();
        } catch (Throwable $e) {
            // Antrean tidak tersedia tidak boleh menggagalkan pendaftaran/persetujuan.
            Log::warning('Antre email registrasi gagal: ' . $e::class);
        }
    }
}
