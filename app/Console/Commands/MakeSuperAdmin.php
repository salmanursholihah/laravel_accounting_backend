<?php

namespace App\Console\Commands;

use App\Models\CompanyUser;
use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Console\Command;

/** Super Admin pertama dibuat lewat perintah ini, bukan lewat pendaftaran. Akun wajib mengaktifkan 2FA saat masuk pertama. */
class MakeSuperAdmin extends Command
{
    protected $signature = 'platform:make-super-admin {email} {--name=Super Admin} {--password= : Kosongkan untuk diminta tanpa tampil di layar} {--force : Izinkan membuat meski sudah ada Super Admin (pemulihan)}';

    protected $description = 'Buat akun Super Admin Platform (hanya data platform, tanpa akses data keuangan tenant).';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Email tidak valid.');

            return self::FAILURE;
        }
        if (User::query()->where('is_admin_platform', true)->exists() && ! $this->option('force')) {
            $this->error('Sudah ada Super Admin. Tambah Super Admin lain lewat menu /platform/super-admin, atau pakai --force untuk pemulihan.');

            return self::FAILURE;
        }
        $password = (string) ($this->option('password') ?: $this->secret('Kata sandi (minimal 12 karakter)'));
        if (mb_strlen($password) < 12) {
            $this->error('Kata sandi minimal 12 karakter.');

            return self::FAILURE;
        }
        $existing = User::query()->where('email', $email)->first();
        if ($existing && CompanyUser::query()->where('user_id', $existing->getKey())->exists()) {
            $this->error('Email ini anggota perusahaan. Pakai email khusus untuk akun Super Admin.');

            return self::FAILURE;
        }

        $user = $existing ?? new User(['email' => $email]);
        $user->fill(['name' => $existing?->name ?? (string) $this->option('name'), 'password' => $password, 'status' => 'active'])
            ->forceFill(['is_admin_platform' => true, 'platform_granted_by' => null, 'platform_granted_at' => now(), 'email_verified_at' => $existing?->email_verified_at ?? now()])->save();

        PlatformAuditLog::record(null, 'admin.create_cli', 'user', (int) $user->getKey(), $user->email, 'Dibuat lewat perintah artisan');
        $this->info("Super Admin {$email} siap. Masuk di /platform/masuk, lalu aktifkan 2FA. Segera tambah Super Admin kedua (minimal dua).");

        return self::SUCCESS;
    }
}
