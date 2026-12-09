<?php

namespace App\Services\Platform\Templates;

use App\Models\PlatformAuditLog;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * SA-8: hak akses role bawaan sebagai DATA (override di platform_templates['rbac']) dengan fallback ke config/rbac.php.
 * PERHATIAN: role bawaan adalah satu set baris global yang dipakai SEMUA perusahaan. Mengubahnya berlaku LANGSUNG untuk seluruh
 * perusahaan, tidak seperti template bagan akun yang hanya untuk perusahaan baru. Karena itu: Owner tidak bisa diubah, ada validasi
 * ketat, ringkasan dampak, riwayat revisi, dan tombol kembali ke bawaan. Struktur katalog (modul dan fitur) tetap di kode.
 * RbacSeeder memakai effectiveConfig() sehingga menjalankan ulang seeder tidak membatalkan perubahan.
 */
class RbacTemplate
{
    public const KEY = 'rbac';

    public const LEVEL = ['V' => 'Lihat', 'C' => 'Kelola', 'F' => 'Penuh'];

    private ?array $memo = null;

    public function override(): array
    {
        try {
            $json = DB::table('platform_templates')->where('kunci', self::KEY)->value('data_json');
        } catch (Throwable) {
            return [];
        }

        return $json ? (array) json_decode($json, true) : [];
    }

    /** config('rbac') dengan matrix, khusus_role, dan post_hanya_miliknya diganti override bila ada. */
    public function effectiveConfig(bool $fresh = false): array
    {
        if ($this->memo !== null && ! $fresh) {
            return $this->memo;
        }
        $cfg = (array) config('rbac');
        $o = $this->override();
        if ($o) {
            $cfg['matrix'] = array_replace($cfg['matrix'], (array) ($o['matrix'] ?? []));
            $cfg['khusus_role'] = array_replace($cfg['khusus_role'], (array) ($o['khusus_role'] ?? []));
            if (isset($o['post_hanya_miliknya'])) {
                $cfg['post_hanya_miliknya'] = array_values((array) $o['post_hanya_miliknya']);
            }
        }

        return $this->memo = $cfg;
    }

    /** @return list<string> role yang boleh diubah (semua bawaan kecuali Owner) */
    public function editableRoles(): array
    {
        return array_values(array_diff(array_keys((array) config('rbac.matrix')), ['Owner']));
    }

    public function isCustom(string $role): bool
    {
        return isset($this->override()['matrix'][$role]);
    }

    /** Level efektif tiap fitur untuk satu role: [fitur => F|C|V|null]. */
    public function levels(string $role): array
    {
        $cfg = $this->effectiveConfig();
        $m = $cfg['matrix'][$role] ?? [];
        $out = [];
        foreach ($cfg['modules'] as $module => $fiturs) {
            $spec = $m[$module] ?? ($m['*'] ?? null);
            foreach ($fiturs as $f) {
                $out[$f] = $spec === null ? null : (is_array($spec) ? ($spec[$f] ?? null) : $spec);
            }
        }

        return $out;
    }

    /** @return array<string, int|float|string|null> aksi khusus => batas */
    public function khusus(string $role): array
    {
        $cfg = $this->effectiveConfig();
        $k = $cfg['khusus_role'][$role] ?? [];

        return $k === '*' ? array_fill_keys($cfg['khusus'], null) : (array) $k;
    }

    public function ownOnly(string $role): bool
    {
        return in_array($role, $this->effectiveConfig()['post_hanya_miliknya'], true);
    }

    /** @return array{anggota:int, perusahaan:int} keanggotaan aktif pada role bawaan ini (terdampak langsung oleh perubahan) */
    public function impact(string $role): array
    {
        $q = DB::table('company_users as cu')->join('roles as r', 'r.id', '=', 'cu.role_id')->where('r.nama', $role)->where('r.is_sistem', 1)->where('cu.status', 'active');

        return ['anggota' => (int) (clone $q)->count(), 'perusahaan' => (int) (clone $q)->distinct()->count('cu.company_id')];
    }

