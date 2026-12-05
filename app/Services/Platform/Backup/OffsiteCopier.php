<?php

namespace App\Services\Platform\Backup;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * SA-9: menyalin berkas backup lokal (dump-*.sql.gz) ke disk di luar server (S3 / Wasabi / R2 / MinIO / SFTP lewat config/filesystems.php).
 * - Checksum berkas lokal diperiksa dulu; berkas yang sudah rusak tidak dikirim.
 * - Setelah unggah, keberadaan dan ukuran di tujuan diverifikasi; berkas pendamping .sha256 ikut dikirim.
 * - Kegagalan salinan TIDAK membuat backup lokal berstatus gagal; hasilnya dicatat di kolom salinan_* pada riwayat.
 * - Retensi di tujuan hanya menyentuh berkas bernama dump-YYYYMMDD-HHMMSS-xxxxxx.sql.gz (dan .sha256-nya) di dalam prefix.
 * - Pesan galat disamarkan dari kunci/rahasia disk dan dipotong; tidak ada jejak tumpukan.
 */
class OffsiteCopier
{
    private const NAME = '/^dump-\d{8}-\d{6}-[a-f0-9]{6}\.sql\.gz$/';

    public function enabled(): bool
    {
        return $this->diskName() !== '';
    }

    public function diskName(): string
    {
        return trim((string) config('platform_ops.offsite.disk'));
    }

    /** Baris backup yang layak disalin (sukses, full, ditulis driver mysqldump). */
    public function eligible(?object $run): bool
    {
        return $run && $run->status === 'sukses' && $run->jenis === 'full' && $run->driver === 'mysqldump';
    }

    /** Tidak pernah melempar galat: hasil dicatat di baris backup. */
    public function copy(int $runId): void
    {
        if (! $this->enabled()) {
            return;
        }
        $run = DB::table('platform_backup_runs')->where('id', $runId)->first();
        if (! $this->eligible($run)) {
            return;
        }
        $disk = $this->diskName();
        $this->mark($runId, ['salinan_status' => 'berjalan', 'salinan_disk' => $disk, 'salinan_pesan' => null]);

        try {
            $local = rtrim((string) config('platform_ops.backup_dir', storage_path('app/backups/platform')), '/\\') . '/' . basename((string) $run->lokasi_label);
            if (! is_file($local)) {
                throw new RuntimeException('Berkas backup lokal tidak ditemukan (mungkin sudah dirotasi).');
            }
            if (! hash_equals((string) $run->checksum, (string) hash_file('sha256', $local))) {
                throw new RuntimeException('Checksum berkas lokal tidak cocok dengan catatan; tidak dikirim.');
            }
            $fs = $this->disk();
            $prefix = trim((string) config('platform_ops.offsite.prefix', 'platform-backups'), '/');
            $remote = ($prefix !== '' ? $prefix . '/' : '') . basename($local);

            $h = fopen($local, 'rb');
            if (! $h) {
                throw new RuntimeException('Berkas backup lokal tidak bisa dibuka.');
            }
            try {
                $ok = $fs->writeStream($remote, $h);
            } finally {
                if (is_resource($h)) {
                    fclose($h);
                }
            }
            if ($ok === false) {
                throw new RuntimeException('Unggah ke disk tujuan ditolak.');
            }
            if (! $fs->exists($remote) || (int) $fs->size($remote) !== (int) filesize($local)) {
                throw new RuntimeException('Verifikasi gagal: berkas di tujuan tidak ada atau ukurannya berbeda.');
            }
            $fs->put($remote . '.sha256', $run->checksum . '  ' . basename($local) . "\n");

            $this->mark($runId, ['salinan_status' => 'sukses', 'salinan_disk' => $disk, 'salinan_label' => mb_substr($disk . ':' . $remote, 0, 190), 'salinan_pesan' => null, 'salinan_pada' => now()]);
            $this->prune($fs, $prefix);
        } catch (Throwable $e) {
            $this->mark($runId, ['salinan_status' => 'gagal', 'salinan_pesan' => $this->scrub($e), 'salinan_pada' => now()]);
        }
    }

    /** Disk tujuan. Dipisah supaya bisa diganti di tes. */
    protected function disk(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    /** Simpan $keep berkas terbaru di tujuan; yang lebih lama (dan .sha256-nya) dihapus. Galat di sini tidak menggagalkan salinan. */
    private function prune(Filesystem $fs, string $prefix): void
    {
        try {
            $names = [];
            foreach ($fs->files($prefix) as $f) {
                if (preg_match(self::NAME, basename($f))) {
                    $names[] = basename($f);
                }
            }
            rsort($names);
            foreach (array_slice($names, max(1, (int) config('platform_ops.offsite.keep', 30))) as $n) {
                $p = ($prefix !== '' ? $prefix . '/' : '') . $n;
                $fs->delete($p);
                $fs->delete($p . '.sha256');
            }
        } catch (Throwable $ignored) {
            // retensi gagal: berkas lama menumpuk sampai percobaan berikutnya; salinan baru tetap sah
        }
    }

    private function mark(int $id, array $v): void
    {
        DB::table('platform_backup_runs')->where('id', $id)->update($v);
    }

    private function scrub(Throwable $e): string
    {
        $msg = $e::class . ': ' . $e->getMessage();
        $disk = 'filesystems.disks.' . $this->diskName() . '.';
        foreach (['key', 'secret', 'password', 'passphrase', 'privateKey'] as $k) {
            $v = config($disk . $k);
            if (is_string($v) && strlen($v) >= 4) {
                $msg = str_replace($v, '***', $msg);
            }
        }

        return mb_substr($msg, 0, 300);
    }
}
