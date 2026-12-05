<?php

namespace App\Services\Platform\Backup;

use DomainException;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Backup sungguhan: mysqldump (--single-transaction, tanpa mengunci tabel) dikompres gzip ke storage/app/backups/platform.
 * Kata sandi database diteruskan lewat environment proses (MYSQL_PWD), tidak pernah lewat argumen perintah atau log.
 * Berkas TIDAK dapat diunduh dari web: isinya seluruh data tenant, dan aturan platform melarang Super Admin membuka data keuangan.
 * Operator server mengambilnya langsung. Uji restore memeriksa checksum, keterbacaan gzip, dan penanda dump lengkap.
 */
class MysqldumpBackupDriver implements BackupDriver
{
    public function name(): string
    {
        return 'mysqldump';
    }

    public function run(string $jenis): array
    {
        if ($jenis !== 'full') {
            throw new DomainException('Driver mysqldump hanya mendukung backup full. Binlog dijalankan di luar aplikasi.');
        }
        $dir = $this->dir();
        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new RuntimeException('Folder backup tidak bisa dibuat.');
        }
        $base = 'dump-' . now()->format('Ymd-His') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
        $sql = "$dir/$base.sql";
        $gz = "$sql.gz";

        try {
            $this->dump($sql);
            $this->compress($sql, $gz);
        } catch (\Throwable $e) {
            @unlink($gz);
            throw $e;
        } finally {
            @unlink($sql);
        }
        $this->prune($dir, (int) config('platform_ops.backup_keep', 14));

        return ['ukuran_bytes' => (int) filesize($gz), 'lokasi_label' => 'storage/app/backups/platform/' . basename($gz), 'checksum' => hash_file('sha256', $gz)];
    }

    public function restoreTest(string $lokasiLabel, string $checksum): array
    {
        $path = $this->dir() . '/' . basename($lokasiLabel);
        if (! is_file($path)) {
            return ['ok' => false, 'pesan' => 'Berkas backup tidak ditemukan di server (mungkin sudah dirotasi).'];
        }
        if (! hash_equals($checksum, hash_file('sha256', $path))) {
            return ['ok' => false, 'pesan' => 'Checksum tidak cocok: berkas berubah atau rusak.'];
        }
        $h = @gzopen($path, 'rb');
        if (! $h) {
            return ['ok' => false, 'pesan' => 'Berkas gzip tidak bisa dibuka.'];
        }
        $tables = 0;
        $tail = [];
        while (($line = gzgets($h)) !== false) {
            if (str_starts_with($line, 'CREATE TABLE')) {
                $tables++;
            }
            $tail[] = $line;
            if (count($tail) > 5) {
                array_shift($tail);
            }
        }
        gzclose($h);
        if ($tables === 0) {
            return ['ok' => false, 'pesan' => 'Tidak ada definisi tabel di dalam dump.'];
        }
        if (! str_contains(implode('', $tail), '-- Dump completed')) {
            return ['ok' => false, 'pesan' => 'Dump terpotong (penanda selesai tidak ada).'];
        }

        return ['ok' => true, 'pesan' => "Uji lolos: checksum cocok, gzip terbaca, $tables tabel, dump lengkap. (Restore ke database sementara tetap perlu dicoba berkala oleh operator.)"];
    }

    protected function dir(): string
    {
        return (string) config('platform_ops.backup_dir', storage_path('app/backups/platform'));
    }

    /** Menjalankan mysqldump ke $file. Dipisah supaya bisa diganti di tes. */
    protected function dump(string $file): void
    {
        $c = config('database.connections.' . config('database.default'));
        $cmd = [(string) config('platform_ops.mysqldump_path', 'mysqldump'), '--single-transaction', '--quick', '--routines', '--triggers', '--events', '--no-tablespaces',
            '--default-character-set=utf8mb4', '--host=' . $c['host'], '--port=' . $c['port'], '--user=' . $c['username'], '--result-file=' . $file, (string) $c['database']];
        if (! empty($c['unix_socket'])) {
            $cmd[] = '--socket=' . $c['unix_socket'];
        }
        $p = new Process($cmd, null, ['MYSQL_PWD' => (string) ($c['password'] ?? '')], null, (float) config('platform_ops.backup_timeout', 3600));
        try {
            $p->run();
        } catch (\Throwable $e) {
            throw new RuntimeException('mysqldump tidak bisa dijalankan. Periksa PLATFORM_MYSQLDUMP_PATH.');
        }
        if (! $p->isSuccessful()) {
            throw new RuntimeException('mysqldump gagal: ' . mb_substr(trim($p->getErrorOutput()), 0, 200));
        }
    }

    private function compress(string $sql, string $gz): void
    {
        $in = @fopen($sql, 'rb');
        $out = @gzopen($gz, 'wb6');
        if (! $in || ! $out) {
            throw new RuntimeException('Kompresi backup gagal dimulai.');
        }
        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1048576));
        }
        fclose($in);
        gzclose($out);
    }

    /** Simpan $keep berkas terbaru; yang lebih lama dihapus (barisnya di riwayat tetap ada). */
    private function prune(string $dir, int $keep): void
    {
        $files = glob($dir . '/dump-*.sql.gz') ?: [];
        rsort($files);
        foreach (array_slice($files, max(1, $keep)) as $f) {
            @unlink($f);
        }
    }
}
