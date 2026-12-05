# Super Admin Platform - SA-1 (Fondasi)

## Pasang
1. Salin isi patch ke proyek (struktur folder sama). Berkas LAMA yang ditimpa: lihat daftar "diubah" di bawah.
2. `php artisan migrate` (migrasi `2026_12_05_000001_sa1_platform_admin_foundation`; aman untuk data lama, bisa di-rollback).
3. `php artisan route:clear` (dan `config:clear`/`view:clear` bila pernah di-cache).
4. Buat Super Admin pertama: `php artisan platform:make-super-admin email@anda.com` (kata sandi diminta tanpa tampil, min. 12 karakter; gunakan email KHUSUS, bukan email anggota perusahaan).
5. Buka `/platform/masuk`, masuk, aktifkan 2FA (wajib), lalu buat Super Admin kedua di menu Super Admin (aturan minimal dua aktif).
6. Tes (MySQL 8 asli): `php artisan test --filter=SuperAdmin`

## Berkas baru
app/Console/Commands/MakeSuperAdmin.php; app/Http/Controllers/SuperAdmin/*; app/Http/Middleware/EnsurePlatformAdmin.php;
app/Listeners/RecordWebLogin.php; app/Models/{PlatformAuditLog,LoginHistory}.php; app/Services/SuperAdmin/*;
database/migrations/2026_12_05_000001_sa1_platform_admin_foundation.php; resources/views/superadmin/**; routes/superadmin.php;
tests/Feature/SuperAdmin/*; docs/SUPERADMIN_SA1.md

## Berkas diubah (kecil)
- RouteServiceProvider: memuat routes/superadmin.php. PlatformServiceProvider: alias `platform.admin` + listener login.
- Web/Auth/LoginController dan Api/Platform/AuthController: tolak akun Super Admin; tolak bila SEMUA perusahaan pengguna ditangguhkan/ditutup (pesan jelas).
- Web/EnsureWebAuthenticated: sesi Super Admin tidak berlaku di /panel; sesi yang dicabut keluar.
- CreateCompany dan CompanyUserService::accept: Super Admin tidak boleh membuat/menjadi anggota perusahaan.
