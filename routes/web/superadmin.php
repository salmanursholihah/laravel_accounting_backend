<?php

use App\Http\Controllers\SuperAdmin\AdminController;
use App\Http\Controllers\SuperAdmin\AnnouncementController;
use App\Http\Controllers\SuperAdmin\AppCatalogController;
use App\Http\Controllers\SuperAdmin\AuditController;
use App\Http\Controllers\SuperAdmin\AuthController;
use App\Http\Controllers\SuperAdmin\BrandingController;
use App\Http\Controllers\SuperAdmin\CompanyController;
use App\Http\Controllers\SuperAdmin\DashboardController;
use App\Http\Controllers\SuperAdmin\CompanyExportController;
use App\Http\Controllers\SuperAdmin\DataController;
use App\Http\Controllers\SuperAdmin\EmailController;
use App\Http\Controllers\SuperAdmin\FeatureFlagController;
use App\Http\Controllers\SuperAdmin\HealthController;
use App\Http\Controllers\SuperAdmin\IntegrationController;
use App\Http\Controllers\SuperAdmin\PlanController;
use App\Http\Controllers\SuperAdmin\RbacTemplateController;
use App\Http\Controllers\SuperAdmin\RoleController;
use App\Http\Controllers\SuperAdmin\SecurityController;
use App\Http\Controllers\SuperAdmin\SubscriptionController;
use App\Http\Controllers\SuperAdmin\TemplateController;
use App\Http\Controllers\SuperAdmin\TwoFactorSetupController;
use App\Http\Controllers\SuperAdmin\UserController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SuperAdmin\LandingController;
/*
| Super Admin Platform: /platform/*, terpisah dari /panel. Dimuat dari RouteServiceProvider (grup middleware 'web').
| Sengaja TIDAK ADA rute ke jurnal, faktur, laporan, atau "masuk sebagai tenant".
*/
Route::prefix('platform')->name('sa.')->group(function () {
    Route::get('logo', [BrandingController::class, 'logo'])->name('brand.logo'); // SA-5: publik, dipakai halaman login
    // SA-7: semua rute di bawah ini melewati daftar IP (logo tetap publik karena dipakai halaman login dan panel tenant)
    Route::middleware('platform.ip')->group(function () {
    Route::get('masuk', [AuthController::class, 'create'])->middleware('platform.door')->name('login');
    Route::post('masuk', [AuthController::class, 'store'])->middleware(['platform.door', 'throttle:login'])->name('login.store');
    Route::get('verifikasi', [AuthController::class, 'challenge'])->middleware('platform.door')->name('2fa.challenge');
    Route::post('verifikasi', [AuthController::class, 'verify'])->middleware(['platform.door', 'throttle:login'])->name('2fa.verify');

    // Boleh sebelum 2FA aktif
    Route::middleware('platform.admin:setup')->group(function () {
        Route::post('keluar', [AuthController::class, 'destroy'])->name('logout');
        Route::get('keamanan', [TwoFactorSetupController::class, 'show'])->name('2fa.setup');
        Route::post('keamanan/mulai', [TwoFactorSetupController::class, 'start'])->name('2fa.start');
        Route::post('keamanan/konfirmasi', [TwoFactorSetupController::class, 'confirm'])->name('2fa.confirm');
    });

    Route::middleware('platform.admin')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('perusahaan', [CompanyController::class, 'index'])->name('companies.index');
        Route::get('perusahaan/{publicId}', [CompanyController::class, 'show'])->name('companies.show');
        Route::post('perusahaan/{publicId}/tangguhkan', [CompanyController::class, 'suspend'])->name('companies.suspend');
        Route::post('perusahaan/{publicId}/aktifkan', [CompanyController::class, 'activate'])->name('companies.activate');
        Route::post('perusahaan/{publicId}/tutup', [CompanyController::class, 'close'])->name('companies.close');
        Route::post('perusahaan/{publicId}/ganti-pemilik', [CompanyController::class, 'changeOwner'])->name('companies.owner');
        Route::post('perusahaan/{publicId}/catatan', [CompanyController::class, 'note'])->name('companies.note');

        Route::get('pengguna', [UserController::class, 'index'])->name('users.index');
        Route::get('pengguna/{publicId}', [UserController::class, 'show'])->name('users.show');
        Route::post('pengguna/{id}/tangguhkan', [UserController::class, 'suspend'])->name('users.suspend');
        Route::post('pengguna/{id}/aktifkan', [UserController::class, 'activate'])->name('users.activate');
        Route::post('pengguna/{id}/reset-sandi', [UserController::class, 'forceReset'])->name('users.reset-password');
        Route::post('pengguna/{id}/cabut-sesi', [UserController::class, 'revokeSessions'])->name('users.revoke-sessions');
        Route::post('pengguna/{id}/reset-2fa', [UserController::class, 'resetTwoFactor'])->name('users.reset-2fa');

        Route::get('super-admin', [AdminController::class, 'index'])->name('admins.index');
        Route::post('super-admin', [AdminController::class, 'store'])->name('admins.store');
        Route::post('super-admin/jadikan', [AdminController::class, 'grant'])->name('admins.grant');
        Route::post('super-admin/{id}/cabut', [AdminController::class, 'revoke'])->name('admins.revoke');

        // SA-2: paket, langganan manual, feature flag, template bawaan
        Route::post('perusahaan/{publicId}/langganan', [SubscriptionController::class, 'assign'])->name('companies.subscription');
        Route::post('perusahaan/{publicId}/perpanjang', [SubscriptionController::class, 'extend'])->name('companies.extend');
        Route::post('perusahaan/{publicId}/flag', [SubscriptionController::class, 'override'])->name('companies.override');

        Route::get('paket', [PlanController::class, 'index'])->name('plans.index');
        Route::post('paket', [PlanController::class, 'store'])->name('plans.store');
        Route::put('paket/{id}', [PlanController::class, 'update'])->whereNumber('id')->name('plans.update');
        Route::post('paket/{id}/bawaan', [PlanController::class, 'makeDefault'])->whereNumber('id')->name('plans.default');
        Route::post('paket/{id}/status', [PlanController::class, 'toggle'])->whereNumber('id')->name('plans.toggle');

        Route::get('feature-flag', [FeatureFlagController::class, 'index'])->name('flags.index');
        Route::put('feature-flag/{kode}', [FeatureFlagController::class, 'update'])->name('flags.update');

        Route::get('template', [TemplateController::class, 'index'])->name('templates.index');
        Route::get('template/{kunci}', [TemplateController::class, 'show'])->name('templates.show');
        Route::put('template/{kunci}', [TemplateController::class, 'update'])->name('templates.update');
        Route::post('template/{kunci}/kembalikan', [TemplateController::class, 'reset'])->name('templates.reset');

        // SA-3: katalog Toko Aplikasi, integrasi platform, komunikasi
        Route::get('katalog-aplikasi', [AppCatalogController::class, 'index'])->name('catalog.index');
        Route::put('katalog-aplikasi/{kode}', [AppCatalogController::class, 'update'])->name('catalog.update');

        Route::get('integrasi', [IntegrationController::class, 'index'])->name('integrations.index');
        Route::put('integrasi/{kunci}', [IntegrationController::class, 'update'])->name('integrations.update');
        Route::post('integrasi-smtp/uji', [IntegrationController::class, 'smtpTest'])->name('integrations.smtp-test'); // SA-6d

        Route::get('komunikasi', [AnnouncementController::class, 'index'])->name('comms.index');
        Route::post('komunikasi/pengumuman', [AnnouncementController::class, 'store'])->name('comms.announcements.store');
        Route::put('komunikasi/pengumuman/{id}', [AnnouncementController::class, 'update'])->whereNumber('id')->name('comms.announcements.update');
        Route::post('komunikasi/pengumuman/{id}/status', [AnnouncementController::class, 'toggle'])->whereNumber('id')->name('comms.announcements.toggle');
        Route::get('komunikasi/email', [EmailController::class, 'index'])->name('comms.email');
        Route::post('komunikasi/email', [EmailController::class, 'store'])->name('comms.email.store');
        Route::post('komunikasi/email/{id}/kirim', [EmailController::class, 'send'])->whereNumber('id')->name('comms.email.send');
        Route::get('komunikasi/email/{id}/penerima', [EmailController::class, 'recipients'])->whereNumber('id')->name('comms.email.recipients');
        Route::put('komunikasi/templat/{kode}', [EmailController::class, 'updateTemplate'])->name('comms.templates.update');

        // SA-4: kesehatan sistem, backup & data
        Route::get('kesehatan', [HealthController::class, 'index'])->name('health.index');
        Route::post('kesehatan/integritas', [HealthController::class, 'runIntegrity'])->name('health.integrity.run');
        Route::post('kesehatan/job/{uuid}/coba-ulang', [HealthController::class, 'retryJob'])->name('health.jobs.retry');
        Route::post('kesehatan/job/{uuid}/hapus', [HealthController::class, 'forgetJob'])->name('health.jobs.forget');
        Route::post('kesehatan/hpp/{companyId}/jalankan', [HealthController::class, 'runRecalc'])->whereNumber('companyId')->name('health.recalc.run');
        Route::post('kesehatan/pemeliharaan/aktifkan', [HealthController::class, 'enableMaintenance'])->name('health.maintenance.enable');
        Route::post('kesehatan/pemeliharaan/nonaktifkan', [HealthController::class, 'disableMaintenance'])->name('health.maintenance.disable');

        Route::get('backup-data', [DataController::class, 'index'])->name('data.index');
        Route::get('ekspor-perusahaan', [CompanyExportController::class, 'index'])->name('exports.index');
        Route::post('ekspor-perusahaan', [CompanyExportController::class, 'store'])->name('exports.store');
        Route::post('backup-data/backup', [DataController::class, 'backup'])->name('data.backup.run');
        Route::post('backup-data/backup/eksternal', [DataController::class, 'external'])->name('data.backup.external');
        Route::post('backup-data/backup/{id}/uji', [DataController::class, 'restoreTest'])->whereNumber('id')->name('data.backup.test');
        Route::post('backup-data/backup/{id}/salin', [DataController::class, 'offsite'])->whereNumber('id')->name('data.backup.offsite');
        Route::post('backup-data/permintaan', [DataController::class, 'openRequest'])->name('data.requests.store');
        Route::post('backup-data/permintaan/{id}/anonimkan', [DataController::class, 'anonymize'])->whereNumber('id')->name('data.requests.anonymize');
        Route::post('backup-data/permintaan/{id}/tolak', [DataController::class, 'reject'])->whereNumber('id')->name('data.requests.reject');
        Route::post('backup-data/permintaan/{id}/ekspor', [DataController::class, 'export'])->whereNumber('id')->name('data.requests.export');
        Route::put('backup-data/retensi/{kunci}', [DataController::class, 'updatePolicy'])->name('data.retention.update');
        Route::post('backup-data/retensi/jalankan', [DataController::class, 'runRetention'])->name('data.retention.run');

        // SA-5: tampilan platform (nama, warna, logo)
        Route::get('branding', [BrandingController::class, 'index'])->name('branding.index');
        Route::post('branding', [BrandingController::class, 'update'])->name('branding.update');
        Route::post('branding/kembalikan', [BrandingController::class, 'reset'])->name('branding.reset');


            // Halaman depan (landing) yang kontennya diatur Super Admin
            Route::get('halaman-depan', [LandingController::class, 'index'])->name('landing.index');
            Route::post('halaman-depan/urutan', [LandingController::class, 'order'])->name('landing.order');
            Route::get('halaman-depan/{kunci}', [LandingController::class, 'edit'])->name('landing.edit');
            Route::put('halaman-depan/{kunci}', [LandingController::class, 'update'])->name('landing.update');
            Route::post('halaman-depan/{kunci}/status', [LandingController::class, 'toggle'])->name('landing.toggle');
            Route::post('halaman-depan/{kunci}/kembalikan', [LandingController::class, 'reset'])->name('landing.reset');


            // SA-8: hak akses role bawaan (data, berlaku langsung ke semua perusahaan) dan peta akun sistem (baca saja)
            Route::get('hak-akses-bawaan', [RbacTemplateController::class, 'index'])->name('rbac.index');
        Route::get('hak-akses-bawaan/{role}', [RbacTemplateController::class, 'edit'])->name('rbac.edit');
        Route::put('hak-akses-bawaan/{role}', [RbacTemplateController::class, 'update'])->name('rbac.update');
        Route::post('hak-akses-bawaan/{role}/kembalikan', [RbacTemplateController::class, 'reset'])->name('rbac.reset');
        Route::get('akun-sistem', [RbacTemplateController::class, 'systemAccounts'])->name('sysaccounts.index');

        // SA-7: keamanan akses (daftar IP, batas sesi)
        Route::get('keamanan-akses', [SecurityController::class, 'index'])->name('security.index');
        Route::post('keamanan-akses/ip', [SecurityController::class, 'addIp'])->name('security.ip.add');
        Route::delete('keamanan-akses/ip/{id}', [SecurityController::class, 'removeIp'])->whereNumber('id')->name('security.ip.remove');
        Route::post('keamanan-akses/ip-aktif', [SecurityController::class, 'enableIp'])->name('security.ip.enable');
        Route::post('keamanan-akses/ip-nonaktif', [SecurityController::class, 'disableIp'])->name('security.ip.disable');
        Route::put('keamanan-akses/sesi', [SecurityController::class, 'saveSession'])->name('security.session');

        // SA-6: peran & hak akses (hanya-baca)
        Route::get('peran', [RoleController::class, 'index'])->name('roles.index');
        Route::get('peran/{nama}', [RoleController::class, 'show'])->name('roles.show');

        Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
        Route::get('audit/ekspor', [AuditController::class, 'export'])->name('audit.export'); // SA-6d
    });
    });
});
