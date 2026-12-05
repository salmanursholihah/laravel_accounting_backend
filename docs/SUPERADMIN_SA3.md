# Super Admin Platform - SA-3 (Katalog, integrasi, komunikasi)

## Pasang
1. Salin isi patch ke proyek (struktur folder sama). Berkas LAMA yang ditimpa: lihat "diubah".
2. `php artisan migrate` (migrasi `2026_12_07_000001_sa3_catalog_integrations_comms`: hanya tabel baru + data awal 7 aplikasi dan 1 templat email; bisa di-rollback).
3. `php artisan route:clear && php artisan config:clear && php artisan view:clear` (ada config baru `config/apps_catalog.php`, `config/comms.php`).
4. Worker antrean harus jalan bila `QUEUE_CONNECTION` bukan `sync` (email massal dikirim lewat job `SendPlatformBulkEmail`). Mulai ulang worker setelah mengubah SMTP platform.
5. Tes (MySQL 8 asli): `php artisan test --filter=SuperAdmin`; jalankan juga `--filter=AppStoreWebTest` dan `--filter=AiAnalysisWebTest`.

## Perilaku penting
- Katalog: `AppCatalogService` membaca `marketplace_apps` (aktif, berurutan). Tabel kosong/tidak ada = cadangan ke `config/apps_catalog.php`. Tenant melihat harga hanya bila > 0. Status "Segera" di katalog menang atas flag.
- Tabel `company_apps` TIDAK dibuat: belum ada alur "pasang" di sisi tenant. "Pemasang" dihitung dari layanan yang siap (integration_configs, ecommerce_connections, ai_configs, NPWP). Check In dan Email Faktur Pajak: "tidak dilacak".
- Integrasi: rahasia terenkripsi (APP_KEY) di `platform_integration_settings`; tampil tersamar; audit hanya memuat NAMA kolom rahasia yang berubah. Isian kosong = nilai lama tetap.
- Kunci AI bawaan: `AiConfigService::key()` = kunci perusahaan, atau kunci bawaan bila aktif. `ownKey()` hanya milik perusahaan; `show()` tidak pernah menampilkan kunci bawaan. Perusahaan tetap harus punya baris `ai_configs` berstatus aktif.
- SMTP platform: bila status aktif, `PlatformIntegrations::applyMail()` menimpa config mail saat boot (`PlatformServiceProvider`). Tidak aktif = .env dipakai seperti biasa.
- Midtrans platform: baru disimpan (belum dipakai; penagihan masih manual).
- Pantauan webhook: hanya `COUNT`/`MAX` per penyedia dan jumlah gagal per perusahaan. Kolom `payload` dan `external_id` tidak pernah dipilih.
- Banner: partial `layouts/partials/platform-banner.blade.php` di `layouts/app.blade.php`; teks di-escape; maksimal 3 banner; galat baca = tidak tampil.
- Email massal: draf lalu kirim sekali (klaim atomik status mengantre -> mengirim). Penerima: Owner sistem, status company_users aktif, perusahaan aktif, pengguna aktif, bukan Super Admin, unik per email. Isi di-escape. Alamat tidak ditampilkan dan tidak masuk audit.

## Berkas baru
config/{apps_catalog,comms}.php; database/migrations/2026_12_07_000001_sa3_catalog_integrations_comms.php;
app/Services/Platform/Integrations/PlatformIntegrations.php; app/Services/Platform/Comms/{AnnouncementService,EmailTemplateService}.php;
app/Services/SuperAdmin/{CatalogAdminService,IntegrationAdminService,CommsAdminService,WebhookMonitor}.php; app/Jobs/SendPlatformBulkEmail.php; app/Mail/PlatformBulkMail.php;
app/Http/Controllers/SuperAdmin/{AppCatalogController,IntegrationController,AnnouncementController,EmailController}.php;
resources/views/superadmin/{catalog/index,integrations/index,comms/announcements,comms/email,comms/_tabs,comms/_announcement-fields}.blade.php;
resources/views/emails/platform-bulk.blade.php; resources/views/layouts/partials/platform-banner.blade.php;
tests/Feature/SuperAdmin/{SuperAdminCatalogIntegrationTest,SuperAdminCommsTest}.php

## Berkas diubah (kecil)
routes/superadmin.php; resources/views/superadmin/{layout,dashboard}.blade.php; resources/views/layouts/app.blade.php (1 baris include banner);
app/Services/Integration/AppCatalogService.php (berbasis data); app/Services/Ai/AiConfigService.php (ownKey + cadangan); app/Services/SuperAdmin/DashboardMetrics.php; app/Providers/PlatformServiceProvider.php.

## Aksi audit baru
catalog.update, integration.update, announcement.create/update/activate/deactivate, bulkmail.create, bulkmail.send, emailtemplate.update. Semuanya wajib alasan.

## Batasan yang diketahui
- Templat email sistem: baru `email_massal` yang dipakai kode. Aplikasi belum punya email sistem lain (undangan, reset sandi) yang bisa dialihkan.
- Tidak ada uji kirim SMTP dari UI. Notifikasi pemeliharaan hanya banner (belum email otomatis terjadwal).
