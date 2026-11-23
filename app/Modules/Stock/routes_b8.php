<?php

use App\Modules\Purchasing\Http\Controllers\PaymentOrderController;
use App\Modules\Stock\Http\Controllers\ItemRequestController;
use App\Modules\Stock\Http\Controllers\WorkOrderAdditionController;
use App\Modules\Stock\Http\Controllers\WorkOrderCompletionController;
use App\Modules\Stock\Http\Controllers\WorkOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(['api', 'auth:sanctum', 'company'])->group(function () {
    // CRUD Draft. Dokumen akuntansi (work_order, work_order_addition, work_order_completion): Posting/Void lewat /documents/{type}/{id}/post|void.
    $crud = [
        'item-requests' => [ItemRequestController::class, 'permintaan_barang'],
        'payment-orders' => [PaymentOrderController::class, 'perintah_pembayaran'],
        'work-orders' => [WorkOrderController::class, 'pekerjaan_pesanan'],
        'work-order-additions' => [WorkOrderAdditionController::class, 'penambahan_bahan_baku'],
        'work-order-completions' => [WorkOrderCompletionController::class, 'pekerjaan_pesanan'],
    ];
    foreach ($crud as $uri => [$ctl, $fitur]) {
        Route::get($uri, [$ctl, 'index'])->middleware("feature:{$fitur},view");
        Route::post($uri, [$ctl, 'store'])->middleware("feature:{$fitur},create");
        Route::get("{$uri}/{id}", [$ctl, 'show'])->whereNumber('id')->middleware("feature:{$fitur},view");
        Route::put("{$uri}/{id}", [$ctl, 'update'])->whereNumber('id')->middleware("feature:{$fitur},update");
        Route::delete("{$uri}/{id}", [$ctl, 'destroy'])->whereNumber('id')->middleware("feature:{$fitur},delete");
    }

    // Permintaan Barang: Draft -> Open -> Closed/Canceled
    Route::post('item-requests/{id}/open', [ItemRequestController::class, 'open'])->whereNumber('id')->middleware('feature:permintaan_barang,update');
    Route::post('item-requests/{id}/close', [ItemRequestController::class, 'close'])->whereNumber('id')->middleware('feature:permintaan_barang,update');
    Route::post('item-requests/{id}/cancel', [ItemRequestController::class, 'cancel'])->whereNumber('id')->middleware('feature:permintaan_barang,update');

    // Perintah Pembayaran: eksekusi membuat Draft Pembayaran Pembelian per pemasok
    Route::post('payment-orders/{id}/open', [PaymentOrderController::class, 'open'])->whereNumber('id')->middleware('feature:perintah_pembayaran,update');
    Route::post('payment-orders/{id}/cancel', [PaymentOrderController::class, 'cancel'])->whereNumber('id')->middleware('feature:perintah_pembayaran,update');
    Route::post('payment-orders/{id}/execute', [PaymentOrderController::class, 'execute'])->whereNumber('id')->middleware(['feature:perintah_pembayaran,update', 'feature:pembayaran_pembelian,create']);

    // Ringkasan biaya bahan Pekerjaan Pesanan
    Route::get('work-orders/{id}/cost', [WorkOrderController::class, 'cost'])->whereNumber('id')->middleware('feature:pekerjaan_pesanan,view');
});
