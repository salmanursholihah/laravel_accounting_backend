# SA-6a: Peran & hak akses, dashboard diperkaya, sidebar berkelompok

File baru: RoleOverviewService, RoleController, views superadmin/roles/{index,show}, tes SuperAdminRoleTest.
File diubah: routes/superadmin.php (2 rute), DashboardController, superadmin/dashboard, superadmin/companies/show, superadmin/layout, layouts/partials/brand-mark.
Tanpa migrasi. Hanya-baca; tanpa nama/email pengguna dan tanpa data keuangan.
Perintah: php artisan route:clear && php artisan view:clear && php artisan test --filter=SuperAdmin
Edit manual bila file pernah Anda ubah: tambah 2 rute peran di routes/superadmin.php; di layout ganti blok <a> sidebar dengan blok @foreach $groups; brand-mark memakai <b>, bukan <span>.

# SA-6b: backup sungguhan (mysqldump)
.env: PLATFORM_BACKUP_DRIVER=mysqldump ; PLATFORM_MYSQLDUMP_PATH=mysqldump (Windows: path lengkap mysqldump.exe, mis. C:\xampp\mysql\bin\mysqldump.exe) ; opsional PLATFORM_BACKUP_DIR, PLATFORM_BACKUP_KEEP=14, PLATFORM_BACKUP_TIMEOUT=3600.
Setelah mengubah .env: php artisan config:clear. Backup terjadwal 01:30 otomatis aktif bila driver bukan fake (butuh cron schedule:run).
Berkas: storage/app/backups/platform/dump-*.sql.gz (tidak bisa diunduh dari web, sengaja).

# SA-6c: peringatan otomatis
Kondisi: integritas tidak bersih, job gagal >= 10, antrean macet (driver database), backup usang (driver bukan fake), Super Admin aktif < 2, mode pemeliharaan aktif > 6 jam.
Banner di dashboard selalu tampil. Email: perintah platform:alerts tiap 30 menit (butuh cron schedule:run dan MAIL_MAILER yang valid); sekali per kondisi per 24 jam, reset saat kondisi pulih. Matikan email: PLATFORM_ALERT_EMAIL=false.
Perubahan di app/Console/Kernel.php: satu baris $schedule->command('platform:alerts')->everyThirtyMinutes()->withoutOverlapping();

# SA-6d: fitur terpotong
Migrasi baru: 2026_12_09_000001_sa6d_email_templates (3 templat pengingat). Jalankan php artisan migrate.
- Kesehatan: kartu "Versi & lingkungan" (isi APP_VERSION di .env bila ingin versi aplikasi tampil).
- Integrasi: "Uji kirim SMTP" (alamat tujuan tidak disimpan di audit).
- Komunikasi > Email: templat pengingat_trial, pengingat_langganan, langganan_berakhir bisa diedit.
- Pengingat langganan: php artisan platform:subscription-reminders (harian 08:00), H-7/H-3/H-1 ke Owner aktif + pemberitahuan sekali setelah berakhir. Matikan: PLATFORM_REMINDER_EMAIL=false. Penurunan paket otomatis sudah ditangani PlanResolver (berakhir_pada lewat => paket bawaan).
- Audit: filter tanggal + Ekspor CSV (maks 50.000 baris, ekspor dicatat, sel rumus dinetralkan).
- Pemeliharaan: centang "Berakhir otomatis" saat mengaktifkan; php artisan platform:maintenance-expire (tiap menit).
Kernel.php: 2 baris jadwal baru.

# SA-7: keamanan akses /platform
Migrasi: 2026_12_10_000001_sa7_access_security (tabel platform_ip_allowlist). php artisan migrate.
Menu baru "Keamanan akses" (/platform/keamanan-akses): daftar IP (mati secara bawaan) dan batas sesi (idle 30 menit, maks 8 jam, bisa diubah).
Urutan aman: tambahkan IP Anda + IP cadangan dulu, baru aktifkan. Sistem menolak aktivasi/penghapusan yang mengunci IP sendiri.
Katup darurat di server: php artisan platform:ip-allowlist-off, atau PLATFORM_IP_ALLOWLIST_BYPASS=true di .env lalu php artisan config:clear.
Di belakang proxy/CDN (Cloudflare, Nginx): atur app/Http/Middleware/TrustProxies.php ($proxies) agar IP asli terbaca; kalau tidak, daftar IP melihat IP proxy.
File diubah: routes/superadmin.php (rute baru + grup middleware platform.ip; logo tetap publik), EnsurePlatformAdmin (cek sesi), PlatformServiceProvider (alias), config/platform_ops.php, superadmin/layout (menu).

