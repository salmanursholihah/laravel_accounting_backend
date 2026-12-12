<?php

/*
| Digabung otomatis dari routes/web/index.php, routes/web/superadmin.php
| (beserta semua berkas yang di-require-nya) oleh tools/gabung_route.php.
| Penanda "MULAI/SELESAI" menunjukkan asal tiap potongan. Urutan = urutan require lama (penting untuk pencocokan rute).
*/

use App\Http\Controllers\SuperAdmin\AdminController;
use App\Http\Controllers\SuperAdmin\AnnouncementController;
use App\Http\Controllers\SuperAdmin\AppCatalogController;
use App\Http\Controllers\SuperAdmin\AuditController;
use App\Http\Controllers\SuperAdmin\AuthController;
use App\Http\Controllers\SuperAdmin\BrandingController;
use App\Http\Controllers\SuperAdmin\CompanyController;
use App\Http\Controllers\SuperAdmin\CompanyExportController;
use App\Http\Controllers\SuperAdmin\DashboardController as SuperAdminDashboardController;
use App\Http\Controllers\SuperAdmin\DataController;
use App\Http\Controllers\SuperAdmin\EmailController;
use App\Http\Controllers\SuperAdmin\FeatureFlagController;
use App\Http\Controllers\SuperAdmin\HealthController;
use App\Http\Controllers\SuperAdmin\IntegrationController;
use App\Http\Controllers\SuperAdmin\LandingController;
use App\Http\Controllers\SuperAdmin\PlanController;
use App\Http\Controllers\SuperAdmin\RbacTemplateController;
use App\Http\Controllers\SuperAdmin\RoleController;
use App\Http\Controllers\SuperAdmin\SecurityController as SuperAdminSecurityController;
use App\Http\Controllers\SuperAdmin\SubscriptionController as SuperAdminSubscriptionController;
use App\Http\Controllers\SuperAdmin\TemplateController;
use App\Http\Controllers\SuperAdmin\TwoFactorSetupController;
use App\Http\Controllers\SuperAdmin\UserController;
use App\Http\Controllers\Web\Account\SecurityController as AccountSecurityController;
use App\Http\Controllers\Web\Accounting\NumberingController;
use App\Http\Controllers\Web\Accounting\PaymentTermController;
use App\Http\Controllers\Web\Accounting\SimpleMasterController;
use App\Http\Controllers\Web\Alloc\AllocationDocumentController;
use App\Http\Controllers\Web\Approvals\ApprovalInboxController;
use App\Http\Controllers\Web\Auth\CompanyChooserController;
use App\Http\Controllers\Web\Auth\LoginController;
use App\Http\Controllers\Web\Auth\PasswordResetController;
use App\Http\Controllers\Web\Auth\RegisterController;
use App\Http\Controllers\Web\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Web\CashBank\BankAccountController;
use App\Http\Controllers\Web\CashBank\CashDocumentController;
use App\Http\Controllers\Web\CashBank\VirtualAccountController;
use App\Http\Controllers\Web\Company\CalendarController;
use App\Http\Controllers\Web\FixedAssets\AssetCategoryController;
use App\Http\Controllers\Web\FixedAssets\FixedAssetController;
use App\Http\Controllers\Web\Home\DashboardController as HomeDashboardController;
use App\Http\Controllers\Web\Hr\ContactController;
use App\Http\Controllers\Web\Hr\EmployeeController;
use App\Http\Controllers\Web\Hr\RecurringController;
use App\Http\Controllers\Web\Hr\SalaryComponentController;
use App\Http\Controllers\Web\Ledger\AccountController;
use App\Http\Controllers\Web\Ledger\BudgetController;
use App\Http\Controllers\Web\Ledger\BudgetDeadlineController;
use App\Http\Controllers\Web\Ledger\BudgetMonitorController;
use App\Http\Controllers\Web\Ledger\BudgetMonthlyController;
use App\Http\Controllers\Web\Ledger\BudgetPlanController;
use App\Http\Controllers\Web\Ledger\BudgetRecapController;
use App\Http\Controllers\Web\Ledger\BudgetRequestAttachmentController;
use App\Http\Controllers\Web\Ledger\BudgetRequestController;
use App\Http\Controllers\Web\Ledger\BudgetRequestExcelController;
use App\Http\Controllers\Web\Ledger\BudgetTransferController;
use App\Http\Controllers\Web\Ledger\FavoriteTransactionController;
use App\Http\Controllers\Web\Ledger\JournalController;
use App\Http\Controllers\Web\Platform\CompanyUserController;
use App\Http\Controllers\Web\Platform\InvitationAcceptController;
use App\Http\Controllers\Web\Platform\PreferencesController;
use App\Http\Controllers\Web\Platform\SubscriptionController as PlatformSubscriptionController;
use App\Http\Controllers\Web\Purchasing\SupplierController;
use App\Http\Controllers\Web\Registrasi\EmailVerificationController;
use App\Http\Controllers\Web\Registrasi\InvitationRegisterController;
use App\Http\Controllers\Web\Registrasi\JoinRegisterController;
use App\Http\Controllers\Web\Reports\AgingReportController;
use App\Http\Controllers\Web\Reports\AiAnalysisController;
use App\Http\Controllers\Web\Reports\FinancialReportController;
use App\Http\Controllers\Web\Reports\ReportExportController;
use App\Http\Controllers\Web\Reports\StockCardController;
use App\Http\Controllers\Web\Sales\CheckInController;
use App\Http\Controllers\Web\Sales\CommissionRuleController;
use App\Http\Controllers\Web\Sales\CustomerController;
use App\Http\Controllers\Web\Sales\EcommerceController;
use App\Http\Controllers\Web\Sales\SalesTargetController;
use App\Http\Controllers\Web\Settings\AppStoreController;
use App\Http\Controllers\Web\Settings\DivisionController;
use App\Http\Controllers\Web\Stock\StockDocumentController;
use App\Http\Controllers\Web\Stock\StockMasterController;
use App\Http\Controllers\Web\Tax\CtasController;
use App\Http\Controllers\Web\Tax\TaxAssetCategoryController;
use App\Http\Controllers\Web\Tax\TaxCodeController;
use App\Http\Controllers\Web\Tax\TaxInvoiceEmailController;
use App\Http\Controllers\Web\Trade\TradeDocumentController;
use App\Support\Web\AllocDocScreens;
use App\Support\Web\CashDocScreens;
use App\Support\Web\SimpleMasterScreens;
use App\Support\Web\StockDocScreens;
use App\Support\Web\StockMasterScreens;
use App\Support\Web\TradeDocScreens;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
| Seluruh antarmuka web adalah panel Blade di /panel/* (sesi). SPA lama (/app) sudah dihapus: alamat /app dan
| turunannya dialihkan ke /panel supaya tautan atau bookmark lama tetap bekerja. Data untuk aplikasi Flutter
| dan toko online tetap lewat API /api/v1.
*/

Route::get('/', \App\Http\Controllers\Web\LandingController::class)->name('landing');
Route::redirect('/app/{any?}', '/panel')->where('any', '.*');

