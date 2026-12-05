# Super Admin Platform - SA-2 (Paket, feature flag, template)

## Pasang
1. Salin isi patch ke proyek (struktur folder sama). Berkas LAMA yang ditimpa: lihat "diubah".
2. `php artisan migrate` (migrasi `2026_12_06_000001_sa2_plans_flags_templates`: hanya tabel baru + data awal paket Free/Pro dan 6 flag; bisa di-rollback).
3. `php artisan route:clear && php artisan config:clear && php artisan view:clear` (ada config baru `config/plans.php`).
4. Tes (MySQL 8 asli): `php artisan test --filter=SuperAdmin`.
   Dijalankan dulu juga: `--filter=AccessAdminTest`, `--filter=NumberingTest`, `--filter=PostingTest`, `--filter=SeedTaxAndTermDefaultsTest`.

## Perilaku penting
- Perusahaan LAMA tidak punya langganan = "legacy": tanpa batas, semua fitur aktif. Tidak ada yang berubah sampai Super Admin menetapkan paket.
- Perusahaan BARU otomatis mendapat paket bawaan (is_default, awalnya Free; trial bila paket punya trial_days). Matikan lewat `config/plans.php`.
- Langganan kedaluwarsa (lewat berakhir_pada) atau dibatalkan: jatuh ke paket bawaan. Dihitung saat dibaca, tanpa scheduler.
- Kuota ditegakkan: pengguna (undangan, terima undangan, aktifkan ulang anggota), transaksi per bulan (awal `PostingOrchestrator::post`), perusahaan per akun pemilik (`CreateCompany`). Data yang sudah melebihi batas tidak dihapus; hanya penambahan baru yang ditolak.
- Feature flag: kode flag = kode fitur di rbac (mis. `smartlink_e_commerce`). Dicek di `RequireFeature` dan `RequireFeatureForWeb`; Toko Aplikasi menampilkan "Segera" / "Tidak termasuk paket".
- Template: `TemplateRepository::cfg('coa.accounts')` dst. menggantikan `config()` di ApplyChartTemplate, SeedTaxAndTermDefaults, NumberingService dan 3 NumberingController. Tanpa override, hasilnya sama persis dengan config.

## Berkas baru
database/migrations/2026_12_06_000001_sa2_plans_flags_templates.php; config/plans.php; app/Exceptions/QuotaException.php;
app/Listeners/AssignDefaultPlanForCompany.php; app/Services/Platform/Plans/{PlanResolver,QuotaService,FeatureFlags}.php;
app/Services/Platform/Templates/TemplateRepository.php; app/Services/SuperAdmin/{PlanAdminService,SubscriptionAdminService,FeatureFlagAdminService,TemplateAdminService}.php;
app/Http/Controllers/SuperAdmin/{PlanController,FeatureFlagController,SubscriptionController,TemplateController}.php;
resources/views/superadmin/{plans,flags,templates}/*, resources/views/superadmin/partials/{subscription,subscription-fields,override-fields}.blade.php;
tests/Feature/SuperAdmin/{SuperAdminPlanTest,SuperAdminQuotaTest,SuperAdminFlagTemplateTest}.php

## Berkas diubah (kecil)
routes/superadmin.php; resources/views/superadmin/{layout,dashboard,companies/show}.blade.php; app/Http/Controllers/SuperAdmin/CompanyController.php;
app/Services/SuperAdmin/DashboardMetrics.php; app/Providers/PlatformServiceProvider.php; app/Services/Platform/Actions/CreateCompany.php;
app/Services/Platform/Access/{CompanyUserService,RequireFeature}.php; app/Http/Middleware/Web/RequireFeatureForWeb.php;
app/Services/Accounting/Posting/PostingOrchestrator.php; app/Services/Integration/AppCatalogService.php;
app/Services/Accounting/ChartOfAccounts/ApplyChartTemplate.php; app/Services/Accounting/Setup/SeedTaxAndTermDefaults.php;
app/Services/Accounting/Numbering/NumberingService.php; app/Http/Controllers/{Api/Accounting,Accounting,Web/Accounting}/NumberingController.php;
tests/TestCase.php (mematikan paket otomatis di tes lama); tests/Feature/SuperAdmin/SuperAdminAccessTest.php (satu assertion dashboard).
