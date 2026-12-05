<?php

namespace App\Services\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Platform\Auth\TotpService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Aksi Super Admin atas pengguna global. Semua wajib alasan (diisi pemanggil) dan dicatat di log platform. */
class UserAdminService
{
    public function __construct(private AdminAccountService $admins, private TotpService $totp)
    {
    }

    public function suspend(User $actor, User $target, string $reason): void
    {
        DB::transaction(function () use ($actor, $target, $reason) {
            User::query()->where('is_admin_platform', true)->lockForUpdate()->get();
            $target = User::query()->findOrFail($target->getKey());
            if ($actor->is($target)) {
                throw new DomainException('Anda tidak bisa menangguhkan akun sendiri.');
            }
            $this->admins->assertCanLose($target);
            $target->forceFill(['status' => 'suspended', 'session_revoked_at' => now()])->save();
            $target->tokens()->delete();
            PlatformAuditLog::record($actor, 'user.suspend', 'user', (int) $target->getKey(), $target->email, $reason);
        });
    }

    public function activate(User $actor, User $target, string $reason): void
    {
        $target->forceFill(['status' => 'active'])->save();
        PlatformAuditLog::record($actor, 'user.activate', 'user', (int) $target->getKey(), $target->email, $reason);
    }

    public function revokeSessions(User $actor, User $target, string $reason): void
    {
        $this->cut($target);
        PlatformAuditLog::record($actor, 'user.revoke_sessions', 'user', (int) $target->getKey(), $target->email, $reason);
    }

    /** Sandi lama dibuat tidak berlaku (diganti nilai acak), sesi/token dicabut, lalu tautan atur ulang dikirim ke email pengguna. */
    public function forcePasswordReset(User $actor, User $target, string $reason): void
    {
        $target->forceFill(['password' => Hash::make(Str::random(48))])->save();
        $this->cut($target);
        PlatformAuditLog::record($actor, 'user.force_password_reset', 'user', (int) $target->getKey(), $target->email, $reason);
        try {
            Password::broker()->sendResetLink(['email' => $target->email]);
        } catch (\Throwable $e) {
            Log::warning('Tautan reset sandi gagal dikirim', ['user_id' => $target->getKey(), 'error' => $e->getMessage()]);
        }
    }

    public function resetTwoFactor(User $actor, User $target, string $reason): void
    {
        $this->totp->clear($target);
        $this->cut($target);
        PlatformAuditLog::record($actor, 'user.reset_2fa', 'user', (int) $target->getKey(), $target->email, $reason);
    }

    private function cut(User $target): void
    {
        $target->forceFill(['session_revoked_at' => now()])->save();
        $target->tokens()->delete();
    }
}
