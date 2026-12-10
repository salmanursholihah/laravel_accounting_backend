<?php

namespace App\Services\Registrasi;

use Illuminate\Support\Facades\Schema;

/**
 * Penjaga jeda deploy: antara `git pull` dan `migrate` kolom registrasi belum ada.
 * Selama itu semua cek registrasi dilewati sehingga perilaku lama tetap berjalan (tanpa galat 500).
 * Hasil di-cache per proses (aman untuk queue worker: worker di-restart saat deploy).
 */
final class RegistrasiSchema
{
    private static ?bool $siap = null;

    public static function siap(): bool
    {
        if (self::$siap === null) {
            try {
                self::$siap = Schema::hasColumn('company_users', 'persetujuan')
                    && Schema::hasColumn('companies', 'kode_pendaftaran');
            } catch (\Throwable) {
                return false; // jangan cache kegagalan koneksi
            }
        }

        return self::$siap;
    }

    /** Untuk test. */
    public static function reset(): void
    {
        self::$siap = null;
    }
}
