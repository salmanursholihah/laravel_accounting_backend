<?php

use App\Modules\Stock\Http\Controllers\OpnameOrderController;
use App\Modules\Stock\Http\Controllers\OpnameResultController;
use App\Modules\Stock\Http\Controllers\StockTransferController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(['api', 'auth:sanctum', 'company'])->group(function () {
    // Pemindahan Barang (Draft). Posting/Void: /documents/stock_transfer/{id}/post|void
    Route::get('stock-transfers', [StockTransferController::class, 'index'])->middleware('feature:pemindahan_barang,view');
    Route::post('stock-transfers', [StockTransferController::class, 'store'])->middleware('feature:pemindahan_barang,create');
    Route::get('stock-transfers/{id}', [StockTransferController::class, 'show'])->whereNumber('id')->middleware('feature:pemindahan_barang,view');
    Route::put('stock-transfers/{id}', [StockTransferController::class, 'update'])->whereNumber('id')->middleware('feature:pemindahan_barang,update');
    Route::delete('stock-transfers/{id}', [StockTransferController::class, 'destroy'])->whereNumber('id')->middleware('feature:pemindahan_barang,delete');

    // Perintah Stok Opname (tanpa posting): buat + snapshot, lihat lembar hitung, batalkan
    Route::get('stock-opname-orders', [OpnameOrderController::class, 'index'])->middleware('feature:perintah_stok_opname,view');
    Route::post('stock-opname-orders', [OpnameOrderController::class, 'store'])->middleware('feature:perintah_stok_opname,create');
    Route::get('stock-opname-orders/{id}', [OpnameOrderController::class, 'show'])->whereNumber('id')->middleware('feature:perintah_stok_opname,view');
    Route::post('stock-opname-orders/{id}/cancel', [OpnameOrderController::class, 'cancel'])->whereNumber('id')->middleware('feature:perintah_stok_opname,update');

    // Hasil Stok Opname (Draft). Posting/Void: /documents/stock_opname_result/{id}/post|void
    Route::get('stock-opname-results', [OpnameResultController::class, 'index'])->middleware('feature:hasil_stok_opname,view');
    Route::post('stock-opname-results', [OpnameResultController::class, 'store'])->middleware('feature:hasil_stok_opname,create');
    Route::get('stock-opname-results/{id}', [OpnameResultController::class, 'show'])->whereNumber('id')->middleware('feature:hasil_stok_opname,view');
    Route::put('stock-opname-results/{id}', [OpnameResultController::class, 'update'])->whereNumber('id')->middleware('feature:hasil_stok_opname,update');
    Route::delete('stock-opname-results/{id}', [OpnameResultController::class, 'destroy'])->whereNumber('id')->middleware('feature:hasil_stok_opname,delete');
});
