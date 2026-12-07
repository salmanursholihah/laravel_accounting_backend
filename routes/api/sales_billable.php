<?php

use App\Http\Controllers\Api\Sales\SalesInvoiceBillableController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    Route::get('sales-invoices/billable/{deliveryId}', [SalesInvoiceBillableController::class, 'show'])->whereNumber('deliveryId')->middleware('feature:faktur_penjualan,view');
});
