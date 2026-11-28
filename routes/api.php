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
require __DIR__.'/api/sales_b6.php';
require __DIR__.'/api/sales_b6b.php';
require __DIR__.'/api/sales_b9.php';
require __DIR__.'/api/purchasing_b5.php';
require __DIR__.'/api/stock_b8.php';
require __DIR__.'/api/platform.php';
require __DIR__.'/api/platform_access.php';
require __DIR__.'/api/accounting.php';
require __DIR__.'/api/cashbank.php';
require __DIR__.'/api/cashbank_reconciliation.php';
require __DIR__.'/api/stock.php';
require __DIR__.'/api/stock_b4.php';
require __DIR__.'/api/sales.php';
require __DIR__.'/api/purchasing.php';
require __DIR__.'/api/fixedassets.php';
require __DIR__.'/api/hr.php';
require __DIR__.'/api/integration.php';
require __DIR__.'/api/batch18.php';
