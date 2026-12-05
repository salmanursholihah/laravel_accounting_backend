<?php

namespace App\Services\Platform\Backup;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * SA-9: uji restore SUNGGUHAN. Dump diimpor ke database sementara bernama platform_rt_<12 hex>, diverifikasi, lalu SELALU dihapus lagi.
 * Tidak pernah menyentuh database produksi: nama database dibuat sendiri dan dicocokkan pola ketat sebelum CREATE/DROP.
 * Disarankan memakai user MySQL khusus (PLATFORM_RESTORE_DB_*) yang hanya punya hak pada `platform_rt\_%`.
 * Kata sandi lewat environment proses (MYSQL_PWD). Pesan galat hanya memuat kode galat MySQL dan nomor baris, tanpa isi data tenant.
 */
class RestoreVerifier
{
    private const DB_NAME = '/^platform_rt_[a-f0-9]{12}$/';

    public function enabled(): bool
    {
        return (bool) config('platform_ops.restore_test.real');
    }

    /** @return array{ok:bool, pesan:string} */
    public function verify(string $gzPath): array
    {
        $t0 = microtime(true);
        $tmp = 'platform_rt_' . bin2hex(random_bytes(6));
        if (! preg_match(self::DB_NAME, $tmp) || $tmp === (string) config('database.connections.' . config('database.default') . '.database')) {
            return ['ok' => false, 'pesan' => 'Nama database sementara tidak valid.'];
        }
        $created = false;
        $result = ['ok' => false, 'pesan' => 'Uji restore tidak selesai.'];

        try {
            $c = $this->runMysql(['-e', "CREATE DATABASE `$tmp` CHARACTER SET utf8mb4"]);
            if ($c['code'] !== 0) {
                return ['ok' => false, 'pesan' => 'Database sementara tidak bisa dibuat. ' . $this->errCode($c['err']) . ' Periksa hak CREATE pada platform_rt_% dan PLATFORM_MYSQL_PATH.'];
            }
            $created = true;

            $stats = ['tables' => 0];
            $imp = $this->runMysql([$tmp], $this->stream($gzPath, $stats), (float) config('platform_ops.restore_test.timeout', 3600));
            if ($imp['code'] !== 0) {
                $result = ['ok' => false, 'pesan' => 'Impor dump gagal. ' . $this->errCode($imp['err'])];
            } else {
                $n = $this->scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$tmp' AND table_type = 'BASE TABLE'");
                if ($n === null || $stats['tables'] === 0 || $n !== $stats['tables']) {
                    $result = ['ok' => false, 'pesan' => "Jumlah tabel tidak cocok: dump memuat {$stats['tables']}, hasil restore " . ($n ?? '?') . '.'];
                } else {
                    $mig = $this->scalar("SELECT COUNT(*) FROM `$tmp`.`migrations`");
                    if ($mig !== null && $mig === 0) {
                        $result = ['ok' => false, 'pesan' => 'Tabel migrations kosong setelah restore: data tidak ikut terpulihkan.'];
                    } else {
                        $result = ['ok' => true, 'pesan' => "Restore sungguhan lolos: $n tabel dipulihkan ke database sementara" . ($mig !== null ? ", $mig baris di migrations" : '') . ' (lalu dihapus), ' . round(microtime(true) - $t0) . ' detik.'];
                    }
                }
            }
        } catch (Throwable $e) {
            $result = ['ok' => false, 'pesan' => 'Uji restore terhenti: ' . $e::class];
        } finally {
            if ($created) {
                $d = $this->runMysql(['-e', "DROP DATABASE IF EXISTS `$tmp`"]);
                if ($d['code'] !== 0) {
                    $result['pesan'] .= " PERINGATAN: database sementara $tmp gagal dihapus, hapus manual.";
                }
            }
        }

        return $result;
    }

    /** Baca dump gzip baris demi baris; buang DEFINER dan perintah GTID/binlog yang butuh hak super, hitung CREATE TABLE. */
    private function stream(string $path, array &$stats): \Generator
    {
        $h = gzopen($path, 'rb');
        if (! $h) {
            return;
        }
        try {
            while (($line = gzgets($h)) !== false) {
                if (str_starts_with($line, 'CREATE TABLE ')) {
                    $stats['tables']++;
                }
                if (str_starts_with($line, 'SET @@GLOBAL.GTID_PURGED') || str_starts_with($line, 'SET @@SESSION.SQL_LOG_BIN')) {
                    continue;
                }
                if (str_contains($line, 'DEFINER=')) {
                    $line = preg_replace('/\s*DEFINER\s*=\s*`[^`]*`@`[^`]*`/', '', $line) ?? $line;
                }
                yield $line;
            }
        } finally {
            gzclose($h);
        }
    }

    private function scalar(string $sql): ?int
    {
        $r = $this->runMysql(['-N', '-B', '-e', $sql]);

        return $r['code'] === 0 && is_numeric(trim($r['out'])) ? (int) trim($r['out']) : null;
    }

    /** Hanya kode galat MySQL dan nomor baris; isi pesan bisa memuat nilai data. */
    private function errCode(string $err): string
    {
        if (preg_match('/ERROR (\d+) \((\w+)\)/', $err, $m)) {
            return "ERROR {$m[1]} ({$m[2]})" . (preg_match('/at line (\d+)/', $err, $l) ? " pada baris {$l[1]}" : '') . '.';
        }

        return 'Klien mysql tidak bisa dijalankan atau tidak memberi kode galat.';
    }

    /**
     * Menjalankan klien mysql. Dipisah supaya bisa diganti di tes.
     *
     * @return array{code:int, out:string, err:string}
     */
    protected function runMysql(array $extra, ?iterable $input = null, float $timeout = 120): array
    {
        $cfg = (array) config('platform_ops.restore_test');
        $main = (array) config('database.connections.' . config('database.default'));
        $cmd = array_merge([(string) ($cfg['mysql_path'] ?? 'mysql'), '--host=' . ($cfg['host'] ?: $main['host']), '--port=' . ($cfg['port'] ?: $main['port']),
            '--user=' . ($cfg['username'] ?: $main['username']), '--default-character-set=utf8mb4'], $extra);
        $pwd = $cfg['username'] ? (string) ($cfg['password'] ?? '') : (string) ($main['password'] ?? '');
        $p = new Process($cmd, null, ['MYSQL_PWD' => $pwd], null, $timeout);
        if ($input !== null) {
            $p->setInput($input);
        }
        try {
            $p->run();
        } catch (Throwable $e) {
            return ['code' => 127, 'out' => '', 'err' => ''];
        }

        return ['code' => (int) $p->getExitCode(), 'out' => $p->getOutput(), 'err' => $p->getErrorOutput()];
    }
}
