<?php

use App\Http\Controllers\Web\Accounting\PaymentTermController;
use App\Http\Controllers\Web\Auth\CompanyChooserController;
use App\Http\Controllers\Web\CashBank\BankAccountController;
use App\Http\Controllers\Web\CashBank\CashDocumentController;
use App\Http\Controllers\Web\Trade\TradeDocumentController;
use App\Http\Controllers\Web\Ledger\JournalController;
use App\Support\Web\CashDocScreens;
use App\Support\Web\AllocDocScreens;
use App\Http\Controllers\Web\Alloc\AllocationDocumentController;
use App\Support\Web\TradeDocScreens;
use App\Http\Controllers\Web\Stock\StockDocumentController;
use App\Support\Web\StockDocScreens;
use App\Http\Controllers\Web\Auth\LoginController;
use App\Http\Controllers\Web\Accounting\NumberingController;
use App\Http\Controllers\Web\FixedAssets\AssetCategoryController;
use App\Http\Controllers\Web\FixedAssets\FixedAssetController;
use App\Http\Controllers\Web\Home\DashboardController;
use App\Http\Controllers\Web\Hr\RecurringController;
use App\Http\Controllers\Web\Platform\CompanyUserController;
use App\Http\Controllers\Web\Platform\PreferencesController;
use App\Http\Controllers\Web\Sales\CommissionRuleController;
use App\Http\Controllers\Web\Sales\SalesTargetController;
use App\Http\Controllers\Web\Hr\ContactController;
use App\Http\Controllers\Web\Hr\EmployeeController;
use App\Http\Controllers\Web\Hr\SalaryComponentController;
use App\Http\Controllers\Web\Ledger\AccountController;
use App\Http\Controllers\Web\Purchasing\SupplierController;
use App\Http\Controllers\Web\Sales\CustomerController;
use App\Http\Controllers\Web\Stock\StockMasterController;
use App\Http\Controllers\Web\Tax\TaxCodeController;
use App\Http\Controllers\Web\Accounting\SimpleMasterController;
use App\Support\Web\SimpleMasterScreens;
use App\Support\Web\StockMasterScreens;
use Illuminate\Support\Facades\Route;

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
    require __DIR__ . '/panel/lupa-sandi.php';
    require __DIR__ . '/panel/login-2fa.php';
    require __DIR__ . '/panel/undangan-langganan.php';
    require __DIR__ . '/panel/daftar.php'; // pendaftaran mandiri (TAMU, di luar web.auth)
    require __DIR__ . '/panel/registrasi.php'; // bergabung ke perusahaan yang sudah ada (Jalur B/C, TAMU)

    Route::middleware(['web.auth', \App\Http\Middleware\Web\EnsureRegistrationApproved::class])->group(function () {
        Route::post('keluar', [LoginController::class, 'destroy'])->name('logout');
        Route::get('perusahaan', [CompanyChooserController::class, 'index'])->name('company.choose');
        Route::post('perusahaan', [CompanyChooserController::class, 'select'])->name('company.select');

        Route::middleware('company.web')->group(function () {
            Route::get('/', DashboardController::class)->name('dashboard');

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
            require __DIR__ . '/panel/anggaran-pajak.php';

            // B18: Virtual Account/QRIS, Check In, e-Commerce toko sendiri
            require __DIR__ . '/panel/smartlink-ecommerce.php';

            // B20: Toko Aplikasi, e-Faktur Coretax, Analisa AI
            require __DIR__ . '/panel/coretax-analisa-ai.php';

            // B21 (Batch A): laporan keuangan, umur piutang/utang, kartu stok
            require __DIR__ . '/panel/laporan.php';
            // B22 (Batch B): Kotak Persetujuan
            require __DIR__ . '/panel/persetujuan.php';
            // B23 (Batch 4): ekspor PDF dan Excel laporan
            require __DIR__ . '/panel/laporan-ekspor.php';
            require __DIR__ . '/panel/keamanan-akun.php';
            require __DIR__ . '/panel/kalender-ebanking.php';
            // B29: Pengajuan Anggaran (RAB) dengan persetujuan Akuntan lalu Owner
            require __DIR__ . '/panel/rab.php';

        });
    });
});
