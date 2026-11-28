<?php

/**
 * B18: SmartLink Virtual Account/QRIS, Check In, SmartLink e-Commerce (toko sendiri).
 * Di-require dari dalam grup 'company.web' di routes/web/panel.php (oleh pasang_batch18.php).
 */

use App\Http\Controllers\Web\CashBank\VirtualAccountController;
use App\Http\Controllers\Web\Sales\CheckInController;
use App\Http\Controllers\Web\Sales\EcommerceController;
use Illuminate\Support\Facades\Route;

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
