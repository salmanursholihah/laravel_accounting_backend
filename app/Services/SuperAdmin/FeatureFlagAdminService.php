<?php

namespace App\Services\SuperAdmin;

use App\Models\Company;
use App\Models\PlatformAuditLog;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Menu 5: feature flag. Aktif per paket (diatur di paket) atau per perusahaan (override di sini). */
class FeatureFlagAdminService
{
    public function updateFlag(User $actor, string $kode, string $nama, ?string $deskripsi, string $rilis, string $reason): void
    {
        if (! in_array($rilis, ['segera', 'tersedia'], true)) {
            throw new DomainException('Status rilis harus segera atau tersedia.');
        }
        DB::transaction(function () use ($actor, $kode, $nama, $deskripsi, $rilis, $reason) {
            $f = DB::table('platform_feature_flags')->where('kode', $kode)->lockForUpdate()->first();
            if (! $f) {
                throw new DomainException('Flag tidak ditemukan.');
            }
            DB::table('platform_feature_flags')->where('kode', $kode)->update(['nama' => $nama, 'deskripsi' => $deskripsi, 'status_rilis' => $rilis, 'updated_at' => now()]);
            PlatformAuditLog::record($actor, 'flag.update', 'flag', (int) $f->id, $kode, $reason, ['rilis_sebelum' => $f->status_rilis, 'rilis_sesudah' => $rilis]);
        });
    }

    /** $enabled null = hapus override (kembali mengikuti paket). */
    public function setCompanyOverride(User $actor, Company $c, string $kode, ?bool $enabled, string $reason): void
    {
        DB::transaction(function () use ($actor, $c, $kode, $enabled, $reason) {
            if (! DB::table('platform_feature_flags')->where('kode', $kode)->exists()) {
                throw new DomainException('Flag tidak ditemukan.');
            }
            $w = ['company_id' => $c->getKey(), 'flag_kode' => $kode];
            if ($enabled === null) {
                DB::table('platform_company_feature_overrides')->where($w)->delete();
            } else {
                $exists = DB::table('platform_company_feature_overrides')->where($w)->lockForUpdate()->exists();
                $vals = ['enabled' => $enabled, 'alasan' => $reason, 'created_by' => $actor->getKey(), 'updated_at' => now()];
                $exists ? DB::table('platform_company_feature_overrides')->where($w)->update($vals) : DB::table('platform_company_feature_overrides')->insert($w + $vals + ['created_at' => now()]);
            }
            PlatformAuditLog::record($actor, 'flag.company_override', 'company', (int) $c->getKey(), $c->nama, $reason, ['flag' => $kode, 'enabled' => $enabled]);
        });
    }
}
