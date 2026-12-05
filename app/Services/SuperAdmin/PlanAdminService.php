<?php

namespace App\Services\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Menu 4: master paket. Hanya metadata paket; tidak menyentuh data tenant. */
class PlanAdminService
{
    /** @param array<string,mixed> $d kode,nama,deskripsi,harga_bulanan,max_*,masa_aktif_hari,trial_days,urutan,features[] */
    public function save(User $actor, ?int $id, array $d, string $reason): int
    {
        $features = array_values(array_unique($d['features'] ?? []));
        $known = DB::table('platform_feature_flags')->pluck('kode')->all();
        if ($bad = array_diff($features, $known)) {
            throw new DomainException('Feature flag tidak dikenal: ' . implode(', ', $bad));
        }

        $row = [
            'nama' => $d['nama'], 'deskripsi' => $d['deskripsi'] ?? null, 'harga_bulanan' => $d['harga_bulanan'] ?? null,
            'max_users' => $d['max_users'] ?? null, 'max_companies' => $d['max_companies'] ?? null, 'max_tx_month' => $d['max_tx_month'] ?? null,
            'max_file_mb' => $d['max_file_mb'] ?? null, 'masa_aktif_hari' => $d['masa_aktif_hari'] ?? null,
            'trial_days' => (int) ($d['trial_days'] ?? 0), 'urutan' => (int) ($d['urutan'] ?? 0),
            'features_json' => json_encode($features), 'updated_at' => now(),
        ];

        return DB::transaction(function () use ($actor, $id, $d, $row, $reason) {
            if ($id === null) {
                if (DB::table('platform_plans')->where('kode', $d['kode'])->exists()) {
                    throw new DomainException("Kode paket '{$d['kode']}' sudah dipakai.");
                }
                $id = (int) DB::table('platform_plans')->insertGetId($row + ['kode' => $d['kode'], 'is_default' => false, 'is_active' => true, 'created_at' => now()]);
                PlatformAuditLog::record($actor, 'plan.create', 'plan', $id, $d['kode'], $reason, ['batas' => $this->limits($row)]);

                return $id;
            }
            $old = DB::table('platform_plans')->where('id', $id)->lockForUpdate()->first();
            if (! $old) {
                throw new DomainException('Paket tidak ditemukan.');
            }
            DB::table('platform_plans')->where('id', $id)->update($row);
            PlatformAuditLog::record($actor, 'plan.update', 'plan', $id, $old->kode, $reason, ['sebelum' => $this->limits((array) $old), 'sesudah' => $this->limits($row)]);

            return $id;
        });
    }

    public function setDefault(User $actor, int $id, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $reason) {
            $p = DB::table('platform_plans')->where('id', $id)->lockForUpdate()->first();
            if (! $p || ! $p->is_active) {
                throw new DomainException('Paket bawaan harus paket yang aktif.');
            }
            DB::table('platform_plans')->where('is_default', true)->update(['is_default' => false]);
            DB::table('platform_plans')->where('id', $id)->update(['is_default' => true, 'updated_at' => now()]);
            PlatformAuditLog::record($actor, 'plan.default', 'plan', $id, $p->kode, $reason);
        });
    }

    public function setActive(User $actor, int $id, bool $active, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $active, $reason) {
            $p = DB::table('platform_plans')->where('id', $id)->lockForUpdate()->first();
            if (! $p) {
                throw new DomainException('Paket tidak ditemukan.');
            }
            if (! $active && $p->is_default) {
                throw new DomainException('Paket bawaan tidak bisa dinonaktifkan. Jadikan paket lain sebagai bawaan dulu.');
            }
            DB::table('platform_plans')->where('id', $id)->update(['is_active' => $active, 'updated_at' => now()]);
            PlatformAuditLog::record($actor, $active ? 'plan.activate' : 'plan.deactivate', 'plan', $id, $p->kode, $reason);
        });
    }

    private function limits(array $r): array
    {
        return array_intersect_key($r, array_flip(['max_users', 'max_companies', 'max_tx_month', 'max_file_mb', 'masa_aktif_hari', 'trial_days', 'features_json']));
    }
}
