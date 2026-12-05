<?php

namespace App\Services\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Menu 10 (bagian data): permintaan data pribadi (UU PDP) dan retensi.
 * Penghapusan = ANONIMISASI akun pengguna. Dokumen keuangan (jurnal, faktur, audit tenant) tidak pernah dihapus: referensi created_by
 * tetap menunjuk baris pengguna yang sudah dianonimkan. Data pribadi pihak ketiga (pelanggan, karyawan) milik perusahaan dan
 * ditangani Owner perusahaan, bukan dari platform. Log platform tidak memuat email: hanya "user#id".
 */
class DataGovernanceService
{
    public function open(User $actor, string $email, string $jenis): int
    {
        if (! in_array($jenis, ['hapus', 'ekspor'], true)) {
            throw new DomainException('Jenis permintaan tidak dikenal.');
        }
        $u = User::query()->where('email', trim($email))->first();
        if (! $u || $u->is_admin_platform) {
            throw new DomainException('Pengguna tidak ditemukan.');
        }
        if (DB::table('platform_data_requests')->where('user_id', $u->getKey())->where('jenis', $jenis)->where('status', 'diterima')->exists()) {
            throw new DomainException('Sudah ada permintaan terbuka yang sama untuk pengguna ini.');
        }
        $id = DB::table('platform_data_requests')->insertGetId([
            'user_id' => $u->getKey(), 'label' => $this->mask($u->email), 'jenis' => $jenis, 'status' => 'diterima',
            'diterima_pada' => now(), 'batas_waktu' => now()->addDays((int) config('platform_ops.data_request_days', 14)), 'diproses_oleh' => $actor->getKey(),
        ]);
        PlatformAuditLog::record($actor, 'datareq.open', 'user', (int) $u->getKey(), 'user#' . $u->getKey(), 'Permintaan ' . $jenis . ' diterima', ['request_id' => $id]);

        return $id;
    }

    public function reject(User $actor, int $id, string $reason): void
    {
        $r = $this->openRequest($id);
        DB::table('platform_data_requests')->where('id', $id)->update(['status' => 'ditolak', 'catatan' => mb_substr($reason, 0, 500), 'selesai_pada' => now(), 'diproses_oleh' => $actor->getKey()]);
        PlatformAuditLog::record($actor, 'datareq.reject', 'user', $r->user_id, 'user#' . $r->user_id, $reason, ['request_id' => $id]);
    }

    /** Ekspor data akun (profil, keanggotaan, riwayat login). Tidak memuat dokumen keuangan. */
    public function export(User $actor, int $id, string $reason): array
    {
        $r = $this->openRequest($id, 'ekspor');
        $u = User::query()->findOrFail($r->user_id);
        $data = [
            'akun' => ['nama' => $u->name, 'email' => $u->email, 'status' => $u->status, 'dibuat' => (string) $u->created_at, 'login_terakhir' => (string) $u->last_login],
            'keanggotaan' => DB::table('company_users as cu')->join('companies as c', 'c.id', '=', 'cu.company_id')->join('roles as ro', 'ro.id', '=', 'cu.role_id')
                ->where('cu.user_id', $u->getKey())->get(['c.nama as perusahaan', 'ro.nama as role', 'cu.status'])->map(fn ($x) => (array) $x)->all(),
            'riwayat_login' => DB::table('login_histories')->where('user_id', $u->getKey())->orderByDesc('id')->limit(200)->get(['area', 'success', 'ip', 'user_agent', 'created_at'])->map(fn ($x) => (array) $x)->all(),
        ];
        DB::table('platform_data_requests')->where('id', $id)->update(['status' => 'selesai', 'selesai_pada' => now(), 'diproses_oleh' => $actor->getKey(), 'catatan' => 'Ekspor akun diserahkan']);
        PlatformAuditLog::record($actor, 'datareq.export', 'user', (int) $u->getKey(), 'user#' . $u->getKey(), $reason, ['request_id' => $id]);

        return $data;
    }

