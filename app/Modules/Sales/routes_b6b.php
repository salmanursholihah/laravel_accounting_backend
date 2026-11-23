<?php

use App\Modules\Sales\Http\Controllers\SalesInvoiceBillableController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(['api', 'auth:sanctum', 'company'])->group(function () {
    Route::get('sales-invoices/billable/{deliveryId}', [SalesInvoiceBillableController::class, 'show'])->whereNumber('deliveryId')->middleware('feature:faktur_penjualan,view');
});