    /**
     * @param  array<string, string>  $levels  fitur => F|C|V|'' (kosong = tidak ada akses)
     * @param  array<string, mixed>  $khusus  aksi => batas|null (hanya aksi yang dicentang)
     * @return array{versi:int, ditambah:int, dicabut:int}
     */
    public function save(User $actor, string $role, array $levels, array $khusus, bool $own, string $reason): array
    {
        $this->assertEditable($role);
        $cfg = (array) config('rbac');
        $map = [];
        $known = [];
        foreach ($cfg['modules'] as $module => $fiturs) {
            foreach ($fiturs as $f) {
                $known[$f] = true;
                $lv = $levels[$f] ?? '';
                if ($lv === '' || $lv === null) {
                    continue;
                }
                if (! isset(self::LEVEL[$lv])) {
                    throw new DomainException("Level tidak dikenal untuk {$f}.");
                }
                $map[$module][$f] = $lv;
            }
        }
        if ($bad = array_diff(array_keys($levels), array_keys($known))) {
            throw new DomainException('Fitur tidak dikenal: ' . implode(', ', array_slice($bad, 0, 3)) . '.');
        }
        $k = [];
        foreach ($khusus as $aksi => $batas) {
            if (! in_array($aksi, $cfg['khusus'], true)) {
                throw new DomainException("Hak khusus tidak dikenal: {$aksi}.");
            }
            if ($aksi === 'hapus_perusahaan') {
                throw new DomainException('Hak "hapus perusahaan" hanya untuk Owner.');
            }
            if ($batas === '' || $batas === null) {
                $k[$aksi] = null;
            } elseif ($aksi === 'ubah_harga_diskon' && is_numeric($batas) && $batas >= 0 && $batas <= 100) {
                $k[$aksi] = $batas + 0;
            } else {
                throw new DomainException("Batas untuk {$aksi} tidak valid (hanya ubah_harga_diskon yang punya batas, 0-100 persen).");
            }
        }

        return $this->persist($actor, $role, $reason, function (array $o) use ($role, $map, $k, $own) {
            $o['matrix'][$role] = $map;
            $o['khusus_role'][$role] = $k;
            $list = (array) ($o['post_hanya_miliknya'] ?? $this->effectiveConfig(true)['post_hanya_miliknya']);
            $list = array_values(array_diff($list, [$role]));
            if ($own) {
                $list[] = $role;
            }
            $o['post_hanya_miliknya'] = array_values(array_unique($list));

            return $o;
        });
    }

    /** Kembalikan satu role ke bawaan config. */
    public function reset(User $actor, string $role, string $reason): array
    {
        $this->assertEditable($role);
        if (! $this->isCustom($role)) {
            throw new DomainException('Role ini sudah memakai bawaan config.');
        }

        return $this->persist($actor, $role, $reason, function (array $o) use ($role) {
            unset($o['matrix'][$role], $o['khusus_role'][$role]);
            $list = array_values(array_diff((array) ($o['post_hanya_miliknya'] ?? []), [$role]));
            if (in_array($role, (array) config('rbac.post_hanya_miliknya'), true)) {
                $list[] = $role;
            }
            $o['post_hanya_miliknya'] = array_values(array_unique($list));

            return $o;
        }, true);
    }

    private function assertEditable(string $role): void
    {
        if (! in_array($role, $this->editableRoles(), true)) {
            throw new DomainException('Role ini tidak dapat diubah (Owner selalu penuh).');
        }
    }

    private function grants(int $roleId): array
    {
        return DB::table('role_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')->where('rp.role_id', $roleId)
            ->get(['p.fitur', 'p.aksi', 'rp.hanya_miliknya', 'rp.nilai_batas'])->map(fn ($g) => "{$g->fitur}:{$g->aksi}:{$g->hanya_miliknya}:{$g->nilai_batas}")->all();
    }

    private function persist(User $actor, string $role, string $reason, \Closure $mutate, bool $isReset = false): array
    {
        $roleId = (int) DB::table('roles')->whereNull('company_id')->where('nama', $role)->value('id');
        if (! $roleId) {
            throw new DomainException('Role bawaan belum ada di database. Jalankan RbacSeeder.');
        }
        $impact = $this->impact($role);

        return DB::transaction(function () use ($actor, $role, $reason, $mutate, $isReset, $roleId, $impact) {
            $before = $this->grants($roleId);
            $row = DB::table('platform_templates')->where('kunci', self::KEY)->lockForUpdate()->first();
            $o = $mutate($row ? (array) json_decode($row->data_json, true) : []);
            $versi = ($row->versi ?? 0) + 1;
            $kosong = empty($o['matrix']);
            if ($kosong) {
                DB::table('platform_templates')->where('kunci', self::KEY)->delete();
                $versi = 0;
            } else {
                $enc = json_encode($o, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $row
                    ? DB::table('platform_templates')->where('id', $row->id)->update(['data_json' => $enc, 'versi' => $versi, 'updated_by' => $actor->getKey(), 'updated_at' => now()])
                    : DB::table('platform_templates')->insert(['kunci' => self::KEY, 'data_json' => $enc, 'versi' => $versi, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            }
            DB::table('platform_template_revisions')->insert(['kunci' => self::KEY, 'versi' => $versi, 'data_json' => $kosong ? null : $enc, 'alasan' => mb_substr("[{$role}] {$reason}", 0, 500), 'actor_id' => $actor->getKey(), 'created_at' => now()]);

            $this->memo = null;
            (new \Database\Seeders\RbacSeeder())->run(); // sinkron ke role_permissions semua role bawaan dari konfigurasi efektif
            $after = $this->grants($roleId);
            $tambah = count(array_diff($after, $before));
            $cabut = count(array_diff($before, $after));
            PlatformAuditLog::record($actor, $isReset ? 'rbac.reset' : 'rbac.update', 'role', $roleId, $role, $reason, ['versi' => $versi, 'ditambah' => $tambah, 'dicabut' => $cabut, 'anggota_terdampak' => $impact['anggota'], 'perusahaan_terdampak' => $impact['perusahaan']]);

            return ['versi' => $versi, 'ditambah' => $tambah, 'dicabut' => $cabut];
        });
    }
}