// ▼ MULAI routes/web/panel.php
/*
|--------------------------------------------------------------------------
| Panel Web (Blade, sesi) -- /panel/*
|--------------------------------------------------------------------------
| Dimuat dari routes/web/index.php (grup middleware 'web'). SPA Kasira (/app) tidak disentuh.
| Middleware: web.auth (login sesi) -> company.web (perusahaan aktif dari sesi) -> feature.web:<fitur>,<aksi>.
*/
Route::prefix('panel')->name('web.')->group(function () {
    Route::get('masuk', [LoginController::class, 'create'])->name('login');
    Route::post('masuk', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
    // ▼ MULAI routes/web/panel/lupa-sandi.php
    /**
     * Batch 5: lupa dan reset kata sandi (tamu, tanpa login).
     * Di-require dari dalam grup Route::prefix('panel')->name('web.') di routes/web/panel.php,
     * sehingga URL /panel/lupa-sandi dan nama route web.password.*.
     */

    Route::get('lupa-sandi', [PasswordResetController::class, 'forgot'])->name('password.request');
    Route::post('lupa-sandi', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-sandi/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('reset-sandi', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');
    // ▲ SELESAI routes/web/panel/lupa-sandi.php
    // ▼ MULAI routes/web/panel/login-2fa.php
    /**
     * Batch 5b: tantangan kode 2FA saat login (tamu). Di-require dari grup Route::prefix('panel')->name('web.')
     * di routes/web/panel.php, TEPAT di bawah require lupa-sandi.php, di luar grup web.auth.
     */

    Route::get('masuk/verifikasi', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('masuk/verifikasi', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:10,1')->name('two-factor.verify');
    Route::post('masuk/verifikasi/batal', [TwoFactorChallengeController::class, 'cancel'])->name('two-factor.cancel');
    // ▲ SELESAI routes/web/panel/login-2fa.php
    // ▼ MULAI routes/web/panel/undangan-langganan.php
    /**
     * SA-13: halaman terima undangan dari email, dan halaman Langganan (pilih paket + bayar Midtrans).
     * Di-require dari dalam grup Route::prefix('panel')->name('web.') di routes/web/panel.php,
     * sehingga URL /panel/undangan/{token}, /panel/langganan, dan nama route web.invitation.*, web.subscription.*.
     */

    // Halaman undangan terbuka untuk tamu (Jalur C: tamu ditawari Masuk atau Buat akun). Bila registrasi.undangan_aktif
    // mati, controller mengarahkan tamu ke login seperti perilaku lama. Menerima undangan tetap wajib login.
    Route::get('undangan/{token}', [InvitationAcceptController::class, 'show'])->middleware('throttle:30,1')->name('invitation.show');
    Route::middleware(['web.auth', \App\Http\Middleware\Web\EnsureRegistrationApproved::class])->group(function () {
        Route::post('undangan/{token}', [InvitationAcceptController::class, 'accept'])->middleware('throttle:10,1')->name('invitation.accept');
    });

    // Langganan: butuh login dan perusahaan aktif di sesi. Melihat = semua anggota; membayar = Owner (dicek di controller).
    Route::middleware(['web.auth', 'company.web'])->group(function () {
        Route::get('langganan', [PlatformSubscriptionController::class, 'index'])->name('subscription.index');
        Route::post('langganan/bayar', [PlatformSubscriptionController::class, 'checkout'])->middleware('throttle:10,1')->name('subscription.checkout');
        Route::post('langganan/{id}/cek', [PlatformSubscriptionController::class, 'sync'])->whereNumber('id')->middleware('throttle:20,1')->name('subscription.sync');
        Route::get('langganan/{id}/bayar', [PlatformSubscriptionController::class, 'pay'])->whereNumber('id')->middleware('throttle:30,1')->name('subscription.pay');
    });
    // ▲ SELESAI routes/web/panel/undangan-langganan.php
    // ▼ MULAI routes/web/panel/daftar.php — pendaftaran mandiri (TAMU, di luar web.auth)
    /**
     * Pendaftaran mandiri. Di-require dari dalam grup Route::prefix('panel')->name('web.') di routes/web/panel.php,
     * sehingga URL /panel/daftar dan nama route web.register, web.register.store.
     */

    Route::get('daftar', [RegisterController::class, 'create'])->name('register');
    Route::post('daftar', [RegisterController::class, 'store'])->middleware('throttle:6,10')->name('register.store'); // 6 percobaan / 10 menit / IP
    // ▲ SELESAI routes/web/panel/daftar.php
    // ▼ MULAI routes/web/panel/registrasi.php — bergabung ke perusahaan yang sudah ada (Jalur B/C, TAMU)
    /**
     * Registrasi ke perusahaan yang sudah ada (Jalur B: daftar mandiri dengan kode; Jalur C: daftar lewat undangan).
     * Di-require dari grup Route::prefix('panel')->name('web.') di routes/web/panel.php (TAMU, di luar web.auth).
     * Feature flag dicek di controller (config registrasi.*), BUKAN di sini, agar aman untuk route:cache.
     */

    // Jalur B
    Route::get('daftar/bergabung', [JoinRegisterController::class, 'create'])->name('register.join');
    Route::post('daftar/bergabung', [JoinRegisterController::class, 'store'])->middleware('throttle:registrasi-bergabung')->name('register.join.store');
    Route::get('daftar/periksa-email', [JoinRegisterController::class, 'done'])->name('registrasi.done');

    // Verifikasi email Jalur B (tautan bertanda tangan, tanpa login)
    Route::get('daftar/verifikasi/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->whereNumber('id')->middleware(['signed', 'throttle:20,1'])->name('registrasi.verify');
    Route::get('daftar/verifikasi-ulang', [EmailVerificationController::class, 'resendForm'])->name('registrasi.resend');
    Route::post('daftar/verifikasi-ulang', [EmailVerificationController::class, 'resend'])->middleware('throttle:verifikasi-ulang')->name('registrasi.resend.store');

    // Jalur C
    Route::get('undangan/{token}/daftar', [InvitationRegisterController::class, 'create'])->middleware('throttle:30,1')->name('invitation.register');
    Route::post('undangan/{token}/daftar', [InvitationRegisterController::class, 'store'])->middleware('throttle:registrasi-bergabung')->name('invitation.register.store');
    // ▲ SELESAI routes/web/panel/registrasi.php

    Route::middleware(['web.auth', \App\Http\Middleware\Web\EnsureRegistrationApproved::class])->group(function () {
        Route::post('keluar', [LoginController::class, 'destroy'])->name('logout');
        Route::get('perusahaan', [CompanyChooserController::class, 'index'])->name('company.choose');
        Route::post('perusahaan', [CompanyChooserController::class, 'select'])->name('company.select');

        Route::middleware('company.web')->group(function () {
            Route::get('/', HomeDashboardController::class)->name('dashboard');

            Route::prefix('akuntansi/syarat-pembayaran')->name('accounting.payment-terms.')->group(function () {
                Route::get('/', [PaymentTermController::class, 'index'])->middleware('feature.web:syarat_pembayaran,view')->name('index');
                Route::get('baru', [PaymentTermController::class, 'create'])->middleware('feature.web:syarat_pembayaran,create')->name('create');
                Route::post('/', [PaymentTermController::class, 'store'])->middleware('feature.web:syarat_pembayaran,create')->name('store');
                Route::get('{id}/ubah', [PaymentTermController::class, 'edit'])->whereNumber('id')->middleware('feature.web:syarat_pembayaran,update')->name('edit');
                Route::put('{id}', [PaymentTermController::class, 'update'])->whereNumber('id')->middleware('feature.web:syarat_pembayaran,update')->name('update');
                Route::delete('{id}', [PaymentTermController::class, 'destroy'])->whereNumber('id')->middleware('feature.web:syarat_pembayaran,delete')->name('destroy');
            });

            Route::prefix('penjualan/pelanggan')->name('sales.customers.')->group(function () {
                Route::get('/', [CustomerController::class, 'index'])->middleware('feature.web:pelanggan,view')->name('index');
                Route::get('baru', [CustomerController::class, 'create'])->middleware('feature.web:pelanggan,create')->name('create');
                Route::post('/', [CustomerController::class, 'store'])->middleware('feature.web:pelanggan,create')->name('store');
                Route::get('{id}/ubah', [CustomerController::class, 'edit'])->whereNumber('id')->middleware('feature.web:pelanggan,update')->name('edit');
                Route::put('{id}', [CustomerController::class, 'update'])->whereNumber('id')->middleware('feature.web:pelanggan,update')->name('update');
            });

            Route::prefix('pembelian/pemasok')->name('purchasing.suppliers.')->group(function () {
                Route::get('/', [SupplierController::class, 'index'])->middleware('feature.web:pemasok,view')->name('index');
                Route::get('baru', [SupplierController::class, 'create'])->middleware('feature.web:pemasok,create')->name('create');
                Route::post('/', [SupplierController::class, 'store'])->middleware('feature.web:pemasok,create')->name('store');
                Route::get('{id}/ubah', [SupplierController::class, 'edit'])->whereNumber('id')->middleware('feature.web:pemasok,update')->name('edit');
                Route::put('{id}', [SupplierController::class, 'update'])->whereNumber('id')->middleware('feature.web:pemasok,update')->name('update');
            });

            Route::prefix('pajak/kode-pajak')->name('tax.codes.')->group(function () {
                Route::get('/', [TaxCodeController::class, 'index'])->middleware('feature.web:pajak,view')->name('index');
                Route::get('baru', [TaxCodeController::class, 'create'])->middleware('feature.web:pajak,create')->name('create');
                Route::post('/', [TaxCodeController::class, 'store'])->middleware('feature.web:pajak,create')->name('store');
                Route::get('{id}/ubah', [TaxCodeController::class, 'edit'])->whereNumber('id')->middleware('feature.web:pajak,update')->name('edit');
                Route::put('{id}', [TaxCodeController::class, 'update'])->whereNumber('id')->middleware('feature.web:pajak,update')->name('update');
                Route::delete('{id}', [TaxCodeController::class, 'destroy'])->whereNumber('id')->middleware('feature.web:pajak,delete')->name('destroy');
            });

            Route::prefix('buku-besar/akun')->name('ledger.accounts.')->group(function () {
                Route::get('/', [AccountController::class, 'index'])->middleware('feature.web:akun_perkiraan,view')->name('index');
                Route::get('baru', [AccountController::class, 'create'])->middleware('feature.web:akun_perkiraan,create')->name('create');
                Route::post('/', [AccountController::class, 'store'])->middleware('feature.web:akun_perkiraan,create')->name('store');
                Route::get('{id}/ubah', [AccountController::class, 'edit'])->whereNumber('id')->middleware('feature.web:akun_perkiraan,update')->name('edit');
                Route::put('{id}', [AccountController::class, 'update'])->whereNumber('id')->middleware('feature.web:akun_perkiraan,update')->name('update');
                Route::delete('{id}', [AccountController::class, 'destroy'])->whereNumber('id')->middleware('feature.web:akun_perkiraan,delete')->name('destroy');
            });

            Route::prefix('kas-bank/rekening')->name('cashbank.accounts.')->group(function () {
                Route::get('/', [BankAccountController::class, 'index'])->middleware('feature.web:akun_perkiraan,view')->name('index');
                Route::get('baru', [BankAccountController::class, 'create'])->middleware('feature.web:akun_perkiraan,create')->name('create');
                Route::post('/', [BankAccountController::class, 'store'])->middleware('feature.web:akun_perkiraan,create')->name('store');
                Route::get('{id}/ubah', [BankAccountController::class, 'edit'])->whereNumber('id')->middleware('feature.web:akun_perkiraan,update')->name('edit');
                Route::put('{id}', [BankAccountController::class, 'update'])->whereNumber('id')->middleware('feature.web:akun_perkiraan,update')->name('update');
                Route::delete('{id}', [BankAccountController::class, 'destroy'])->whereNumber('id')->middleware('feature.web:akun_perkiraan,delete')->name('destroy');
            });

            Route::prefix('perusahaan/kontak')->name('hr.contacts.')->group(function () {
                Route::get('/', [ContactController::class, 'index'])->middleware('feature.web:kontak,view')->name('index');
                Route::get('baru', [ContactController::class, 'create'])->middleware('feature.web:kontak,create')->name('create');
                Route::post('/', [ContactController::class, 'store'])->middleware('feature.web:kontak,create')->name('store');
                Route::get('{id}/ubah', [ContactController::class, 'edit'])->whereNumber('id')->middleware('feature.web:kontak,update')->name('edit');
                Route::put('{id}', [ContactController::class, 'update'])->whereNumber('id')->middleware('feature.web:kontak,update')->name('update');
            });

            Route::prefix('perusahaan/karyawan')->name('hr.employees.')->group(function () {
                Route::get('/', [EmployeeController::class, 'index'])->middleware('feature.web:karyawan,view')->name('index');
                Route::get('baru', [EmployeeController::class, 'create'])->middleware('feature.web:karyawan,create')->name('create');
                Route::post('/', [EmployeeController::class, 'store'])->middleware('feature.web:karyawan,create')->name('store');
                Route::get('{id}/ubah', [EmployeeController::class, 'edit'])->whereNumber('id')->middleware('feature.web:karyawan,update')->name('edit');
                Route::put('{id}', [EmployeeController::class, 'update'])->whereNumber('id')->middleware('feature.web:karyawan,update')->name('update');
                Route::delete('{id}', [EmployeeController::class, 'destroy'])->whereNumber('id')->middleware('feature.web:karyawan,delete')->name('destroy');
            });

            Route::prefix('perusahaan/gaji-tunjangan')->name('hr.salary-components.')->group(function () {
                Route::get('/', [SalaryComponentController::class, 'index'])->middleware('feature.web:gaji_tunjangan,view')->name('index');
                Route::get('baru', [SalaryComponentController::class, 'create'])->middleware('feature.web:gaji_tunjangan,create')->name('create');
                Route::post('/', [SalaryComponentController::class, 'store'])->middleware('feature.web:gaji_tunjangan,create')->name('store');
                Route::get('{id}/ubah', [SalaryComponentController::class, 'edit'])->whereNumber('id')->middleware('feature.web:gaji_tunjangan,update')->name('edit');
                Route::put('{id}', [SalaryComponentController::class, 'update'])->whereNumber('id')->middleware('feature.web:gaji_tunjangan,update')->name('update');
                Route::delete('{id}', [SalaryComponentController::class, 'destroy'])->whereNumber('id')->middleware('feature.web:gaji_tunjangan,delete')->name('destroy');
            });

            // Batch master 2: Aset Tetap, Kategori Aset, Komisi, Target, Transaksi Berulang, Penomoran, Pengguna.

            Route::prefix('aset-tetap/kategori')->name('fixed-assets.categories.')->group(function () {
                Route::get('/', [AssetCategoryController::class, 'index'])->middleware('feature.web:kategori_aset,view')->name('index');
                Route::get('baru', [AssetCategoryController::class, 'create'])->middleware('feature.web:kategori_aset,create')->name('create');
                Route::post('/', [AssetCategoryController::class, 'store'])->middleware('feature.web:kategori_aset,create')->name('store');
                Route::get('{id}/ubah', [AssetCategoryController::class, 'edit'])->whereNumber('id')->middleware('feature.web:kategori_aset,update')->name('edit');
                Route::put('{id}', [AssetCategoryController::class, 'update'])->whereNumber('id')->middleware('feature.web:kategori_aset,update')->name('update');
                Route::delete('{id}', [AssetCategoryController::class, 'destroy'])->whereNumber('id')->middleware('feature.web:kategori_aset,delete')->name('destroy');
            });

            Route::prefix('aset-tetap/aset')->name('fixed-assets.assets.')->group(function () {
                Route::get('/', [FixedAssetController::class, 'index'])->middleware('feature.web:aset_tetap,view')->name('index');
                Route::get('baru', [FixedAssetController::class, 'create'])->middleware('feature.web:aset_tetap,create')->name('create');
                Route::post('/', [FixedAssetController::class, 'store'])->middleware('feature.web:aset_tetap,create')->name('store');
                Route::get('{id}/ubah', [FixedAssetController::class, 'edit'])->whereNumber('id')->middleware('feature.web:aset_tetap,update')->name('edit');
                Route::put('{id}', [FixedAssetController::class, 'update'])->whereNumber('id')->middleware('feature.web:aset_tetap,update')->name('update');
                Route::delete('{id}', [FixedAssetController::class, 'destroy'])->whereNumber('id')->middleware('feature.web:aset_tetap,delete')->name('destroy');
            });

            // Proses Akhir Bulan + Tutup Tahun Buku: lihat = proses_akhir_bulan; tutup = hak khusus tutup_periode; buka kembali tahun = buka_kunci_periode.
            Route::prefix('akuntansi/akhir-bulan')->name('close.')->group(function () {
                $c = \App\Http\Controllers\Web\Accounting\PeriodCloseController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:proses_akhir_bulan,view')->name('index');
                Route::get('periode/{id}', [$c, 'period'])->whereNumber('id')->middleware('feature.web:proses_akhir_bulan,view')->name('period');
                Route::post('periode/{id}/tutup', [$c, 'close'])->whereNumber('id')->middleware('feature.web:khusus,tutup_periode')->name('close');
                Route::get('tahun/{id}', [$c, 'year'])->whereNumber('id')->middleware('feature.web:proses_akhir_bulan,view')->name('year');
                Route::post('tahun/{id}/tutup', [$c, 'closeYear'])->whereNumber('id')->middleware('feature.web:khusus,tutup_periode')->name('year.close');
                Route::post('tahun/{id}/buka-kembali', [$c, 'reopenYear'])->whereNumber('id')->middleware('feature.web:khusus,buka_kunci_periode')->name('year.reopen');
            });

            // SmartLink e-Payment (Midtrans): lihat daftar = penerimaan_penjualan, simpan konfigurasi = atur_integrasi (dicek juga di controller).
            Route::prefix('kas-bank/e-payment')->name('cashbank.epayment.')->group(function () {
                $c = \App\Http\Controllers\Web\CashBank\EPaymentController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:penerimaan_penjualan,view')->name('index');
                Route::put('/', [$c, 'saveConfig'])->middleware('feature.web:khusus,atur_integrasi')->name('config');
                Route::post('{id}/sinkron', [$c, 'sync'])->whereNumber('id')->middleware('feature.web:penerimaan_penjualan,create')->name('sync');
            });

            // Rekening Koran (wizard impor CSV) dan Rekonsiliasi Bank: hak fitur rekening_koran dan rekonsiliasi_bank, sama dengan API.
            Route::prefix('kas-bank/rekening-koran')->name('cashbank.statements.')->group(function () {
                $c = \App\Http\Controllers\Web\CashBank\BankStatementController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:rekening_koran,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:rekening_koran,create')->name('create');
                Route::post('baru', [$c, 'read'])->middleware('feature.web:rekening_koran,create')->name('read');
                Route::get('petakan', [$c, 'map'])->middleware('feature.web:rekening_koran,create')->name('map');
                Route::post('petakan', [$c, 'store'])->middleware('feature.web:rekening_koran,create')->name('store');
                Route::get('{id}', [$c, 'show'])->whereNumber('id')->middleware('feature.web:rekening_koran,view')->name('show');
                Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware('feature.web:rekening_koran,delete')->name('destroy');
            });
            Route::prefix('kas-bank/rekonsiliasi')->name('cashbank.recon.')->group(function () {
                $c = \App\Http\Controllers\Web\CashBank\BankReconciliationController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:rekonsiliasi_bank,view')->name('index');
                Route::post('/', [$c, 'store'])->middleware('feature.web:rekonsiliasi_bank,create')->name('store');
                Route::get('{id}', [$c, 'show'])->whereNumber('id')->middleware('feature.web:rekonsiliasi_bank,view')->name('show');
                Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware('feature.web:rekonsiliasi_bank,delete')->name('destroy');
                Route::post('{id}/otomatis', [$c, 'autoMatch'])->whereNumber('id')->middleware('feature.web:rekonsiliasi_bank,update')->name('auto');
                Route::post('{id}/cocok', [$c, 'match'])->whereNumber('id')->middleware('feature.web:rekonsiliasi_bank,update')->name('match');
                Route::delete('{id}/cocok/{itemId}', [$c, 'unmatch'])->whereNumber('id')->whereNumber('itemId')->middleware('feature.web:rekonsiliasi_bank,update')->name('unmatch');
                Route::post('{id}/transaksi', [$c, 'transaction'])->whereNumber('id')->middleware('feature.web:rekonsiliasi_bank,create')->name('transaction');
                Route::post('{id}/selesai', [$c, 'complete'])->whereNumber('id')->middleware('feature.web:rekonsiliasi_bank,update')->name('complete');
                Route::post('{id}/buka-kembali', [$c, 'reopen'])->whereNumber('id')->middleware('feature.web:rekonsiliasi_bank,update')->name('reopen');
            });

            // Dokumen Aset Tetap (Perubahan, Disposisi): draf + pratinjau + Posting/Void; satu controller, konfigurasi di AssetDocScreens.
            foreach (\App\Support\Web\AssetDocScreens::all() as $doc => $screen) {
                Route::prefix($screen['prefix'])->name("fa-docs.{$doc}.")->group(function () use ($screen, $doc) {
                    $c = \App\Http\Controllers\Web\FixedAssets\AssetDocumentController::class;
                    $f = $screen['fitur'];
                    Route::get('/', [$c, 'index'])->defaults('doc', $doc)->middleware("feature.web:{$f},view")->name('index');
                    Route::get('baru', [$c, 'create'])->defaults('doc', $doc)->middleware("feature.web:{$f},create")->name('create');
                    Route::get('pratinjau', [$c, 'preview'])->defaults('doc', $doc)->middleware("feature.web:{$f},view")->name('preview');
                    Route::post('/', [$c, 'store'])->defaults('doc', $doc)->middleware("feature.web:{$f},create")->name('store');
                    Route::get('{id}', [$c, 'show'])->whereNumber('id')->defaults('doc', $doc)->middleware("feature.web:{$f},view")->name('show');
                    Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->defaults('doc', $doc)->middleware("feature.web:{$f},update")->name('edit');
                    Route::put('{id}', [$c, 'update'])->whereNumber('id')->defaults('doc', $doc)->middleware("feature.web:{$f},update")->name('update');
                    Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->defaults('doc', $doc)->middleware("feature.web:{$f},delete")->name('destroy');
                    Route::post('{id}/posting', [$c, 'post'])->whereNumber('id')->defaults('doc', $doc)->middleware("feature.web:{$f},view")->name('post');
                    Route::post('{id}/void', [$c, 'void'])->whereNumber('id')->defaults('doc', $doc)->middleware("feature.web:{$f},view")->name('void');
                });
            }

            // Pindah Aset (form + riwayat) dan Lokasi Aset (pohon): hak fitur pindah_aset, sama dengan API.
            Route::prefix('aset-tetap/pindah')->name('fixed-assets.transfers.')->group(function () {
                $c = \App\Http\Controllers\Web\FixedAssets\AssetTransferController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:pindah_aset,view')->name('index');
                Route::post('/', [$c, 'store'])->middleware('feature.web:pindah_aset,create')->name('store');
            });
            Route::prefix('aset-tetap/lokasi')->name('fixed-assets.locations.')->group(function () {
                $c = \App\Http\Controllers\Web\FixedAssets\AssetLocationController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:pindah_aset,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:pindah_aset,create')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:pindah_aset,create')->name('store');
                Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware('feature.web:pindah_aset,update')->name('edit');
                Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware('feature.web:pindah_aset,update')->name('update');
                Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware('feature.web:pindah_aset,delete')->name('destroy');
            });

            Route::prefix('penjualan/komisi')->name('sales.commission-rules.')->group(function () {
                Route::get('/', [CommissionRuleController::class, 'index'])->middleware('feature.web:komisi_penjual,view')->name('index');
                Route::get('baru', [CommissionRuleController::class, 'create'])->middleware('feature.web:komisi_penjual,create')->name('create');
                Route::post('/', [CommissionRuleController::class, 'store'])->middleware('feature.web:komisi_penjual,create')->name('store');
                Route::get('{id}/ubah', [CommissionRuleController::class, 'edit'])->whereNumber('id')->middleware('feature.web:komisi_penjual,update')->name('edit');
                Route::put('{id}', [CommissionRuleController::class, 'update'])->whereNumber('id')->middleware('feature.web:komisi_penjual,update')->name('update');
                Route::delete('{id}', [CommissionRuleController::class, 'destroy'])->whereNumber('id')->middleware('feature.web:komisi_penjual,delete')->name('destroy');
            });

            Route::prefix('penjualan/target')->name('sales.sales-targets.')->group(function () {
                Route::get('/', [SalesTargetController::class, 'index'])->middleware('feature.web:target_penjualan,view')->name('index');
                Route::get('baru', [SalesTargetController::class, 'create'])->middleware('feature.web:target_penjualan,create')->name('create');
                Route::post('/', [SalesTargetController::class, 'store'])->middleware('feature.web:target_penjualan,create')->name('store');
                Route::get('{id}/ubah', [SalesTargetController::class, 'edit'])->whereNumber('id')->middleware('feature.web:target_penjualan,update')->name('edit');
                Route::put('{id}', [SalesTargetController::class, 'update'])->whereNumber('id')->middleware('feature.web:target_penjualan,update')->name('update');
                Route::delete('{id}', [SalesTargetController::class, 'destroy'])->whereNumber('id')->middleware('feature.web:target_penjualan,delete')->name('destroy');
            });

            Route::prefix('perusahaan/transaksi-berulang')->name('hr.recurring.')->group(function () {
                Route::get('/', [RecurringController::class, 'index'])->middleware('feature.web:transaksi_berulang,view')->name('index');
                Route::get('baru', [RecurringController::class, 'create'])->middleware('feature.web:transaksi_berulang,create')->name('create');
                Route::post('/', [RecurringController::class, 'store'])->middleware('feature.web:transaksi_berulang,create')->name('store');
                Route::get('{id}/ubah', [RecurringController::class, 'edit'])->whereNumber('id')->middleware('feature.web:transaksi_berulang,update')->name('edit');
                Route::put('{id}', [RecurringController::class, 'update'])->whereNumber('id')->middleware('feature.web:transaksi_berulang,update')->name('update');
                Route::delete('{id}', [RecurringController::class, 'destroy'])->whereNumber('id')->middleware('feature.web:transaksi_berulang,delete')->name('destroy');
            });

            Route::prefix('akuntansi/penomoran')->name('accounting.numbering.')->group(function () {
                Route::get('/', [NumberingController::class, 'index'])->middleware('feature.web:penomoran,view')->name('index');
                Route::get('{docType}/ubah', [NumberingController::class, 'edit'])->where('docType', '[a-z_]+')->middleware('feature.web:penomoran,update')->name('edit');
                Route::put('{docType}', [NumberingController::class, 'update'])->where('docType', '[a-z_]+')->middleware('feature.web:penomoran,update')->name('update');
            });

            Route::prefix('pengaturan/pengguna')->name('settings.users.')->group(function () {
                Route::get('/', [CompanyUserController::class, 'index'])->middleware('feature.web:pengguna,view')->name('index');
                Route::post('undangan', [CompanyUserController::class, 'invite'])->middleware('feature.web:khusus,kelola_pengguna')->name('invite');
                Route::delete('undangan/{id}', [CompanyUserController::class, 'revokeInvitation'])->whereNumber('id')->middleware('feature.web:khusus,kelola_pengguna')->name('invitations.destroy');
                Route::put('{id}/role', [CompanyUserController::class, 'changeRole'])->whereNumber('id')->middleware('feature.web:khusus,kelola_pengguna')->name('role');
                Route::put('{id}/status', [CompanyUserController::class, 'setStatus'])->whereNumber('id')->middleware('feature.web:khusus,kelola_pengguna')->name('status');

                // Registrasi: persetujuan pendaftar + pengaturan kode perusahaan (Owner/Admin; aturan Owner-only di service)
                Route::prefix('persetujuan')->name('approvals.')->middleware('feature.web:khusus,kelola_pengguna')->group(function () {
                    $c = \App\Http\Controllers\Web\Platform\RegistrationApprovalController::class;
                    Route::get('/', [$c, 'index'])->name('index');
                    Route::post('{id}/setujui', [$c, 'approve'])->whereNumber('id')->middleware('throttle:30,1')->name('approve');
                    Route::post('{id}/tolak', [$c, 'reject'])->whereNumber('id')->middleware('throttle:30,1')->name('reject');
                    Route::post('kode/baru', [$c, 'regenerate'])->middleware('throttle:10,1')->name('regenerate');
                    Route::put('daftar-mandiri', [$c, 'toggle'])->middleware('throttle:10,1')->name('toggle');
                });
            });

            // Pencatatan Gaji (header-baris karyawan): Draft -> Posting -> Void.
            Route::prefix('buku-besar/gaji')->name('hr.payroll.')->group(function () {
                $c = \App\Http\Controllers\Web\Hr\PayrollRunController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:pencatatan_gaji,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:pencatatan_gaji,create')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:pencatatan_gaji,create')->name('store');
                Route::get('{id}', [$c, 'show'])->whereNumber('id')->middleware('feature.web:pencatatan_gaji,view')->name('show');
                Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware('feature.web:pencatatan_gaji,update')->name('edit');
                Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware('feature.web:pencatatan_gaji,update')->name('update');
                Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware('feature.web:pencatatan_gaji,delete')->name('destroy');
                Route::post('{id}/posting', [$c, 'post'])->whereNumber('id')->middleware('feature.web:pencatatan_gaji,view')->name('post');
                Route::post('{id}/void', [$c, 'void'])->whereNumber('id')->middleware('feature.web:pencatatan_gaji,view')->name('void');
            });

            // Akses Grup: lihat = fitur akses_grup; tambah/ubah/hapus = hak khusus kelola_pengguna.
            Route::prefix('pengaturan/akses-grup')->name('settings.access-groups.')->group(function () {
                $c = \App\Http\Controllers\Web\Platform\AccessGroupController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:akses_grup,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:khusus,kelola_pengguna')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:khusus,kelola_pengguna')->name('store');
                Route::get('{id}', [$c, 'edit'])->whereNumber('id')->middleware('feature.web:akses_grup,view')->name('edit');
                Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware('feature.web:khusus,kelola_pengguna')->name('update');
                Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware('feature.web:khusus,kelola_pengguna')->name('destroy');
            });

            // Master stok (satuan, merek, kategori, gudang, barang): satu controller, jenis lewat default 'res'.
            foreach (StockMasterScreens::all() as $res => $screen) {
                $fitur = \App\Services\Stock\Masters\StockMasterService::RESOURCES[$res][2];
                Route::prefix("persediaan/{$screen['slug']}")->name("stock.{$res}.")->group(function () use ($res, $fitur) {
                    Route::get('/', [StockMasterController::class, 'index'])->defaults('res', $res)->middleware("feature.web:{$fitur},view")->name('index');
                    Route::get('baru', [StockMasterController::class, 'create'])->defaults('res', $res)->middleware("feature.web:{$fitur},create")->name('create');
                    Route::post('/', [StockMasterController::class, 'store'])->defaults('res', $res)->middleware("feature.web:{$fitur},create")->name('store');
                    Route::get('{id}/ubah', [StockMasterController::class, 'edit'])->defaults('res', $res)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('edit');
                    Route::put('{id}', [StockMasterController::class, 'update'])->defaults('res', $res)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('update');
                    Route::delete('{id}', [StockMasterController::class, 'destroy'])->defaults('res', $res)->whereNumber('id')->middleware("feature.web:{$fitur},delete")->name('destroy');
                });
            }

            Route::prefix('pengaturan/preferensi')->name('settings.preferences.')->group(function () {
                Route::get('/', [PreferencesController::class, 'edit'])->middleware('feature.web:preferensi,view')->name('edit');
                Route::put('/', [PreferencesController::class, 'update'])->middleware('feature.web:khusus,ubah_preferensi')->name('update');
                Route::put('akun-default', [PreferencesController::class, 'updateSystemAccounts'])->middleware('feature.web:khusus,ubah_preferensi')->name('system-accounts.update');
                Route::post('akun-default/{key}/buat', [PreferencesController::class, 'createStandardAccount'])->middleware('feature.web:khusus,ubah_preferensi')->name('system-accounts.create');
            });

            // Master sederhana (Pengiriman, FOB, Kategori Pelanggan/Penjualan/Pemasok): satu controller, jenis lewat default 'res'.
            foreach (SimpleMasterScreens::all() as $res => $screen) {
                $fitur = \App\Services\Accounting\Masters\SimpleMasterService::RESOURCES[$res][2];
                Route::prefix($screen['prefix'])->name("masters.{$res}.")->group(function () use ($res, $fitur) {
                    Route::get('/', [SimpleMasterController::class, 'index'])->defaults('res', $res)->middleware("feature.web:{$fitur},view")->name('index');
                    Route::get('baru', [SimpleMasterController::class, 'create'])->defaults('res', $res)->middleware("feature.web:{$fitur},create")->name('create');
                    Route::post('/', [SimpleMasterController::class, 'store'])->defaults('res', $res)->middleware("feature.web:{$fitur},create")->name('store');
                    Route::get('{id}/ubah', [SimpleMasterController::class, 'edit'])->defaults('res', $res)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('edit');
                    Route::put('{id}', [SimpleMasterController::class, 'update'])->defaults('res', $res)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('update');
                    Route::delete('{id}', [SimpleMasterController::class, 'destroy'])->defaults('res', $res)->whereNumber('id')->middleware("feature.web:{$fitur},delete")->name('destroy');
                });
            }

            // Batch dokumen 1 (header-baris): Penerimaan, Pembayaran, Pencatatan Beban, Transfer Bank (satu controller, jenis lewat default 'doc').
            foreach (CashDocScreens::all() as $doc => $screen) {
                $fitur = $screen['fitur'];
                Route::prefix($screen['prefix'])->name("docs.{$doc}.")->group(function () use ($doc, $fitur) {
                    Route::get('/', [CashDocumentController::class, 'index'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},view")->name('index');
                    Route::get('baru', [CashDocumentController::class, 'create'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},create")->name('create');
                    Route::post('/', [CashDocumentController::class, 'store'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},create")->name('store');
                    Route::get('{id}', [CashDocumentController::class, 'show'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('show');
                    Route::get('{id}/ubah', [CashDocumentController::class, 'edit'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('edit');
                    Route::put('{id}', [CashDocumentController::class, 'update'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('update');
                    Route::delete('{id}', [CashDocumentController::class, 'destroy'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},delete")->name('destroy');
                    // Posting/Void: hak 'post'/'void' (termasuk "hanya miliknya") dicek orkestrator per dokumen, sama seperti API.
                    Route::post('{id}/posting', [CashDocumentController::class, 'post'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('post');
                    Route::post('{id}/void', [CashDocumentController::class, 'void'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('void');
                });
            }

            // Batch dokumen 2 (Penjualan & Pembelian): Penawaran, Pesanan, Pengiriman, Faktur, Retur, Penerimaan Barang (satu controller, jenis lewat default 'doc').
            // Alur 'open' (Penawaran, Pesanan): Draft -> Open -> Tutup/Batal. Alur 'post' (Faktur, Pengiriman, Retur, Penerimaan Barang): Draft -> Posting -> Void.
            foreach (TradeDocScreens::all() as $doc => $screen) {
                $fitur = $screen['fitur'];
                $flow = $screen['flow'];
                Route::prefix($screen['prefix'])->name("trade.{$doc}.")->group(function () use ($doc, $fitur, $flow) {
                    Route::get('/', [TradeDocumentController::class, 'index'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},view")->name('index');
                    Route::get('baru', [TradeDocumentController::class, 'create'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},create")->name('create');
                    Route::post('/', [TradeDocumentController::class, 'store'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},create")->name('store');
                    Route::get('{id}', [TradeDocumentController::class, 'show'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('show');
                    Route::get('{id}/ubah', [TradeDocumentController::class, 'edit'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('edit');
                    Route::put('{id}', [TradeDocumentController::class, 'update'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('update');
                    Route::delete('{id}', [TradeDocumentController::class, 'destroy'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},delete")->name('destroy');

                    if ($flow === 'open') {
                        Route::post('{id}/open', [TradeDocumentController::class, 'open'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('open');
                        Route::post('{id}/tutup', [TradeDocumentController::class, 'close'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('close');
                        Route::post('{id}/batal', [TradeDocumentController::class, 'cancel'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('cancel');
                    } else {
                        // Posting/Void: hak 'post'/'void' (termasuk "hanya miliknya") dicek orkestrator per dokumen, sama seperti API.
                        Route::post('{id}/posting', [TradeDocumentController::class, 'post'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('post');
                        Route::post('{id}/void', [TradeDocumentController::class, 'void'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('void');
                    }
                    if ($doc === 'sales_quotation') {
                        Route::post('{id}/jadikan-pesanan', [TradeDocumentController::class, 'toOrder'])->defaults('doc', $doc)->whereNumber('id')->middleware('feature.web:pesanan_penjualan,create')->name('to-order');
                    }
                });
            }

            // batch3-preview: Pratinjau Jurnal + info bantu form (Tahap 7, P3). Hanya baca/simulasi; aturan bisnis tetap di orkestrator posting.
            foreach (TradeDocScreens::all() as $doc => $screen) {
                $fitur = $screen['fitur'];
                $flow = $screen['flow'];
                Route::prefix($screen['prefix'])->name("trade.{$doc}.")->group(function () use ($doc, $fitur, $flow) {
                    Route::get('info-form', [\App\Http\Controllers\Web\Trade\FormAssistController::class, 'info'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},view")->name('form-info');
                    if ($flow === 'post') {
                        Route::post('pratinjau-jurnal', [TradeDocumentController::class, 'previewJournal'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},view")->name('preview-journal');
                        Route::get('{id}/pratinjau-jurnal', [TradeDocumentController::class, 'previewSaved'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('preview-saved');
                    }
                });
            }
            foreach (StockDocScreens::all() as $doc => $screen) {
                if ($screen['flow'] !== 'post') {
                    continue;
                }
                $fitur = $screen['fitur'];
                Route::prefix($screen['prefix'])->name("stockdoc.{$doc}.")->group(function () use ($doc, $fitur) {
                    Route::post('pratinjau-jurnal', [StockDocumentController::class, 'previewJournal'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},view")->name('preview-journal');
                    Route::get('{id}/pratinjau-jurnal', [StockDocumentController::class, 'previewSaved'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('preview-saved');
                });
            }

            // Batch dokumen 3 (Persediaan + Perintah Pembayaran): satu controller, jenis lewat default 'doc'.
            // flow 'open': Draft -> Open -> Tutup/Batal/Eksekusi. flow 'post': Draft -> Posting -> Void. flow 'order': Perintah Stok Opname (langsung berjalan, bisa dibatalkan).
            foreach (StockDocScreens::all() as $doc => $screen) {
                $fitur = $screen['fitur'];
                $flow = $screen['flow'];
                $mode = $screen['mode'];
                $actions = $screen['actions'] ?? [];
                Route::prefix($screen['prefix'])->name("stockdoc.{$doc}.")->group(function () use ($doc, $fitur, $flow, $mode, $actions) {
                    $c = StockDocumentController::class;
                    Route::get('/', [$c, 'index'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},view")->name('index');
                    Route::get('baru', [$c, 'create'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},create")->name('create');
                    Route::post('/', [$c, 'store'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},create")->name('store');
                    Route::get('{id}', [$c, 'show'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('show');

                    if ($mode !== 'order') {
                        Route::get('{id}/ubah', [$c, 'edit'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('edit');
                        Route::put('{id}', [$c, 'update'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('update');
                        Route::delete('{id}', [$c, 'destroy'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},delete")->name('destroy');
                    }
                    if ($flow === 'open') {
                        Route::post('{id}/open', [$c, 'open'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('open');
                        if (in_array('close', $actions, true)) {
                            Route::post('{id}/tutup', [$c, 'close'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('close');
                        }
                        Route::post('{id}/batal', [$c, 'cancel'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('cancel');
                        if (in_array('execute', $actions, true)) {
                            // Eksekusi membuat Draft Pembayaran Pembelian: butuh hak ubah Perintah Pembayaran DAN hak buat Pembayaran Pembelian (sama seperti API).
                            Route::post('{id}/eksekusi', [$c, 'execute'])->defaults('doc', $doc)->whereNumber('id')->middleware(["feature.web:{$fitur},update", 'feature.web:pembayaran_pembelian,create'])->name('execute');
                        }
                    } elseif ($flow === 'order') {
                        Route::post('{id}/batal', [$c, 'cancel'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('cancel');
                    } else {
                        // Posting/Void: hak 'post'/'void' (termasuk "hanya miliknya") dicek orkestrator per dokumen, sama seperti API.
                        Route::post('{id}/posting', [$c, 'post'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('post');
                        Route::post('{id}/void', [$c, 'void'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('void');
                    }
                });
            }

            // Batch dokumen 4 (alokasi): Penerimaan Penjualan, Pembayaran Pembelian, Uang Muka Penjualan/Pembelian (satu controller, jenis lewat default 'doc').
            foreach (AllocDocScreens::all() as $doc => $screen) {
                $fitur = $screen['fitur'];
                Route::prefix($screen['prefix'])->name("alloc.{$doc}.")->group(function () use ($doc, $fitur) {
                    $c = AllocationDocumentController::class;
                    Route::get('/', [$c, 'index'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},view")->name('index');
                    Route::get('baru', [$c, 'create'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},create")->name('create');
                    Route::post('/', [$c, 'store'])->defaults('doc', $doc)->middleware("feature.web:{$fitur},create")->name('store');
                    Route::get('{id}', [$c, 'show'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('show');
                    Route::get('{id}/ubah', [$c, 'edit'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('edit');
                    Route::put('{id}', [$c, 'update'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('update');
                    Route::delete('{id}', [$c, 'destroy'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},delete")->name('destroy');
                    Route::post('{id}/posting', [$c, 'post'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('post');
                    Route::post('{id}/void', [$c, 'void'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature.web:{$fitur},view")->name('void');
                });
            }

            // Batch master 4: Harga Pemasok, Penyesuaian Harga/Diskon, Barang Stok Minimum.
            Route::prefix('pembelian/harga-pemasok')->name('purchasing.supplier-prices.')->group(function () {
                $c = \App\Http\Controllers\Web\Purchasing\SupplierPriceController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:harga_pemasok,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:harga_pemasok,create')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:harga_pemasok,create')->name('store');
                Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware('feature.web:harga_pemasok,update')->name('edit');
                Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware('feature.web:harga_pemasok,update')->name('update');
                Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware('feature.web:harga_pemasok,delete')->name('destroy');
            });
            Route::prefix('penjualan/penyesuaian-harga')->name('sales.price-adjustments.')->group(function () {
                $c = \App\Http\Controllers\Web\Sales\PriceAdjustmentController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:penyesuaian_harga_diskon,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:penyesuaian_harga_diskon,create')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:penyesuaian_harga_diskon,create')->name('store');
                Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware('feature.web:penyesuaian_harga_diskon,update')->name('edit');
                Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware('feature.web:penyesuaian_harga_diskon,update')->name('update');
                Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware('feature.web:penyesuaian_harga_diskon,delete')->name('destroy');
            });
            Route::prefix('persediaan/stok-minimum')->name('stock.min-stock.')->group(function () {
                $c = \App\Http\Controllers\Web\Stock\StockMinimumController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:barang_stok_minimum,view')->name('index');
                Route::post('/', [$c, 'set'])->middleware('feature.web:barang_stok_minimum,update')->name('set');
            });

            // Batch 15: Desain Cetakan (Pengaturan) dan Pemenuhan Pesanan (Persediaan, hanya baca).
            Route::prefix('pengaturan/desain-cetakan')->name('settings.print-templates.')->group(function () {
                $c = \App\Http\Controllers\Web\Settings\PrintTemplateController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:desain_cetakan,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:desain_cetakan,create')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:desain_cetakan,create')->name('store');
                Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware('feature.web:desain_cetakan,update')->name('edit');
                Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware('feature.web:desain_cetakan,update')->name('update');
                Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware('feature.web:desain_cetakan,delete')->name('destroy');
            });
            Route::get('persediaan/pemenuhan-pesanan', [\App\Http\Controllers\Web\Stock\OrderFulfillmentController::class, 'index'])
                ->middleware('feature.web:pemenuhan_pesanan,view')->name('stock.fulfillment.index');

            // Batch laporan (hanya baca): Daftar Laporan, Histori Akun, Histori Bank, Barang per Gudang, SPT PPN, Log Aktivitas (+ Jurnal).
            Route::prefix('laporan')->name('reports.')->group(function () {
                $c = \App\Http\Controllers\Web\Reports\ReportController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:daftar_laporan,view')->name('index');
                Route::get('histori-akun', [$c, 'accountHistory'])->middleware('feature.web:histori_akun,view')->name('account-history');
                Route::get('histori-bank', [$c, 'bankHistory'])->middleware('feature.web:histori_bank,view')->name('bank-history');
                Route::get('barang-per-gudang', [$c, 'stockPerWarehouse'])->middleware('feature.web:barang_per_gudang,view')->name('stock-per-warehouse');
                Route::get('aset-per-lokasi', [$c, 'assetsPerLocation'])->middleware('feature.web:aset_per_lokasi,view')->name('assets-per-location');
                Route::get('spt-ppn', [$c, 'vatReturn'])->middleware('feature.web:spt_ppn_ppnbm,view')->name('vat-return');
                Route::get('log-jurnal', [$c, 'journalLog'])->middleware('feature.web:log_aktivitas_jurnal,view')->name('journal-log');
                Route::get('log-aktivitas', [$c, 'activityLog'])->middleware('feature.web:khusus,lihat_log')->name('activity-log');
            });

            // Jurnal Umum: langsung Posted (tanpa Draft), void = jurnal pembalik.
            Route::prefix('buku-besar/jurnal-umum')->name('ledger.journals.')->group(function () {
                Route::get('/', [JournalController::class, 'index'])->middleware('feature.web:jurnal_umum,view')->name('index');
                Route::get('baru', [JournalController::class, 'create'])->middleware('feature.web:jurnal_umum,post')->name('create');
                Route::post('/', [JournalController::class, 'store'])->middleware('feature.web:jurnal_umum,post')->name('store');
                Route::get('{id}', [JournalController::class, 'show'])->whereNumber('id')->middleware('feature.web:jurnal_umum,view')->name('show');
                Route::post('{id}/void', [JournalController::class, 'void'])->whereNumber('id')->middleware('feature.web:jurnal_umum,void')->name('void');
            });

            Route::prefix('pengaturan/desain-cetakan')->name('settings.print-templates.')->group(function () {
                $c = \App\Http\Controllers\Web\Settings\PrintTemplateController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:desain_cetakan,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:desain_cetakan,create')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:desain_cetakan,create')->name('store');
                Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware('feature.web:desain_cetakan,update')->name('edit');
                Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware('feature.web:desain_cetakan,update')->name('update');
                Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware('feature.web:desain_cetakan,delete')->name('destroy');
            });
            Route::get('persediaan/pemenuhan-pesanan', [\App\Http\Controllers\Web\Stock\OrderFulfillmentController::class, 'index'])
                ->middleware('feature.web:pemenuhan_pesanan,view')->name('stock.fulfillment.index');

            // B17: anggaran, favorit, kategori aset pajak, email faktur pajak
            // ▼ MULAI routes/web/panel/anggaran-pajak.php
            /**
             * B17: Anggaran, Monitor Anggaran, Transfer Anggaran, Transaksi Favorit, Kategori Aset Tetap Pajak, Email Faktur Pajak.
             * Di-require dari dalam grup 'company.web' di routes/web/panel.php, jadi middleware dan awalan nama ikut.
             */

            $crud = function (string $prefix, string $name, string $controller, string $fitur) {
                Route::prefix($prefix)->name($name . '.')->group(function () use ($controller, $fitur) {
                    Route::get('/', [$controller, 'index'])->middleware("feature.web:{$fitur},view")->name('index');
                    Route::get('baru', [$controller, 'create'])->middleware("feature.web:{$fitur},create")->name('create');
                    Route::post('/', [$controller, 'store'])->middleware("feature.web:{$fitur},create")->name('store');
                    Route::get('{id}/ubah', [$controller, 'edit'])->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('edit');
                    Route::put('{id}', [$controller, 'update'])->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('update');
                    Route::delete('{id}', [$controller, 'destroy'])->whereNumber('id')->middleware("feature.web:{$fitur},delete")->name('destroy');
                });
            };

            $crud('buku-besar/anggaran', 'ledger.budgets', BudgetController::class, 'anggaran');
            $crud('perusahaan/transaksi-favorit', 'company.favorites', FavoriteTransactionController::class, 'transaksi_favorit');
            $crud('pajak/kategori-aset-tetap', 'tax.asset-categories', TaxAssetCategoryController::class, 'kategori_aset_tetap_pajak');

            Route::get('buku-besar/monitor-anggaran', [BudgetMonitorController::class, 'index'])->middleware('feature.web:monitor_anggaran,view')->name('ledger.budget-monitor');

            Route::prefix('buku-besar/transfer-anggaran')->name('ledger.budget-transfers.')->group(function () {
                $c = BudgetTransferController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:transfer_anggaran,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:transfer_anggaran,create')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:transfer_anggaran,create')->name('store');
                Route::post('{id}/batal', [$c, 'cancel'])->whereNumber('id')->middleware('feature.web:transfer_anggaran,delete')->name('cancel');
            });

            Route::prefix('pajak/email-faktur')->name('tax.invoice-emails.')->group(function () {
                $c = TaxInvoiceEmailController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:email_faktur_pajak,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:email_faktur_pajak,create')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:email_faktur_pajak,create')->name('store');
            });
            // ▲ SELESAI routes/web/panel/anggaran-pajak.php

            // B18: Virtual Account/QRIS, Check In, e-Commerce toko sendiri
            // ▼ MULAI routes/web/panel/smartlink-ecommerce.php
            /**
             * B18: SmartLink Virtual Account/QRIS, Check In, SmartLink e-Commerce (toko sendiri).
             * Di-require dari dalam grup 'company.web' di routes/web/panel.php.
             */

            Route::prefix('kas-bank/virtual-account')->name('cashbank.va.')->group(function () {
                $c = VirtualAccountController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:smartlink_virtual_account,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:smartlink_virtual_account,create')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:smartlink_virtual_account,create')->name('store');
                Route::get('{id}', [$c, 'show'])->whereNumber('id')->middleware('feature.web:smartlink_virtual_account,view')->name('show');
                Route::post('{id}/sinkron', [$c, 'sync'])->whereNumber('id')->middleware('feature.web:penerimaan_penjualan,create')->name('sync');
            });

            Route::prefix('penjualan/check-in')->name('sales.check-ins.')->group(function () {
                $c = CheckInController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:check_in,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:check_in,create')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:check_in,create')->name('store');
            });

            Route::prefix('penjualan/e-commerce')->name('sales.ecommerce.')->group(function () {
                $c = EcommerceController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:smartlink_e_commerce,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:smartlink_e_commerce,create')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:smartlink_e_commerce,create')->name('store');
                Route::get('impor', [$c, 'importForm'])->middleware('feature.web:smartlink_e_commerce,create')->name('import');
                Route::post('impor', [$c, 'import'])->middleware('feature.web:smartlink_e_commerce,create')->name('import.store');
                Route::post('{id}/kunci', [$c, 'rotate'])->whereNumber('id')->middleware('feature.web:smartlink_e_commerce,update')->name('rotate');
                Route::post('{id}/status', [$c, 'toggle'])->whereNumber('id')->middleware('feature.web:smartlink_e_commerce,update')->name('toggle');
            });
            // ▲ SELESAI routes/web/panel/smartlink-ecommerce.php

            // B20: Toko Aplikasi, e-Faktur Coretax, Analisa AI
            // ▼ MULAI routes/web/panel/coretax-analisa-ai.php
            /**
             * B20: Toko Aplikasi, e-Faktur Coretax, Analisa AI.
             * Di-require dari dalam grup 'company.web' di routes/web/panel.php.
             */

            Route::get('pengaturan/toko-aplikasi', [AppStoreController::class, 'index'])
                ->middleware('feature.web:accurate_store,view')->name('settings.app-store');

            Route::prefix('pajak/e-faktur-coretax')->name('tax.ctas.')->group(function () {
                $c = CtasController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:e_faktur_ctas,view')->name('index');
                Route::put('pengaturan', [$c, 'saveSettings'])->middleware('feature.web:e_faktur_ctas,update')->name('settings');
                Route::post('ekspor', [$c, 'export'])->middleware('feature.web:e_faktur_ctas,export')->name('export');
            });

            Route::prefix('laporan/analisa-ai')->name('reports.ai.')->group(function () {
                $c = AiAnalysisController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:analisa_ai,view')->name('index');
                Route::post('/', [$c, 'ask'])->middleware(['feature.web:analisa_ai,create', 'throttle:20,1'])->name('ask');
                Route::put('pengaturan', [$c, 'saveConfig'])->middleware('feature.web:analisa_ai,update')->name('config');
            });
            // ▲ SELESAI routes/web/panel/coretax-analisa-ai.php

            // B21 (Batch A): laporan keuangan, umur piutang/utang, kartu stok
            // ▼ MULAI routes/web/panel/laporan.php
            /**
             * B21 (Batch A): laporan keuangan dan operasional di panel Web (hanya baca).
             * Di-require dari dalam grup 'company.web' di routes/web/panel.php.
             * Hak mengikuti API: laporan_keuangan, umur_piutang, umur_utang, barang_per_gudang.
             */

            Route::prefix('laporan')->name('reports.')->group(function () {
                $fin = FinancialReportController::class;
                Route::get('neraca', [$fin, 'balanceSheet'])->middleware('feature.web:laporan_keuangan,view')->name('balance-sheet');
                Route::get('laba-rugi', [$fin, 'incomeStatement'])->middleware('feature.web:laporan_keuangan,view')->name('income-statement');
                Route::get('neraca-saldo', [$fin, 'trialBalance'])->middleware('feature.web:laporan_keuangan,view')->name('trial-balance');
                Route::get('buku-besar', [$fin, 'generalLedger'])->middleware('feature.web:laporan_keuangan,view')->name('general-ledger');
                Route::get('arus-kas', [$fin, 'cashFlow'])->middleware('feature.web:laporan_keuangan,view')->name('cash-flow');

                $age = AgingReportController::class;
                Route::get('umur-piutang', [$age, 'receivables'])->middleware('feature.web:umur_piutang,view')->name('ar-aging');
                Route::get('umur-utang', [$age, 'payables'])->middleware('feature.web:umur_utang,view')->name('ap-aging');

                Route::get('kartu-stok', [StockCardController::class, 'index'])->middleware('feature.web:barang_per_gudang,view')->name('stock-card');
            });
            // ▲ SELESAI routes/web/panel/laporan.php
            // B22 (Batch B): Kotak Persetujuan
            // ▼ MULAI routes/web/panel/persetujuan.php
            /*
             * B22 (Batch B): Kotak Persetujuan. Di-require dari dalam grup panel (auth + company.web), seperti laporan.php.
             * Tanpa middleware feature.web: sama dengan API /api/v1/approvals. Isi kotak dibatasi per role oleh ApprovalService,
             * hak memutuskan dicek service, dan pengajuan perusahaan lain tidak terbaca (global scope perusahaan => 404).
             */
            Route::prefix('persetujuan')->name('approvals.')->group(function () {
                $c = ApprovalInboxController::class;
                Route::get('/', [$c, 'index'])->name('index');
                Route::post('{id}/setujui', [$c, 'approve'])->whereNumber('id')->name('approve');
                Route::post('{id}/tolak', [$c, 'reject'])->whereNumber('id')->name('reject');
                Route::post('{id}/batal', [$c, 'cancel'])->whereNumber('id')->name('cancel');
            });
            // ▲ SELESAI routes/web/panel/persetujuan.php
            // B23 (Batch 4): ekspor PDF dan Excel laporan
            // ▼ MULAI routes/web/panel/laporan-ekspor.php
            /**
             * Batch 4: ekspor PDF dan Excel laporan (hanya baca).
             * Di-require dari dalam grup 'company.web' di routes/web/panel.php.
             * Hak akses sama dengan halaman laporannya (feature.web:{fitur},view).
             * URL: /panel/laporan/ekspor/{laporan}/{pdf|xlsx}?{filter yang sama dengan halaman laporan}
             */

            Route::prefix('laporan/ekspor')->name('reports.export.')->group(function () {
                foreach (ReportExportController::REPORTS as $slug => $def) {
                    Route::get("{$slug}/{format}", ReportExportController::class)
                        ->defaults('report', $slug)
                        ->where('format', 'pdf|xlsx')
                        ->middleware("feature.web:{$def['fitur']},view")
                        ->name($slug);
                }
            });
            // ▲ SELESAI routes/web/panel/laporan-ekspor.php
            // ▼ MULAI routes/web/panel/keamanan-akun.php
            /**
             * Batch 5b: Keamanan Akun (/panel/keamanan). Di-require dari dalam grup web.auth lalu company.web
             * (setelah require laporan-ekspor.php), karena halaman memakai layout panel dengan perusahaan aktif.
             */

            Route::prefix('keamanan')->name('security.')->group(function () {
                Route::get('/', [AccountSecurityController::class, 'index'])->name('index');
                Route::post('2fa/mulai', [AccountSecurityController::class, 'start'])->middleware('throttle:10,1')->name('two-factor.start');
                Route::post('2fa/konfirmasi', [AccountSecurityController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
                Route::post('2fa/kode-pemulihan', [AccountSecurityController::class, 'regenerate'])->middleware('throttle:10,1')->name('two-factor.recovery');
                Route::post('2fa/nonaktifkan', [AccountSecurityController::class, 'disable'])->middleware('throttle:10,1')->name('two-factor.disable');
            });
            // ▲ SELESAI routes/web/panel/keamanan-akun.php
            // ▼ MULAI routes/web/panel/kalender-ebanking.php
            /**
             * Batch 27: Kalender dan SmartLink e-Banking ("Segera").
             * Di-require dari dalam grup 'company.web' di routes/web/panel.php, sesudah keamanan-akun.php.
             */

            Route::get('perusahaan/kalender', [CalendarController::class, 'index'])
                ->middleware('feature.web:kalender,view')->name('company.calendar.index');

            Route::view('kas-bank/smartlink-e-banking', 'pages.cashbank.ebanking')
                ->middleware('feature.web:smartlink_e_banking,view')->name('cashbank.ebanking');

            // Batch 22: Tahan/Lepas stok pada Pemenuhan Pesanan (dipindah ke sini agar pasti terdaftar).
            Route::post('persediaan/pemenuhan-pesanan/{line}/tahan', [\App\Http\Controllers\Web\Stock\OrderFulfillmentController::class, 'reserve'])
                ->whereNumber('line')->middleware('feature.web:pemenuhan_pesanan,update')->name('stock.fulfillment.reserve');
            Route::delete('persediaan/pemenuhan-pesanan/{line}/tahan', [\App\Http\Controllers\Web\Stock\OrderFulfillmentController::class, 'release'])
                ->whereNumber('line')->middleware('feature.web:pemenuhan_pesanan,update')->name('stock.fulfillment.release');
            // ▲ SELESAI routes/web/panel/kalender-ebanking.php
            // B29: Pengajuan Anggaran (RAB) dengan persetujuan Akuntan lalu Owner
            // ▼ MULAI routes/web/panel/rab.php
            /**
             * B29: Pengajuan Anggaran (RAB) dengan persetujuan bertahap Akuntan lalu Owner (final).
             * Di-require dari dalam grup 'company.web' di routes/web/panel.php, sesudah kalender-ebanking.php (jadi middleware dan awalan nama ikut).
             * Keputusan setujui/tolak hanya butuh hak 'view': siapa yang BOLEH memutuskan dijaga BudgetRequestService (role tahap, config/rab.php).
             */

            // B30 tahap 1: RAB Tahunan berbasis item. Persetujuan, lampiran, tarik, dan cetak memakai route pengajuan-anggaran di atas (id yang sama).
            Route::prefix('buku-besar/rab-tahunan')->name('ledger.budget-plans.')->group(function () {
                $c = BudgetPlanController::class;
                $f = 'pengajuan_anggaran';

                Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
                Route::get('baru', [$c, 'create'])->middleware("feature.web:{$f},create")->name('create');
                Route::post('/', [$c, 'store'])->middleware("feature.web:{$f},create")->name('store');
                Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('edit');
                Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('update');
                // Kode akun diisi penyetuju yang sedang bergiliran; hak sebenarnya dijaga BudgetPlanService::canAssign.
                // B30 tahap 5: revisi RAB Tahunan final (membuat draft revisi). Aturan item terkunci dijaga BudgetPlanRevision.
                Route::post('{id}/revisi', [$c, 'revise'])->whereNumber('id')->middleware("feature.web:{$f},create")->name('revise');
                Route::put('{id}/kode-akun', [$c, 'assignAccounts'])->whereNumber('id')->middleware("feature.web:{$f},view")->name('assign');
            });

            // B30 tahap 2: RAB Bulanan (item dari RAB Tahunan final, sekali pakai, dan item di luar RAB).
            Route::prefix('buku-besar/rab-bulanan')->name('ledger.budget-monthly.')->group(function () {
                $c = BudgetMonthlyController::class;
                $f = 'pengajuan_anggaran';

                Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
                Route::get('baru', [$c, 'create'])->middleware("feature.web:{$f},create")->name('create');
                Route::post('/', [$c, 'store'])->middleware("feature.web:{$f},create")->name('store');
                Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('edit');
                Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('update');
            });

            // B30 tahap 1: Divisi (fitur RBAC `pengguna`).
            Route::prefix('pengaturan/divisi')->name('settings.divisions.')->group(function () {
                $c = DivisionController::class;
                $f = 'pengguna';

                Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
                Route::post('/', [$c, 'store'])->middleware("feature.web:{$f},create")->name('store');
                Route::put('anggota', [$c, 'assign'])->middleware("feature.web:{$f},update")->name('assign');
                Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('update');
                Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware("feature.web:{$f},delete")->name('destroy');
            });

            Route::prefix('buku-besar/pengajuan-anggaran')->name('ledger.budget-requests.')->group(function () {
                $c = BudgetRequestController::class;
                $f = 'pengajuan_anggaran';

                Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
                Route::get('baru', [$c, 'create'])->middleware("feature.web:{$f},create")->name('create');
                Route::post('/', [$c, 'store'])->middleware("feature.web:{$f},create")->name('store');
                Route::get('{id}', [$c, 'show'])->whereNumber('id')->middleware("feature.web:{$f},view")->name('show');
                Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('edit');
                Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('update');
                Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware("feature.web:{$f},delete")->name('destroy');

                Route::get('{id}/cetak', [$c, 'print'])->whereNumber('id')->middleware("feature.web:{$f},print")->name('print');
                Route::post('{id}/ajukan', [$c, 'submit'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('submit');
                Route::post('{id}/tarik', [$c, 'withdraw'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('withdraw');
                Route::post('{id}/setujui', [$c, 'approve'])->whereNumber('id')->middleware("feature.web:{$f},view")->name('approve');
                Route::post('{id}/tolak', [$c, 'reject'])->whereNumber('id')->middleware("feature.web:{$f},view")->name('reject');

                // Lampiran (step 2). Unduh cukup hak 'view'; tambah/hapus butuh 'update' lalu dicek lagi di service (pembuat/Owner, draft/ditolak).
                $a = BudgetRequestAttachmentController::class;
                Route::post('{id}/lampiran', [$a, 'store'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('attachments.store');
                Route::get('{id}/lampiran/{fileId}', [$a, 'download'])->whereNumber(['id', 'fileId'])->middleware("feature.web:{$f},view")->name('attachments.download');
                Route::delete('{id}/lampiran/{fileId}', [$a, 'destroy'])->whereNumber(['id', 'fileId'])->middleware("feature.web:{$f},update")->name('attachments.destroy');
            });

            // B31 tahap 1: penutupan usulan RAB per tahun. Hak dasar 'pengajuan_anggaran'; siapa yang boleh mengatur dijaga BudgetDeadlineService::mayManage (config rab.penutupan.pengelola).
            Route::prefix('buku-besar/penutupan-usulan-rab')->name('ledger.budget-deadlines.')->group(function () {
                $c = BudgetDeadlineController::class;
                $f = 'pengajuan_anggaran';

                Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
                Route::post('/', [$c, 'save'])->middleware("feature.web:{$f},update")->name('save');
                Route::post('buka-kembali', [$c, 'reopen'])->middleware("feature.web:{$f},update")->name('reopen');
                Route::delete('buka-kembali/{id}', [$c, 'revoke'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('revoke');
            });

            // ▼ MULAI routes/web/panel/rab-rekap.php
            /**
             * B31 tahap 3: Rekap gabungan RAB Tahunan final (hanya baca) + ekspor Excel/PDF.
             * Di-require dari dalam grup 'company.web' (lihat catatan titik sambung di akhir routes/web/panel/rab.php).
             * Batch E: Excel per dokumen RAB (Tahunan, Bulanan, ringkas), hak 'pengajuan_anggaran,print' seperti cetak PDF.
             * Hak: lihat = 'pengajuan_anggaran,view'; ekspor = 'pengajuan_anggaran,print' (Kasir tidak punya).
             */

            Route::prefix('buku-besar/rekap-rab')->name('ledger.budget-recap.')->group(function () {
                $c = BudgetRecapController::class;
                $f = BudgetRecapController::FITUR;

                Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
                Route::get('excel', [$c, 'excel'])->middleware("feature.web:{$f},print")->name('excel');
                Route::get('pdf', [$c, 'pdf'])->middleware("feature.web:{$f},print")->name('pdf');
            });

            // Batch E: unduh Excel satu dokumen RAB (id yang sama dengan cetak PDF di rab.php).
            Route::get('buku-besar/pengajuan-anggaran/{id}/excel', BudgetRequestExcelController::class)
                ->whereNumber('id')
                ->middleware('feature.web:' . BudgetRequestExcelController::FITUR . ',print')
                ->name('ledger.budget-requests.excel');
            // ▲ SELESAI routes/web/panel/rab-rekap.php
            // ▲ SELESAI routes/web/panel/rab.php

        });
    });
});
// ▲ SELESAI routes/web/panel.php

// ▼ MULAI routes/web/superadmin.php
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
        Route::get('/', SuperAdminDashboardController::class)->name('dashboard');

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
        Route::post('perusahaan/{publicId}/langganan', [SuperAdminSubscriptionController::class, 'assign'])->name('companies.subscription');
        Route::post('perusahaan/{publicId}/perpanjang', [SuperAdminSubscriptionController::class, 'extend'])->name('companies.extend');
        Route::post('perusahaan/{publicId}/flag', [SuperAdminSubscriptionController::class, 'override'])->name('companies.override');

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
        Route::get('keamanan-akses', [SuperAdminSecurityController::class, 'index'])->name('security.index');
        Route::post('keamanan-akses/ip', [SuperAdminSecurityController::class, 'addIp'])->name('security.ip.add');
        Route::delete('keamanan-akses/ip/{id}', [SuperAdminSecurityController::class, 'removeIp'])->whereNumber('id')->name('security.ip.remove');
        Route::post('keamanan-akses/ip-aktif', [SuperAdminSecurityController::class, 'enableIp'])->name('security.ip.enable');
        Route::post('keamanan-akses/ip-nonaktif', [SuperAdminSecurityController::class, 'disableIp'])->name('security.ip.disable');
        Route::put('keamanan-akses/sesi', [SuperAdminSecurityController::class, 'saveSession'])->name('security.session');

        // SA-6: peran & hak akses (hanya-baca)
        Route::get('peran', [RoleController::class, 'index'])->name('roles.index');
        Route::get('peran/{nama}', [RoleController::class, 'show'])->name('roles.show');

        Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
        Route::get('audit/ekspor', [AuditController::class, 'export'])->name('audit.export'); // SA-6d
    });
    });
});
// ▲ SELESAI routes/web/superadmin.php
