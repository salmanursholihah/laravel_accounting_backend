<?php

namespace App\Services\Platform\Export;

use App\Models\PlatformAuditLog;
use DomainException;
use Illuminate\Support\Facades\DB;
use JsonException;
use Throwable;

/**
 * SA-12: pemulihan satu perusahaan dari berkas ekspor, HANYA lewat artisan oleh operator. Konservatif: hanya bila perusahaan itu
 * tidak ada sama sekali di database (mis. database pemulihan atau perusahaan sudah dihapus). Tidak menimpa dan tidak menggabung.
 * Semua-atau-tidak-sama-sekali (satu transaksi). Pengguna dan role sistem harus sudah ada.
 */
final class CompanyRestorer
{
    public function __construct(private CompanyExporter $x)
    {
    }

    /** @return array{company:string,tabel:int,baris:int,dry:bool} */
    public function restore(string $berkas, bool $jalankan, ?string $reason): array
    {
        if ($jalankan && mb_strlen(trim((string) $reason)) < 5) {
            throw new DomainException('Alasan wajib (minimal 5 karakter) untuk pemulihan sungguhan.');
        }
        $nama = basename($berkas);
        $path = $this->x->dir() . DIRECTORY_SEPARATOR . $nama;
        if (! is_file($path)) {
            throw new DomainException('Berkas tidak ditemukan di folder ekspor server.');
        }
        $rec = DB::table('platform_company_exports')->where('nama_berkas', $nama)->where('status', 'selesai')->first();
        if (! $rec) {
            throw new DomainException('Berkas tidak tercatat sebagai ekspor yang selesai.');
        }
        if (! hash_equals((string) $rec->checksum, (string) hash_file('sha256', $path))) {
            throw new DomainException('Checksum berkas tidak cocok; berkas berubah atau rusak.');
        }

        try {
            $h = $this->header($path);
            $this->cekHeader($h);
            $this->cekTarget($h);
            $ringkas = $this->scan($path, $h);
        } catch (JsonException) {
            throw new DomainException('Isi berkas bukan JSON yang valid.');
        }
        $baris = array_sum($h['tabel']) + 1;
        $out = ['company' => (string) $ringkas['nama'], 'tabel' => count($h['tabel']) + 1, 'baris' => $baris, 'dry' => ! $jalankan];
        if (! $jalankan) {
            return $out;
        }

        try {
            $this->tulis($path, $h);
        } catch (Throwable $e) {
            PlatformAuditLog::record(null, 'company.restore.gagal', 'company', (int) $h['company_id'], $ringkas['nama'], $reason, ['galat' => class_basename($e), 'via' => 'artisan']);
            throw new DomainException('Pemulihan gagal dan dibatalkan seluruhnya (' . class_basename($e) . '). Database tidak berubah.');
        }
        PlatformAuditLog::record(null, 'company.restore', 'company', (int) $h['company_id'], $ringkas['nama'], $reason, ['jumlah_tabel' => $out['tabel'], 'jumlah_baris' => $baris, 'via' => 'artisan']);

        return $out;
    }

    private function baris(string $path): \Generator
    {
        $gz = gzopen($path, 'rb');
        if (! $gz) {
            throw new DomainException('Berkas tidak bisa dibuka.');
        }
        try {
            while (! gzeof($gz)) {
                $l = gzgets($gz);
                if ($l !== false && trim($l) !== '') {
                    yield json_decode($l, true, 512, JSON_THROW_ON_ERROR);
                }
            }
        } finally {
            gzclose($gz);
        }
    }

    private function header(string $path): array
    {
        foreach ($this->baris($path) as $h) {
            return is_array($h) ? $h : [];
        }

        return [];
    }

    private function cekHeader(array $h): void
    {
        if (($h['format'] ?? null) !== CompanyExporter::FORMAT || ! isset($h['company_id'], $h['tabel']) || ! is_array($h['tabel'])) {
            throw new DomainException('Format berkas tidak dikenal.');
        }
        if (($h['migrasi_terakhir'] ?? null) !== $this->x->lastMigration()) {
            throw new DomainException('Versi skema database berbeda dari saat ekspor; pulihkan ke database dengan migrasi yang sama.');
        }
        $ada = $this->x->tenantTables();
        foreach (array_keys($h['tabel']) as $t) {
            if (! in_array($t, $ada, true)) {
                throw new DomainException("Tabel {$t} di berkas tidak dikenal oleh database ini.");
            }
        }
    }

