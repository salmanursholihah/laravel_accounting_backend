<?php

use App\Modules\Sales\Http\Controllers\SalesDeliveryController;
use App\Modules\Sales\Http\Controllers\SalesDownPaymentController;
use App\Modules\Sales\Http\Controllers\SalesOrderController;
use App\Modules\Sales\Http\Controllers\SalesQuotationController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(['api', 'auth:sanctum', 'company'])->group(function () {
    // UC-29 Penawaran (tanpa jurnal): draft -> open/cancel/close; to-order menyalin ke Pesanan draft
    $docs = [
        ['sales-quotations', SalesQuotationController::class, 'penawaran_penjualan'],
        ['sales-orders', SalesOrderController::class, 'pesanan_penjualan'], // UC-30
    ];
    foreach ($docs as [$path, $ctl, $feat]) {
        Route::get($path, [$ctl, 'index'])->middleware("feature:{$feat},view");
        Route::post($path, [$ctl, 'store'])->middleware("feature:{$feat},create");
        Route::get("{$path}/{id}", [$ctl, 'show'])->whereNumber('id')->middleware("feature:{$feat},view");
        Route::put("{$path}/{id}", [$ctl, 'update'])->whereNumber('id')->middleware("feature:{$feat},update");
        Route::delete("{$path}/{id}", [$ctl, 'destroy'])->whereNumber('id')->middleware("feature:{$feat},delete");
        Route::post("{$path}/{id}/open", [$ctl, 'open'])->whereNumber('id')->middleware("feature:{$feat},update");
        Route::post("{$path}/{id}/cancel", [$ctl, 'cancel'])->whereNumber('id')->middleware("feature:{$feat},update");
        Route::post("{$path}/{id}/close", [$ctl, 'close'])->whereNumber('id')->middleware("feature:{$feat},update");
    }
    Route::post('sales-quotations/{id}/to-order', [SalesQuotationController::class, 'toOrder'])->whereNumber('id')->middleware('feature:pesanan_penjualan,create');

    // UC-31 Pengiriman Pesanan (draft). Posting/Void: documents/sales_delivery/{id}/post|void
    Route::get('sales-deliveries', [SalesDeliveryController::class, 'index'])->middleware('feature:pengiriman_pesanan,view');
    Route::post('sales-deliveries', [SalesDeliveryController::class, 'store'])->middleware('feature:pengiriman_pesanan,create');
    Route::get('sales-deliveries/deliverable/{soId}', [SalesDeliveryController::class, 'deliverable'])->whereNumber('soId')->middleware('feature:pengiriman_pesanan,view');
    Route::get('sales-deliveries/{id}', [SalesDeliveryController::class, 'show'])->whereNumber('id')->middleware('feature:pengiriman_pesanan,view');
    Route::put('sales-deliveries/{id}', [SalesDeliveryController::class, 'update'])->whereNumber('id')->middleware('feature:pengiriman_pesanan,update');
    Route::delete('sales-deliveries/{id}', [SalesDeliveryController::class, 'destroy'])->whereNumber('id')->middleware('feature:pengiriman_pesanan,delete');

    // UC-32 Uang Muka Penjualan (draft). Posting/Void: documents/sales_down_payment/{id}/post|void
    Route::get('sales-down-payments', [SalesDownPaymentController::class, 'index'])->middleware('feature:uang_muka_penjualan,view');
    Route::post('sales-down-payments', [SalesDownPaymentController::class, 'store'])->middleware('feature:uang_muka_penjualan,create');
    Route::get('sales-down-payments/{id}', [SalesDownPaymentController::class, 'show'])->whereNumber('id')->middleware('feature:uang_muka_penjualan,view');
    Route::put('sales-down-payments/{id}', [SalesDownPaymentController::class, 'update'])->whereNumber('id')->middleware('feature:uang_muka_penjualan,update');
    Route::delete('sales-down-payments/{id}', [SalesDownPaymentController::class, 'destroy'])->whereNumber('id')->middleware('feature:uang_muka_penjualan,delete');
});
