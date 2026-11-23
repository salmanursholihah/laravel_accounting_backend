<?php

use App\Modules\Sales\Http\Controllers\CustomerController;
use App\Modules\Sales\Http\Controllers\SalesInvoiceController;
use App\Modules\Sales\Http\Controllers\SalesReceiptController;
use App\Modules\Sales\Http\Controllers\SalesReturnController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(['api', 'auth:sanctum', 'company'])->group(function () {
    // UC-28 Pelanggan
    Route::get('customers', [CustomerController::class, 'index'])->middleware('feature:pelanggan,view');
    Route::post('customers', [CustomerController::class, 'store'])->middleware('feature:pelanggan,create');
    Route::get('customers/{id}', [CustomerController::class, 'show'])->whereNumber('id')->middleware('feature:pelanggan,view');
    Route::put('customers/{id}', [CustomerController::class, 'update'])->whereNumber('id')->middleware('feature:pelanggan,update');

    // UC-33 Faktur Penjualan (draft). Posting/Void: POST documents/sales_invoice/{id}/post|void
    Route::get('sales-invoices', [SalesInvoiceController::class, 'index'])->middleware('feature:faktur_penjualan,view');
    Route::post('sales-invoices', [SalesInvoiceController::class, 'store'])->middleware('feature:faktur_penjualan,create');
    Route::get('sales-invoices/{id}', [SalesInvoiceController::class, 'show'])->whereNumber('id')->middleware('feature:faktur_penjualan,view');
    Route::put('sales-invoices/{id}', [SalesInvoiceController::class, 'update'])->whereNumber('id')->middleware('feature:faktur_penjualan,update');
    Route::delete('sales-invoices/{id}', [SalesInvoiceController::class, 'destroy'])->whereNumber('id')->middleware('feature:faktur_penjualan,delete');

    // Penerimaan Penjualan (draft + alokasi). Posting/Void: POST documents/sales_receipt/{id}/post|void
    Route::get('sales-receipts/open-invoices', [SalesReceiptController::class, 'openInvoices'])->middleware('feature:penerimaan_penjualan,view');
    Route::get('sales-receipts', [SalesReceiptController::class, 'index'])->middleware('feature:penerimaan_penjualan,view');
    Route::post('sales-receipts', [SalesReceiptController::class, 'store'])->middleware('feature:penerimaan_penjualan,create');
    Route::get('sales-receipts/{id}', [SalesReceiptController::class, 'show'])->whereNumber('id')->middleware('feature:penerimaan_penjualan,view');
    Route::put('sales-receipts/{id}', [SalesReceiptController::class, 'update'])->whereNumber('id')->middleware('feature:penerimaan_penjualan,update');
    Route::delete('sales-receipts/{id}', [SalesReceiptController::class, 'destroy'])->whereNumber('id')->middleware('feature:penerimaan_penjualan,delete');

    // UC-35 Retur Penjualan (draft). Posting/Void: POST documents/sales_return/{id}/post|void
    Route::get('sales-invoices/{id}/returnable-lines', [SalesReturnController::class, 'returnable'])->whereNumber('id')->middleware('feature:retur_penjualan,view');
    Route::get('sales-returns', [SalesReturnController::class, 'index'])->middleware('feature:retur_penjualan,view');
    Route::post('sales-returns', [SalesReturnController::class, 'store'])->middleware('feature:retur_penjualan,create');
    Route::get('sales-returns/{id}', [SalesReturnController::class, 'show'])->whereNumber('id')->middleware('feature:retur_penjualan,view');
    Route::put('sales-returns/{id}', [SalesReturnController::class, 'update'])->whereNumber('id')->middleware('feature:retur_penjualan,update');
    Route::delete('sales-returns/{id}', [SalesReturnController::class, 'destroy'])->whereNumber('id')->middleware('feature:retur_penjualan,delete');
});
