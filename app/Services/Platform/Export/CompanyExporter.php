<?php

namespace App\Services\Platform\Export;

use App\Models\PlatformAuditLog;
use App\Models\User;
use DomainException;
use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * SA-12: ekspor SATU perusahaan menjadi berkas NDJSON+gzip di server (tanpa unduhan lewat web). Isi berkas = data keuangan tenant:
 * folder harus privat. Pemulihan hanya lewat artisan (CompanyRestorer). Baris dibaca dalam satu transaksi (snapshot konsisten).
 */
final class CompanyExporter
{
    public const FORMAT = 1;

    /** Tabel tanpa kolom company_id yang tetap milik perusahaan: nama tabel => [kolom induk, tabel induk]. */
    public const EXTRA = ['role_permissions' => ['role_id', 'roles']];

    /** Tabel append-only (trigger MySQL menolak UPDATE/DELETE): barisnya tidak bisa dihapus, jadi pemulihan memperlakukannya khusus. */
    public const APPEND_ONLY = ['audit_logs', 'journals', 'journal_lines'];

    /** Penanda nilai biner (bukan UTF-8 valid, mis. kolom ip) di dalam JSON. */
    public const BIN = '__b64';

    /** Tabel dengan company_id yang BUKAN data perusahaan. */
    private const SKIP = ['companies', 'migrations', 'sessions', 'jobs', 'failed_jobs', 'cache', 'cache_locks'];

    public function dir(): string
    {
        return rtrim((string) config('platform_ops.company_export.dir'), '/\\');
    }