    public function anonymize(User $actor, int $id, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $reason) {
            $r = $this->openRequest($id, 'hapus', true);
            $u = User::query()->whereKey($r->user_id)->lockForUpdate()->firstOrFail();
            if ($u->is_admin_platform) {
                throw new DomainException('Akun Super Admin tidak dapat dianonimkan lewat jalur ini.');
            }
            $this->assertNotSoleOwner($u);
            $oldEmail = $u->email;
            $u->forceFill([
                'name' => 'Pengguna Terhapus', 'email' => 'terhapus+' . $u->getKey() . '@invalid.local', 'password' => Hash::make(Str::random(48)), 'status' => 'suspended',
                'remember_token' => null, 'session_revoked_at' => now(), 'email_verified_at' => null,
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null,
            ])->save();
            $u->tokens()->delete();
            DB::table('company_users')->where('user_id', $u->getKey())->update(['status' => 'inactive', 'updated_at' => now()]);
            DB::table('user_invitations')->where('email', $oldEmail)->delete();
            DB::table('login_histories')->where('user_id', $u->getKey())->update(['email' => null, 'ip' => null, 'user_agent' => null]);
            DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
            DB::table('platform_data_requests')->where('id', $id)->update(['status' => 'selesai', 'selesai_pada' => now(), 'diproses_oleh' => $actor->getKey(), 'catatan' => 'Akun dianonimkan; dokumen keuangan dipertahankan sesuai kewajiban retensi']);
            PlatformAuditLog::record($actor, 'datareq.anonymize', 'user', (int) $u->getKey(), 'user#' . $u->getKey(), $reason, ['request_id' => $id]);
        });
    }

    private function assertNotSoleOwner(User $u): void
    {
        $ownerRole = DB::table('roles')->whereNull('company_id')->where('nama', 'Owner')->where('is_sistem', true)->value('id');
        $companies = DB::table('company_users as cu')->join('companies as c', 'c.id', '=', 'cu.company_id')->where('cu.user_id', $u->getKey())->where('cu.status', 'active')
            ->where('cu.role_id', $ownerRole)->where('c.status', '<>', 'closed')->pluck('c.id');
        foreach ($companies as $cid) {
            $lain = DB::table('company_users')->where('company_id', $cid)->where('role_id', $ownerRole)->where('status', 'active')->where('user_id', '<>', $u->getKey())->exists();
            if (! $lain) {
                throw new DomainException('Pengguna adalah satu-satunya Owner sebuah perusahaan yang belum ditutup. Alihkan kepemilikan atau tutup perusahaan terlebih dahulu.');
            }
        }
    }

    private function openRequest(int $id, ?string $jenis = null, bool $lock = false): object
    {
        $q = DB::table('platform_data_requests')->where('id', $id);
        $r = ($lock ? $q->lockForUpdate() : $q)->first();
        if (! $r || $r->status !== 'diterima') {
            throw new DomainException('Permintaan tidak ditemukan atau sudah diproses.');
        }
        if ($jenis && $r->jenis !== $jenis) {
            throw new DomainException('Aksi tidak sesuai dengan jenis permintaan.');
        }

        return $r;
    }

    private function mask(string $email): string
    {
        [$l, $d] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($l, 0, 2) . str_repeat('*', max(1, mb_strlen($l) - 2)) . '@' . $d;
    }

    // ---- retensi ----
    public function policies(): \Illuminate\Support\Collection
    {
        return DB::table('platform_retention_policies')->orderBy('kunci')->get();
    }

    public function updatePolicy(User $actor, string $kunci, int $hari, bool $aktif, string $reason): void
    {
        if ($hari < 7) {
            throw new DomainException('Retensi minimal 7 hari.');
        }
        if (! DB::table('platform_retention_policies')->where('kunci', $kunci)->exists()) {
            throw new DomainException('Kebijakan tidak dikenal.');
        }
        DB::table('platform_retention_policies')->where('kunci', $kunci)->update(['hari' => $hari, 'is_active' => $aktif, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        PlatformAuditLog::record($actor, 'retention.update', 'retention', null, $kunci, $reason, ['hari' => $hari, 'aktif' => $aktif]);
    }

    /** Hapus data lewat batas retensi. platform_audit_logs, jurnal, dan dokumen tenant TIDAK pernah disentuh. @return array<string,int> */
    public function purge(?User $actor = null): array
    {
        $out = [];
        foreach ($this->policies()->where('is_active', true) as $p) {
            $cut = now()->subDays($p->hari);
            $n = match ($p->kunci) {
                'login_histories' => DB::table('login_histories')->where('created_at', '<', $cut)->delete(),
                'webhook_selesai' => DB::table('webhook_events')->where('status_proses', 'done')->where('diterima_pada', '<', $cut)->delete(),
                'undangan_kedaluwarsa' => DB::table('user_invitations')->whereIn('status', ['expired', 'revoked', 'pending'])->where('kedaluwarsa_pada', '<', $cut)->delete(),
                'job_gagal' => \Illuminate\Support\Facades\Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->where('failed_at', '<', $cut)->delete() : 0,
                'integritas_run' => DB::table('platform_integrity_runs')->where('mulai', '<', $cut)->delete(),
                'backup_run' => DB::table('platform_backup_runs')->where('mulai', '<', $cut)->delete(),
                default => 0,
            };
            DB::table('platform_retention_policies')->where('kunci', $p->kunci)->update(['terakhir_jalan' => now(), 'terakhir_dihapus' => $n]);
            $out[$p->kunci] = (int) $n;
        }
        PlatformAuditLog::record($actor, 'retention.purge', 'retention', null, 'semua kebijakan aktif', $actor ? 'Dijalankan manual' : 'Terjadwal', $out);

        return $out;
    }
}
