# Batch 5a: Lupa dan reset kata sandi (panel Web)

## Pasang
1. Ekstrak zip ke akar proyek (folder yang berisi `artisan`).
2. `php pasang_batch_5.php`  (cetak OK / SUDAH / GAGAL; aman diulang; cadangan `*.bak-batch-5`)
3. `php artisan view:clear` lalu `php artisan route:clear`
4. `php artisan test --filter=PasswordResetWebTest`  (9 tes)
5. Cek rute: `php artisan route:list --path=sandi` (4 rute: lupa-sandi GET/POST, reset-sandi GET/POST)

## Email
Pengiriman memakai pengaturan MAIL_* di `.env`. Untuk uji lokal tanpa SMTP: `MAIL_MAILER=log`, lalu tautan reset
muncul di `storage/logs/laravel.log`. Kalau SMTP gagal, pengguna tetap melihat pesan yang sama dan galatnya dicatat di log.

## Perilaku
- Pesan setelah minta tautan sama untuk email tidak dikenal, akun ditangguhkan, dan sukses (tidak membocorkan akun).
- Hanya akun `status = active` yang menerima tautan dan bisa reset.
- Token berlaku 60 menit (config/auth.php), sekali pakai; minta ulang dibatasi 1x per 60 detik per akun.
- Setelah reset: kata sandi diganti, `remember_token` diganti, token Sanctum (API/SPA) dicabut, audit `password_reset`.
- Sesi login di perangkat lain TIDAK diputus otomatis (sesi file/cookie); ditangani bersama 2FA di Batch 5b.
- Batas permintaan: 5 per menit (minta tautan), 10 per menit (kirim sandi baru), per IP.

## Uji manual 2 menit
1. Buka /panel/masuk, klik "Lupa kata sandi?", isi email akun Anda.
2. Ambil tautan dari kotak masuk atau laravel.log, buka, isi sandi baru, simpan.
3. Masuk dengan sandi baru. Tautan yang sama dibuka lagi harus gagal.

## Batalkan
Pulihkan `routes/web/panel.php.bak-batch-5` dan `resources/views/pages/auth/login.blade.php.bak-batch-5`, lalu hapus
file baru (controller, 2 view, routes/web/batch24.php, tes).
