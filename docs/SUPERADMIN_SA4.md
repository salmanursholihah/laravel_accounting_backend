# Super Admin Platform - SA-4 (Kesehatan sistem, Backup & data)

## Pasang
1. Salin isi patch ke proyek (struktur folder sama). Berkas LAMA yang ditimpa: lihat "diubah".
2. `php artisan migrate` (migrasi `2026_12_08_000001_sa4_health_backup_data`: hanya tabel baru + 6 kebijakan retensi bawaan; bisa di-rollback).
3. `php artisan route:clear && php artisan config:clear && php artisan view:clear` (config baru `config/platform_ops.php`).
4. Tes (MySQL 8 asli): `php artisan test --filter=SuperAdminHealthTest`, `--filter=SuperAdminBackupDataTest`, lalu `--filter=SuperAdmin` (dashboard berubah).
5. Produksi: penjadwal (cron `schedule:run`) kini juga menjalankan `platform:integrity-check` 02:30 harian dan `platform:retention` Minggu 03:30.

## Menu 9 Kesehatan sistem (/platform/kesehatan)
- Antrean: driver, menunggu, macet (>30 mnt, hanya driver database), job gagal. Daftar job gagal hanya menampilkan NAMA kelas job + kelas exception + waktu (payload dan pesan galat bisa memuat data tenant: tidak pernah ditampilkan). Aksi: Coba ulang (`queue:retry`) dan Hapus (`queue:forget`), alasan wajib.
- Hitung ulang HPP tertunda per perusahaan (jumlah, tertua, macet > `recalc_stuck_minutes`, gagal 24 jam) tanpa nama barang/gudang. Aksi "Jalankan sekarang" = `stock:recalc --company=ID`.
- Pemeriksaan integritas: 4 cek per perusahaan aktif (jurnal seimbang vs baris, saldo ringkas akun vs baris jurnal, saldo stok vs stock_ledger, sisa tagihan faktur penjualan). Hasil hanya JUMLAH baris bermasalah. Run manual atau malam (`platform:integrity-check`).
- Mode pemeliharaan (tingkat aplikasi, bukan `artisan down`): semua permintaan tenant 503 (JSON untuk API) dengan pesan; `/platform/*`, `api/v1/webhooks/*`, `/up` dikecualikan. Galat membaca status = gagal terbuka (tidak memblokir). Cache 10 detik. Tidak berakhir otomatis; nonaktifkan manual.
- Webhook: ringkasan seperti Menu 8.

## Menu 10 Backup & data (/platform/backup-data)
- Antarmuka `BackupDriver` + `FakeBackupDriver` (hanya mencatat; checksum = sha256 label). Banner jelas bila driver fake. Driver sungguhan: daftarkan di `platform_ops.backup_drivers` dan set `PLATFORM_BACKUP_DRIVER`. Penjadwal backup hanya aktif bila driver bukan fake.
- "Catat backup eksternal" untuk XtraBackup/snapshot yang dijalankan di luar aplikasi (hanya label lokasi, tanpa kredensial).
- Uji restore memakai driver (backup bertipe `manual` ditolak: diuji di luar aplikasi). Pemulihan ke produksi TIDAK ada di web (sengaja): dilakukan operator server.
- Peringatan bila backup sukses terakhir lebih tua dari `backup_stale_hours` (26 jam) atau belum ada.
- Permintaan data pribadi (UU PDP): catat -> Anonimkan / Ekspor / Tolak. Anonimisasi: nama, email (`terhapus+ID@invalid.local`), sandi acak, 2FA, token, undangan, riwayat login (email/IP/UA); keanggotaan dinonaktifkan. DITOLAK bila pengguna satu-satunya Owner perusahaan yang belum ditutup. Dokumen keuangan, jurnal, dan audit tenant tidak dihapus (kewajiban retensi; `created_by` tetap menunjuk baris yang dianonimkan). Data pelanggan/karyawan = milik perusahaan, ditangani Owner. Email tidak masuk log audit (hanya `user#id`; label permintaan tersamar).
- Ekspor akun: JSON (profil, keanggotaan, 200 riwayat login terakhir), bukan dokumen keuangan.
- Retensi (bisa diubah, min. 7 hari): riwayat login 365, webhook selesai 180, undangan kedaluwarsa 30, job gagal 30, riwayat integritas 90, riwayat backup 400. Tidak pernah menyentuh platform_audit_logs, jurnal, atau dokumen tenant.

## Berkas baru
config/platform_ops.php; database/migrations/2026_12_08_000001_sa4_health_backup_data.php;
app/Services/Platform/{Maintenance/MaintenanceService,Integrity/IntegrityChecker,Integrity/IntegrityRunner,Backup/BackupDriver,Backup/FakeBackupDriver,Backup/BackupManager}.php;
app/Services/SuperAdmin/{HealthService,DataGovernanceService}.php; app/Http/Middleware/PlatformMaintenance.php;
app/Http/Controllers/SuperAdmin/{HealthController,DataController}.php; app/Console/Commands/{PlatformIntegrityCheck,PlatformBackup,PlatformRetention}.php;
resources/views/superadmin/{health,data}/index.blade.php; resources/views/errors/platform-maintenance.blade.php;
tests/Feature/SuperAdmin/{SuperAdminHealthTest,SuperAdminBackupDataTest}.php

## Berkas diubah (kecil)
routes/superadmin.php (rute SA-4); resources/views/superadmin/{layout,dashboard}.blade.php (menu aktif, placeholder SA-4 dilepas);
app/Services/SuperAdmin/DashboardMetrics.php (backup_terakhir, integritas_malam); app/Http/Kernel.php (1 baris middleware global); app/Console/Kernel.php (jadwal).

## Aksi audit baru
maintenance.enable/disable, queue.retry/forget, recalc.run, integrity.run, backup.run/external/restore_test, datareq.open/reject/export/anonymize, retention.update/purge. Semua aksi UI wajib alasan.

## Titik rawan (belum dijalankan; PHP tidak ada di sandbox penulis)
- `c_saldo_akun` mengandaikan account_balances menyimpan jurnal opening di kolom debit/kredit (bukan penutup) dan semua jurnal non-closing. Bila tes/produksi menunjukkan temuan palsu, periksa PostingOrchestrator/JournalService cara memperbarui account_balances lalu sesuaikan cek ini.
- `c_sisa_tagihan` hanya cek batas wajar (sisa/dibayar <= total), bukan rekonsiliasi alokasi penuh. Faktur pembelian belum dicek.
- Tes pemeliharaan memakai `/api/v1/webhooks/midtrans` hanya untuk memastikan BUKAN 503.
- Tes retry job sukses tidak ada (queue:retry mendorong ke koneksi asli; hanya forget dan galat retry yang diuji).
- `queue:forget`/`queue:retry` memakai kolom `uuid` failed_jobs (Laravel 8+).
- `password_reset_tokens` dipakai saat anonimisasi (tabel bawaan Laravel 10).

## Batasan
- Tanpa pemulihan ke produksi dari web, tanpa ekspor/pemulihan per perusahaan (skrip Tahap 8 bagian 11 belum), tanpa notifikasi email otomatis untuk backup usang/integritas.
- Mode pemeliharaan tidak berakhir otomatis pada "perkiraan selesai" (hanya informasi).