    /** Perusahaan harus benar-benar tidak ada: tidak ada baris companies dan tidak ada baris tenant. */
    private function cekTarget(array $h): void
    {
        $cid = (int) $h['company_id'];
        if (DB::table('companies')->where('id', $cid)->orWhere('public_id', (string) ($h['company_public_id'] ?? ''))->exists()) {
            throw new DomainException('Perusahaan ini masih ada di database. Pemulihan hanya untuk perusahaan yang tidak ada sama sekali.');
        }
        foreach ($this->x->tenantTables() as $t) {
            // tabel append-only tidak pernah bisa dikosongkan (trigger), jadi sisa barisnya tidak menghalangi pemulihan
            if (in_array($t, CompanyExporter::APPEND_ONLY, true)) {
                continue;
            }
            if ($this->x->scoped($t, $cid)->exists()) {
                throw new DomainException("Masih ada data perusahaan ini di tabel {$t}. Pemulihan dibatalkan.");
            }
        }
    }

    /** Lintasan 1: hitung baris per tabel, cocokkan dengan header, dan pastikan pengguna serta role yang dirujuk ada. */
    private function scan(string $path, array $h): array
    {
        $hitung = [];
        $users = [];
        $roles = [];
        $roleDiBerkas = [];
        $nama = '';
        foreach ($this->baris($path) as $i => $b) {
            if ($i === 0) {
                continue;
            }
            $t = (string) ($b['t'] ?? '');
            $r = (array) ($b['r'] ?? []);
            if ($t === 'companies') {
                $nama = (string) ($r['nama'] ?? '');

                continue;
            }
            $hitung[$t] = ($hitung[$t] ?? 0) + 1;
            if ($t === 'company_users') {
                $users[(int) ($r['user_id'] ?? 0)] = true;
                if (! empty($r['role_id'])) {
                    $roles[(int) $r['role_id']] = true;
                }
            }
            if ($t === 'roles') {
                $roleDiBerkas[(int) ($r['id'] ?? 0)] = true;
            }
        }
        ksort($hitung);
        $h2 = $h['tabel'];
        ksort($h2);
        if ($hitung !== array_map('intval', $h2)) {
            throw new DomainException('Jumlah baris di berkas tidak cocok dengan header; berkas tidak lengkap.');
        }
        $u = array_keys($users);
        if ($u && DB::table('users')->whereIn('id', $u)->count() !== count($u)) {
            throw new DomainException('Ada pengguna anggota perusahaan yang tidak ada di database ini. Pulihkan pengguna terlebih dahulu.');
        }
        $perluRole = array_values(array_diff(array_keys($roles), array_keys($roleDiBerkas)));
        if ($perluRole && DB::table('roles')->whereIn('id', $perluRole)->count() !== count($perluRole)) {
            throw new DomainException('Ada role yang dirujuk anggota perusahaan tidak ada di database ini (jalankan seeder RBAC).');
        }

        return ['nama' => $nama];
    }

    /** Kembalikan nilai biner yang dibungkus base64 saat ekspor. */
    private function buka(array $r): array
    {
        foreach ($r as $k => $v) {
            if (is_array($v) && count($v) === 1 && isset($v[CompanyExporter::BIN])) {
                $r[$k] = base64_decode((string) $v[CompanyExporter::BIN], true);
            }
        }

        return $r;
    }

    /** Lintasan 2: tulis dalam satu transaksi, lalu cocokkan jumlah baris per tabel. */
    private function tulis(string $path, array $h): void
    {
        $cid = (int) $h['company_id'];
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            DB::transaction(function () use ($path, $h, $cid) {
                $buf = [];
                $tabel = null;
                $flush = function () use (&$buf, &$tabel) {
                    if ($buf && $tabel) {
                        // append-only: baris lama yang masih ada dibiarkan (insertOrIgnore), tidak pernah dihapus atau ditimpa
                        in_array($tabel, CompanyExporter::APPEND_ONLY, true) ? DB::table($tabel)->insertOrIgnore($buf) : DB::table($tabel)->insert($buf);
                    }
                    $buf = [];
                };
                foreach ($this->baris($path) as $i => $b) {
                    if ($i === 0) {
                        continue;
                    }
                    $t = (string) $b['t'];
                    if ($t !== $tabel || count($buf) >= 500) {
                        $flush();
                        $tabel = $t;
                    }
                    $buf[] = $this->buka((array) $b['r']);
                }
                $flush();
                foreach ($h['tabel'] as $t => $n) {
                    $ada = $this->x->scoped($t, $cid)->count();
                    if (in_array($t, CompanyExporter::APPEND_ONLY, true) ? $ada < (int) $n : $ada !== (int) $n) {
                        throw new DomainException("Jumlah baris setelah pemulihan tidak cocok pada tabel {$t}.");
                    }
                }
                if (! DB::table('companies')->where('id', $cid)->exists()) {
                    throw new DomainException('Baris perusahaan tidak terpulihkan.');
                }
            });
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }
}
