<?php

namespace App\Services\SuperAdmin;

use App\Models\CompanyUser;
use App\Models\PlatformAuditLog;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Akun Super Admin. Aturan: hak hanya diberi/dicabut Super Admin lain; selalu minimal dua Super Admin aktif. */
class AdminAccountService
{
    public const MINIMUM = 2;

    public function activeCount(): int
    {
        return User::query()->where('is_admin_platform', true)->where('status', 'active')->count();
    }

    /** Dipakai juga saat suspend: menolak bila kepergian $target membuat sisa Super Admin aktif kurang dari dua. */
    public function assertCanLose(User $target): void
    {
        if ($target->is_admin_platform && $target->status === 'active' && $this->activeCount() - 1 < self::MINIMUM) {
            throw new DomainException('Ditolak: harus selalu ada minimal dua Super Admin aktif.');
        }
    }

    public function create(User $actor, string $name, string $email, string $password, string $reason): User
    {
        return DB::transaction(function () use ($actor, $name, $email, $password, $reason) {
            if (User::query()->where('email', $email)->exists()) {
                throw new DomainException('Email sudah terdaftar. Gunakan "Jadikan Super Admin" untuk akun yang ada.');
            }
            $u = new User(['name' => $name, 'email' => $email, 'password' => $password, 'status' => 'active']);
            $u->forceFill(['is_admin_platform' => true, 'platform_granted_by' => $actor->getKey(), 'platform_granted_at' => now(), 'email_verified_at' => now()])->save();
            PlatformAuditLog::record($actor, 'admin.create', 'user', (int) $u->getKey(), $u->email, $reason);

            return $u;
        });
    }

    public function grant(User $actor, User $target, string $reason): void
    {
        DB::transaction(function () use ($actor, $target, $reason) {
            if ($actor->is($target)) {
                throw new DomainException('Hak Super Admin hanya bisa diberikan oleh Super Admin lain.');
            }
            if ($target->is_admin_platform) {
                throw new DomainException('Pengguna ini sudah Super Admin.');
            }
            if ($target->status !== 'active') {
                throw new DomainException('Akun pengguna sedang ditangguhkan.');
            }
            // Super Admin tidak boleh punya akses data keuangan tenant, jadi tidak boleh sekaligus anggota perusahaan
            if (CompanyUser::query()->where('user_id', $target->getKey())->exists()) {
                throw new DomainException('Pengguna ini anggota perusahaan. Akun Super Admin harus akun khusus tanpa keanggotaan perusahaan.');
            }
            $target->forceFill(['is_admin_platform' => true, 'platform_granted_by' => $actor->getKey(), 'platform_granted_at' => now()])->save();
            PlatformAuditLog::record($actor, 'admin.grant', 'user', (int) $target->getKey(), $target->email, $reason);
        });
    }

    public function revoke(User $actor, User $target, string $reason): void
    {
        DB::transaction(function () use ($actor, $target, $reason) {
            User::query()->where('is_admin_platform', true)->lockForUpdate()->get(); // serialkan pencabutan paralel
            $target = User::query()->findOrFail($target->getKey());
            if ($actor->is($target)) {
                throw new DomainException('Hak Super Admin hanya bisa dicabut oleh Super Admin lain.');
            }
            if (! $target->is_admin_platform) {
                throw new DomainException('Pengguna ini bukan Super Admin.');
            }
            $this->assertCanLose($target);
            $target->forceFill(['is_admin_platform' => false, 'platform_granted_by' => null, 'platform_granted_at' => null, 'session_revoked_at' => now()])->save();
            $target->tokens()->delete();
            PlatformAuditLog::record($actor, 'admin.revoke', 'user', (int) $target->getKey(), $target->email, $reason);
        });
    }
}
