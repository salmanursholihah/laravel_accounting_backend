# Panduan server produksi Kasira

Asumsi: satu VPS Ubuntu 22.04/24.04 dengan Nginx, PHP-FPM, dan MySQL 8.0.16+ (bukan MariaDB; migrasi memakai CHECK, trigger, dan collation `utf8mb4_0900_ai_ci`). Versi PHP mengikuti `composer.json` Anda. Kalau memakai hosting bersama (cPanel), lihat bagian "Kalau hosting bersama" di bawah.

## 1. Sebelum mulai
- Domain sudah mengarah ke IP server, dan sertifikat HTTPS aktif (Let's Encrypt/Certbot).
- Ekstensi PHP umum Laravel: `mbstring, xml, curl, zip, gd, bcmath, intl, pdo_mysql`.
- Folder web mengarah ke `public/`, bukan ke root proyek.
- Alat `mysqldump` dan `mysql` terpasang (paket `mysql-client`). Backup Super Admin memerlukannya.

## 2. Pasang aplikasi
```
cd /var/www/kasira
composer install --no-dev --optimize-autoloader
cp deploy/env.production.example .env      # lalu isi semua nilai ISI_...
php artisan key:generate                   # hanya pada server baru dengan database kosong
php artisan migrate --force
php artisan db:seed --class=RbacSeeder --force
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
```
Izin folder: `storage` dan `bootstrap/cache` harus bisa ditulis user PHP. Jangan `chmod 777`.

Buat Super Admin pertama dengan perintah artisan yang sudah ada (lihat `docs/SUPERADMIN_SA1.md`), lalu aktifkan 2FA.

## 3. Penjadwal (cron), wajib
Tambahkan SATU baris ini untuk user PHP (`crontab -u www-data -e`):
```
* * * * * cd /var/www/kasira && php artisan schedule:run >> /dev/null 2>&1
```
Ini yang menjalankan: hitung ulang stok (5 menit), transaksi berulang (01:00), backup harian (01:30), pemeriksaan integritas (02:30), prune ekspor, pengingat langganan (08:00), peringatan Super Admin, dan salinan backup luar server serta uji restore bila diaktifkan.

## 4. Worker antrean, wajib
Ekspor perusahaan, email massal, salinan backup, uji restore, dan hitung ulang stok berjalan lewat antrean. Tanpa worker, semuanya macet di status "mengantre".
1. `php artisan queue:table && php artisan migrate --force` (hanya bila tabel `jobs` belum ada; cek dulu).
2. Salin `deploy/supervisor-kasira-worker.conf` ke `/etc/supervisor/conf.d/kasira-worker.conf`.
3. `sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl status`
4. Setiap kali deploy kode baru: `php artisan queue:restart`.

## 5. Midtrans live
1. Di dashboard Midtrans **production** (bukan sandbox): buat Server Key dengan izin Snap Checkout = Write dan Core API = Read. Capability lain None.
2. Menu Integrasi Super Admin > Midtrans platform: mode **live**, isi Server Key live, status aktif.
3. Di dashboard Midtrans production, Settings > Configuration > Payment Notification URL: `https://DOMAIN_ANDA/api/v1/webhooks/midtrans-platform`.
4. Uji dengan satu pembayaran kecil sungguhan, lalu cek langganan dan Audit log (`subscription.paid`).
5. Webhook tenant (`/api/v1/webhooks/midtrans`) adalah URL berbeda untuk akun Midtrans milik tiap perusahaan. Jangan tertukar.

## 6. Keamanan
- `APP_DEBUG=false`, `APP_ENV=production`, `PLATFORM_IP_ALLOWLIST_BYPASS=false`.
- Daftar IP Super Admin (menu Keamanan akses) diaktifkan hanya setelah IP kantor terdaftar DAN ada akun Super Admin cadangan di luar daftar. Katup darurat: set bypass `true` sementara di `.env`, `php artisan config:cache`, perbaiki daftar, lalu kembalikan.
- Database memakai user khusus (`kasira_app`), bukan root.
- Folder backup dan ekspor di luar `public/`, hak akses `750`.
- Firewall: buka hanya 80/443/SSH. Port MySQL 3306 tidak dibuka ke internet.
- Webhook publik `api/v1/webhooks/*` tetap bisa diakses saat mode pemeliharaan (sudah diatur di `config/platform_ops.php`).

## 7. Backup dan pemulihan
- Backup harian otomatis ke `PLATFORM_BACKUP_DIR` (jalan sendiri setelah driver `mysqldump` aktif).
- Salinan ke luar server: pilih penyedia (S3/Wasabi/R2), isi `AWS_*` dan `PLATFORM_OFFSITE_DISK`. Tanpa ini, satu server rusak berarti semua backup ikut hilang.
- Uji restore: buat user MySQL khusus yang hanya berhak pada database `platform_rt\_%`, isi `PLATFORM_RESTORE_DB_*`, lalu `PLATFORM_RESTORE_REAL=true`.
- Latih pemulihan sekali di server percobaan sebelum dibutuhkan sungguhan.

## 8. Deploy pembaruan (tiap rilis)
```
php artisan down --retry=60        # opsional; webhook tetap lolos
git pull && composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
php artisan up
```
Selalu backup database sebelum `migrate`.

## 9. Daftar periksa sebelum buka untuk pelanggan
- [ ] HTTPS aktif, `APP_URL` https
- [ ] `APP_DEBUG=false`, bypass IP false
- [ ] Cron `schedule:run` jalan (cek `php artisan schedule:list`)
- [ ] Worker hidup (`supervisorctl status`)
- [ ] Email uji terkirim (menu Integrasi > Uji kirim SMTP)
- [ ] Backup pertama sukses dan uji restore lolos
- [ ] Salinan backup luar server aktif
- [ ] Midtrans live diuji satu pembayaran
- [ ] Minimal dua akun Super Admin dengan 2FA
- [ ] `php artisan test` hijau di lingkungan staging (bukan di database produksi)

## Kalau hosting bersama (cPanel)
Bisa, dengan batasan: cron lewat menu Cron Jobs, tetapi worker antrean biasanya tidak bisa dijalankan terus. Alternatifnya cron tiap menit `php artisan queue:work --stop-when-empty --max-time=55`. Cek juga apakah MySQL-nya 8.0.16+ dan `mysqldump` tersedia. Untuk fitur backup/restore Super Admin, VPS jauh lebih cocok.
