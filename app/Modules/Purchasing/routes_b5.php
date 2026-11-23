<?php

use App\Modules\Purchasing\Http\Controllers\GoodsReceiptController;
use App\Modules\Purchasing\Http\Controllers\PurchaseDownPaymentController;
use App\Modules\Purchasing\Http\Controllers\PurchaseOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(['api', 'auth:sanctum', 'company'])->group(function () {
    // UC-39 Pesanan Pembelian (tanpa jurnal): Draft -> open/cancel/close
    Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])->middleware('feature:pesanan_pembelian,view');
    Route::post('purchase-orders', [PurchaseOrderController::class, 'store'])->middleware('feature:pesanan_pembelian,create');
    Route::get('purchase-orders/{id}', [PurchaseOrderController::class, 'show'])->whereNumber('id')->middleware('feature:pesanan_pembelian,view');
    Route::put('purchase-orders/{id}', [PurchaseOrderController::class, 'update'])->whereNumber('id')->middleware('feature:pesanan_pembelian,update');
    Route::delete('purchase-orders/{id}', [PurchaseOrderController::class, 'destroy'])->whereNumber('id')->middleware('feature:pesanan_pembelian,delete');
    Route::post('purchase-orders/{id}/open', [PurchaseOrderController::class, 'open'])->whereNumber('id')->middleware('feature:pesanan_pembelian,update');
    Route::post('purchase-orders/{id}/cancel', [PurchaseOrderController::class, 'cancel'])->whereNumber('id')->middleware('feature:pesanan_pembelian,update');
    Route::post('purchase-orders/{id}/close', [PurchaseOrderController::class, 'close'])->whereNumber('id')->middleware('feature:pesanan_pembelian,update');

    // UC-40 Penerimaan Barang (draft). Posting/Void: documents/goods_receipt/{id}/post|void
    Route::get('goods-receipts', [GoodsReceiptController::class, 'index'])->middleware('feature:penerimaan_barang,view');
    Route::post('goods-receipts', [GoodsReceiptController::class, 'store'])->middleware('feature:penerimaan_barang,create');
    Route::get('goods-receipts/{id}', [GoodsReceiptController::class, 'show'])->whereNumber('id')->middleware('feature:penerimaan_barang,view');
    Route::put('goods-receipts/{id}', [GoodsReceiptController::class, 'update'])->whereNumber('id')->middleware('feature:penerimaan_barang,update');
    Route::delete('goods-receipts/{id}', [GoodsReceiptController::class, 'destroy'])->whereNumber('id')->middleware('feature:penerimaan_barang,delete');
    Route::get('goods-receipts/receivable/{poId}', [GoodsReceiptController::class, 'receivable'])->whereNumber('poId')->middleware('feature:penerimaan_barang,view');

    // UC-41 Uang Muka Pembelian (draft). Posting/Void: documents/purchase_down_payment/{id}/post|void
    Route::get('purchase-down-payments', [PurchaseDownPaymentController::class, 'index'])->middleware('feature:uang_muka_pembelian,view');
    Route::post('purchase-down-payments', [PurchaseDownPaymentController::class, 'store'])->middleware('feature:uang_muka_pembelian,create');
    Route::get('purchase-down-payments/{id}', [PurchaseDownPaymentController::class, 'show'])->whereNumber('id')->middleware('feature:uang_muka_pembelian,view');
    Route::put('purchase-down-payments/{id}', [PurchaseDownPaymentController::class, 'update'])->whereNumber('id')->middleware('feature:uang_muka_pembelian,update');
    Route::delete('purchase-down-payments/{id}', [PurchaseDownPaymentController::class, 'destroy'])->whereNumber('id')->middleware('feature:uang_muka_pembelian,delete');
});
