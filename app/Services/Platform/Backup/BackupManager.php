<?php

namespace App\Services\Platform\Backup;

use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Mencatat setiap percobaan backup dan uji restore ke platform_backup_runs. Pesan galat disimpan terpotong, tanpa jejak tumpukan. */
class BackupManager
{
    public function driver(): BackupDriver
    {
        $name = (string) config('platform_ops.backup_driver', 'fake');
        $cls = config("platform_ops.backup_drivers.$name");
        if (! $cls) {
            throw new DomainException("Driver backup '$name' tidak terdaftar.");
        }

        return app($cls);
    }

    public function isFake(): bool
    {
        return config('platform_ops.backup_driver', 'fake') === 'fake';
    }

    public function run(string $jenis, ?int $by = null): int
    {
        if (! in_array($jenis, ['full', 'binlog'], true)) {
            throw new DomainException('Jenis backup tidak dikenal.');
        }
        $d = $this->driver();
        $id = DB::table('platform_backup_runs')->insertGetId(['jenis' => $jenis, 'driver' => $d->name(), 'status' => 'berjalan', 'dijalankan_oleh' => $by, 'mulai' => now()]);
        try {
            $r = $d->run($jenis);
            DB::table('platform_backup_runs')->where('id', $id)->update(['status' => 'sukses', 'ukuran_bytes' => $r['ukuran_bytes'], 'lokasi_label' => $r['lokasi_label'], 'checksum' => $r['checksum'], 'selesai' => now()]);
        } catch (Throwable $e) {
            DB::table('platform_backup_runs')->where('id', $id)->update(['status' => 'gagal', 'pesan' => mb_substr($e::class . ': ' . $e->getMessage(), 0, 300), 'selesai' => now()]);
        }

        return $id;
    }

    /** Backup yang dijalankan di luar aplikasi (XtraBackup, snapshot disk). Hanya label lokasi, tanpa kredensial. */
    public function recordExternal(string $jenis, int $ukuranBytes, string $label, ?string $checksum, ?int $by): int
    {
        if (! in_array($jenis, ['full', 'binlog', 'manual'], true)) {
            throw new DomainException('Jenis backup tidak dikenal.');
        }

        return DB::table('platform_backup_runs')->insertGetId(['jenis' => $jenis, 'driver' => 'manual', 'status' => 'sukses', 'ukuran_bytes' => $ukuranBytes, 'lokasi_label' => $label, 'checksum' => $checksum, 'dijalankan_oleh' => $by, 'mulai' => now(), 'selesai' => now()]);
    }

    /**
     * Uji restore. $real=false: periksa checksum, gzip, tabel, penanda dump selesai. $real=true (SA-9): impor dump ke database sementara
     * lewat RestoreVerifier (butuh PLATFORM_RESTORE_REAL=true dan klien mysql), lalu dihapus.
     */
    public function restoreTest(int $sourceId, ?int $by, bool $real = false): int
    {
        $src = $this->sourceFor($sourceId, $real);
        $id = DB::table('platform_backup_runs')->insertGetId(['jenis' => 'uji_restore', 'driver' => $src->driver, 'status' => 'berjalan', 'sumber_id' => $src->id, 'lokasi_label' => $src->lokasi_label, 'uji_tipe' => $real ? 'sungguhan' : 'berkas', 'dijalankan_oleh' => $by, 'mulai' => now()]);
        try {
            $r = $this->driver()->restoreTest((string) $src->lokasi_label, (string) $src->checksum);
            if ($real && $r['ok']) {
                $r = app(RestoreVerifier::class)->verify($this->localPath($src));
            }
            DB::table('platform_backup_runs')->where('id', $id)->update(['status' => $r['ok'] ? 'sukses' : 'gagal', 'pesan' => mb_substr($r['pesan'], 0, 300), 'selesai' => now()]);
        } catch (Throwable $e) {
            DB::table('platform_backup_runs')->where('id', $id)->update(['status' => 'gagal', 'pesan' => mb_substr($e::class, 0, 300), 'selesai' => now()]);
        }

        return $id;
    }

    /** Validasi sebelum uji restore dijadwalkan atau dijalankan. Melempar DomainException bila tidak boleh. */
    public function sourceFor(int $sourceId, bool $real = false): object
    {
        $src = DB::table('platform_backup_runs')->where('id', $sourceId)->where('status', 'sukses')->where('jenis', '<>', 'uji_restore')->first();
        if (! $src) {
            throw new DomainException('Backup sumber tidak ditemukan atau belum sukses.');
        }
        if ($src->driver === 'manual') {
            throw new DomainException('Backup eksternal diuji restore di luar aplikasi; catat hasilnya sebagai backup manual.');
        }
        if ($real) {
            if (! app(RestoreVerifier::class)->enabled()) {
                throw new DomainException('Uji restore sungguhan belum diaktifkan. Isi PLATFORM_RESTORE_REAL=true dan PLATFORM_MYSQL_PATH di .env.');
            }
            if ($src->driver !== 'mysqldump') {
                throw new DomainException('Uji restore sungguhan hanya untuk backup driver mysqldump.');
            }
            if (DB::table('platform_backup_runs')->where('jenis', 'uji_restore')->where('uji_tipe', 'sungguhan')->where('status', 'berjalan')->where('mulai', '>', now()->subHours(2))->exists()) {
                throw new DomainException('Uji restore sungguhan lain masih berjalan. Tunggu sampai selesai.');
            }
        }

        return $src;
    }

    private function localPath(object $run): string
    {
        return rtrim((string) config('platform_ops.backup_dir', storage_path('app/backups/platform')), '/\\') . '/' . basename((string) $run->lokasi_label);
    }

    /** Backup sukses terakhir (bukan uji restore). */
    public function lastSuccess(): ?object
    {
        return DB::table('platform_backup_runs')->where('status', 'sukses')->where('jenis', '<>', 'uji_restore')->orderByDesc('selesai')->first();
    }

    public function lastRestoreTest(): ?object
    {
        return DB::table('platform_backup_runs')->where('jenis', 'uji_restore')->where('status', '<>', 'berjalan')->orderByDesc('id')->first();
    }

    public function lastRealRestoreTest(): ?object
    {
        return DB::table('platform_backup_runs')->where('jenis', 'uji_restore')->where('uji_tipe', 'sungguhan')->where('status', '<>', 'berjalan')->orderByDesc('id')->first();
    }

    public function lastRealRestoreSuccess(): ?object
    {
        return DB::table('platform_backup_runs')->where('jenis', 'uji_restore')->where('uji_tipe', 'sungguhan')->where('status', 'sukses')->orderByDesc('id')->first();
    }
}
