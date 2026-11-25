<?php

use App\Http\Controllers\Web\Accounting\PaymentTermController;
use App\Http\Controllers\Web\Auth\CompanyChooserController;
use App\Http\Controllers\Web\Auth\LoginController;
use App\Http\Controllers\Web\Home\DashboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Panel Web (Blade, sesi) -- /panel/*
|--------------------------------------------------------------------------
| Dimuat dari routes/web.php (grup middleware 'web'). SPA Kasira (/app) tidak disentuh.
| Middleware: web.auth (login sesi) -> company.web (perusahaan aktif dari sesi) -> feature.web:<fitur>,<aksi>.
*/
Route::prefix('panel')->name('web.')->group(function () {
    Route::get('masuk', [LoginController::class, 'create'])->name('login');
    Route::post('masuk', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');

    Route::middleware('web.auth')->group(function () {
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
        });
    });
});
