<?php

namespace App\Services\Platform\Backup;

/** Kontrak driver backup. Implementasi sungguhan (mis. pembungkus XtraBackup) didaftarkan di config/platform_ops.php. */
interface BackupDriver
{
    public function name(): string;

    /** @return array{ukuran_bytes:int, lokasi_label:string, checksum:string} melempar Throwable bila gagal */
    public function run(string $jenis): array;

    /** Uji restore ke lingkungan terpisah (BUKAN ke produksi). @return array{ok:bool, pesan:string} */
    public function restoreTest(string $lokasiLabel, string $checksum): array;
}