    /** @return list<string> */
    public function tenantTables(): array
    {
        $rows = DB::select("SELECT DISTINCT c.TABLE_NAME AS t FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES x ON x.TABLE_SCHEMA = c.TABLE_SCHEMA AND x.TABLE_NAME = c.TABLE_NAME AND x.TABLE_TYPE = 'BASE TABLE'
            WHERE c.TABLE_SCHEMA = DATABASE() AND c.COLUMN_NAME = 'company_id' ORDER BY t");
        $t = array_values(array_filter(array_map(fn ($r) => (string) $r->t, $rows), fn ($n) => ! str_starts_with($n, 'platform_') && ! in_array($n, self::SKIP, true)));

        return array_merge($t, array_keys(array_filter(self::EXTRA, fn ($_, $n) => Schema::hasTable($n), ARRAY_FILTER_USE_BOTH)));
    }

    /** Baris milik perusahaan pada satu tabel. */
    public function scoped(string $table, int $cid): Builder
    {
        $q = DB::table($table);
        if (isset(self::EXTRA[$table])) {
            [$kolom, $induk] = self::EXTRA[$table];

            return $q->whereIn($kolom, DB::table($induk)->where('company_id', $cid)->select('id'));
        }

        return $q->where('company_id', $cid);
    }

    public function lastMigration(): string
    {
        return (string) DB::table('migrations')->orderByDesc('id')->value('migration');
    }

    /** Antrekan ekspor: validasi, catat baris, audit. Pekerjaan berat dijalankan job. */
    public function request(User $actor, int $companyId, string $reason): int
    {
        $c = DB::table('companies')->where('id', $companyId)->first(['id', 'nama']);
        if (! $c) {
            throw new DomainException('Perusahaan tidak ditemukan.');
        }

        return DB::transaction(function () use ($actor, $c, $reason) {
            $jalan = DB::table('platform_company_exports')->where('company_id', $c->id)->whereIn('status', ['mengantre', 'berjalan'])
                ->where('created_at', '>=', now()->subHours(2))->lockForUpdate()->exists();
            if ($jalan) {
                throw new DomainException('Sudah ada ekspor yang sedang berjalan untuk perusahaan ini.');
            }
            $id = (int) DB::table('platform_company_exports')->insertGetId(['company_id' => $c->id, 'status' => 'mengantre', 'dibuat_oleh' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now()]);
            PlatformAuditLog::record($actor, 'company.export', 'company', (int) $c->id, $c->nama, $reason);

            return $id;
        });
    }

    public function run(int $exportId): void
    {
        $claimed = DB::table('platform_company_exports')->where('id', $exportId)->where('status', 'mengantre')->update(['status' => 'berjalan', 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        $row = DB::table('platform_company_exports')->where('id', $exportId)->first();
        $dir = $this->dir();
        if (! is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $nama = sprintf('company-%d-%s-%s.ndjson.gz', $row->company_id, now()->format('Ymd-His'), Str::lower(Str::random(8)));
        $path = $dir . DIRECTORY_SEPARATOR . $nama;
        $gz = null;
        try {
            $hasil = DB::transaction(function () use ($row, $path, &$gz) {
                $company = DB::table('companies')->where('id', $row->company_id)->first();
                if (! $company) {
                    throw new DomainException('Perusahaan tidak ditemukan.');
                }
                $tabel = [];
                foreach ($this->tenantTables() as $t) {
                    $n = (int) $this->scoped($t, (int) $row->company_id)->count();
                    if ($n > 0) {
                        $tabel[$t] = $n;
                    }
                }
                $gz = gzopen($path, 'wb6');
                if (! $gz) {
                    throw new DomainException('Berkas ekspor tidak bisa dibuat di server.');
                }
                $f = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
                gzwrite($gz, json_encode(['format' => self::FORMAT, 'company_id' => (int) $company->id, 'company_public_id' => $company->public_id,
                    'migrasi_terakhir' => $this->lastMigration(), 'dibuat' => now()->toIso8601String(), 'tabel' => $tabel], $f) . "\n");
                gzwrite($gz, json_encode(['t' => 'companies', 'r' => $company], $f) . "\n");
                $baris = 1;
                foreach ($tabel as $t => $diharapkan) {
                    $n = 0;
                    foreach ($this->rows($t, (int) $row->company_id) as $r) {
                        gzwrite($gz, json_encode(['t' => $t, 'r' => $this->aman((array) $r)], $f) . "\n");
                        $n++;
                    }
                    if ($n !== $diharapkan) {
                        throw new DomainException("Jumlah baris tidak cocok pada tabel {$t} ({$n} dari {$diharapkan}).");
                    }
                    $baris += $n;
                }
                gzclose($gz);
                $gz = null;

                return ['tabel' => count($tabel) + 1, 'baris' => $baris];
            });
            @chmod($path, 0600);
            DB::table('platform_company_exports')->where('id', $exportId)->update([
                'status' => 'selesai', 'nama_berkas' => $nama, 'ukuran_byte' => filesize($path), 'checksum' => hash_file('sha256', $path),
                'jumlah_tabel' => $hasil['tabel'], 'jumlah_baris' => $hasil['baris'], 'selesai' => now(), 'updated_at' => now(),
            ]);
        } catch (Throwable $e) {
            if (is_resource($gz) || $gz) {
                @gzclose($gz);
            }
            @unlink($path);
            DB::table('platform_company_exports')->where('id', $exportId)->update([
                'status' => 'gagal', 'galat' => mb_substr($e instanceof DomainException ? $e->getMessage() : class_basename($e), 0, 160), 'selesai' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Nilai string yang bukan UTF-8 valid (biner) dibungkus base64 supaya json_encode tidak gagal. */
    private function aman(array $r): array
    {
        foreach ($r as $k => $v) {
            if (is_string($v) && ! mb_check_encoding($v, 'UTF-8')) {
                $r[$k] = [self::BIN => base64_encode($v)];
            }
        }

        return $r;
    }

    /** Keyset per id (tanpa offset); tabel tanpa kolom id dibaca sekaligus (tabel kecil). */
    private function rows(string $table, int $cid): Generator
    {
        if (! Schema::hasColumn($table, 'id')) {
            foreach ($this->scoped($table, $cid)->get() as $r) {
                yield $r;
            }

            return;
        }
        $last = 0;
        while (true) {
            $chunk = $this->scoped($table, $cid)->where('id', '>', $last)->orderBy('id')->limit(1000)->get();
            if ($chunk->isEmpty()) {
                return;
            }
            foreach ($chunk as $r) {
                yield $r;
            }
            $last = $chunk->last()->id;
        }
    }

    /** Hapus berkas ekspor selesai yang lebih tua dari batas simpan; riwayat tetap, statusnya "dihapus". @return int jumlah berkas */
    public function prune(): int
    {
        $batas = now()->subDays((int) config('platform_ops.company_export.keep_days', 14));
        $n = 0;
        foreach (DB::table('platform_company_exports')->where('status', 'selesai')->where('selesai', '<', $batas)->get(['id', 'nama_berkas']) as $e) {
            if ($e->nama_berkas) {
                @unlink($this->dir() . DIRECTORY_SEPARATOR . basename($e->nama_berkas));
            }
            DB::table('platform_company_exports')->where('id', $e->id)->update(['status' => 'dihapus', 'nama_berkas' => null, 'updated_at' => now()]);
            $n++;
        }

        return $n;
    }
}