# SA-8: hak akses role bawaan sebagai data
Tanpa migrasi (memakai platform_templates / platform_template_revisions yang sudah ada, kunci "rbac").
Menu baru di grup Paket & fitur: "Hak akses bawaan" (/platform/hak-akses-bawaan) dan "Akun sistem" (/platform/akun-sistem, baca saja).
PENTING: role bawaan adalah satu set baris global. Perubahan BERLAKU LANGSUNG untuk semua perusahaan (tidak seperti bagan akun yang hanya untuk perusahaan baru). Role kustom buatan Owner tidak ikut berubah. Owner tidak bisa diubah; hak "hapus perusahaan" hanya Owner.
RbacSeeder kini memakai config + override, jadi db:seed ulang tidak membatalkan perubahan. Kembalikan ke bawaan per role dari menu.
Akun sistem sengaja tidak bisa diedit: kuncinya dipakai aturan posting jurnal di kode.
File diubah: database/seeders/RbacSeeder.php, PlatformServiceProvider, RoleOverviewService (menu Peran membaca konfigurasi efektif), routes, layout, templates/index.

# SA-9: backup lanjutan (salinan luar server + uji restore sungguhan)
Migrasi: 2026_12_11_000001_sa9_backup_offsite (6 kolom nullable di platform_backup_runs). php artisan migrate.

Salinan luar server (mati bila PLATFORM_OFFSITE_DISK kosong)
- .env: PLATFORM_OFFSITE_DISK=s3 (NAMA disk di config/filesystems.php) ; opsional PLATFORM_OFFSITE_PREFIX=platform-backups, PLATFORM_OFFSITE_KEEP=30, PLATFORM_OFFSITE_STALE_HOURS=50.
- S3/Wasabi/R2/MinIO: composer require league/flysystem-aws-s3-v3 "^3.0" ; isi AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, AWS_DEFAULT_REGION, AWS_BUCKET, dan untuk selain AWS: AWS_ENDPOINT (+ AWS_USE_PATH_STYLE_ENDPOINT=true bila perlu). Kredensial hanya di .env.
- Alur: backup mysqldump sukses -> checksum berkas lokal diperiksa -> unggah -> verifikasi ada + ukuran sama -> kirim berkas .sha256 pendamping -> retensi (simpan PLATFORM_OFFSITE_KEEP terbaru; hanya berkas dump-*.sql.gz dan .sha256-nya di dalam prefix yang boleh dihapus).
- Gagal salin TIDAK menggagalkan backup lokal; hasil di kolom "Salinan luar" riwayat. Perintah: php artisan platform:backup-offsite {id?} (jadwal harian 06:00 mengulang yang gagal). Tombol "Salin ke luar server" per baris (alasan wajib, tercatat di audit).
- php artisan platform:backup kini juga menyalin dan mengembalikan status gagal bila salinan gagal (terlihat di cron).
- Dump TIDAK dienkripsi oleh aplikasi. Pakai bucket privat + enkripsi di sisi penyimpanan + akses terbatas.
- Bila QUEUE_CONNECTION bukan sync, tombol web memakai antrean: queue:work harus jalan.

Uji restore sungguhan (mati bila PLATFORM_RESTORE_REAL bukan true)
- .env: PLATFORM_RESTORE_REAL=true ; PLATFORM_MYSQL_PATH=mysql (Windows: path lengkap mysql.exe) ; opsional PLATFORM_RESTORE_TIMEOUT=3600.
- Sangat disarankan user MySQL khusus yang hanya punya hak pada database sementara, lalu isi PLATFORM_RESTORE_DB_USERNAME / _PASSWORD (/ _HOST / _PORT):
  CREATE USER 'rt_user'@'localhost' IDENTIFIED BY '...'; GRANT ALL PRIVILEGES ON `platform\_rt\_%`.* TO 'rt_user'@'localhost';
- Cara kerja: lolos uji berkas dulu -> buat database platform_rt_<12 hex> -> impor dump (DEFINER dan perintah GTID/binlog dibuang) -> cocokkan jumlah tabel dengan isi dump + tabel migrations berisi -> DROP database sementara (selalu, termasuk saat gagal).
- Pesan galat hanya kode galat MySQL + nomor baris. Dijalankan di antrean dari tombol "Uji restore sungguhan"; juga php artisan platform:restore-test {id?} dan jadwal bulanan (tgl 1, 04:30). Satu uji sungguhan pada satu waktu.

Peringatan (halaman Backup & data; kosong bila driver fake): salinan terakhir gagal, salinan luar terakhir lebih tua dari 50 jam / belum ada, uji restore sungguhan belum pernah lolos / lebih tua dari 45 hari.
Banner dashboard dan email untuk peringatan ini BELUM disambung ke sistem peringatan SA-6c (lihat catatan serah terima). Metode siap pakai: App\Services\Platform\Backup\BackupWarnings::list().

File diubah: config/platform_ops.php, app/Console/Kernel.php (jadwal, dalam blok driver bukan fake), PlatformBackup.php, BackupManager.php, DataController.php, routes/superadmin.php (1 rute), superadmin/data/index.blade.php.
Perintah: php artisan migrate && php artisan config:clear && php artisan route:clear && php artisan view:clear && php artisan test --filter=SuperAdmin
