<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

/*
|--------------------------------------------------------------------------
| Rute per modul (routes/api/*.php)
|--------------------------------------------------------------------------
| Urutan = urutan registrasi lama (urutan provider di config/app.php); urutan penting untuk pencocokan rute.
| Awalan 'api' dan middleware 'api' berasal dari RouteServiceProvider; berkas modul memakai prefix 'v1'.
*/
require __DIR__.'/sales_delivery_downpayment.php';
require __DIR__.'/sales_billable.php';
require __DIR__.'/sales_commission_targets.php';
require __DIR__.'/purchasing_receipts.php';
require __DIR__.'/stock_requests_orders.php';
require __DIR__.'/platform.php';
require __DIR__.'/platform_access.php';
require __DIR__.'/accounting.php';
require __DIR__.'/cashbank.php';
require __DIR__.'/cashbank_reconciliation.php';
require __DIR__.'/stock.php';
require __DIR__.'/stock_opname_transfer.php';
require __DIR__.'/sales.php';
require __DIR__.'/purchasing.php';
require __DIR__.'/fixedassets.php';
require __DIR__.'/hr.php';
require __DIR__.'/integration.php';
require __DIR__.'/checkin_toko.php';
