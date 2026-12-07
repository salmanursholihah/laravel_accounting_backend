<?php

use App\Http\Controllers\Api\Integration\StoreOrderController;
use App\Http\Controllers\Api\Sales\CheckInController;
use Illuminate\Support\Facades\Route;

// Awalan 'api' dan middleware 'api' berasal dari RouteServiceProvider (lewat routes/api/index.php).
// Publik: kunci API toko di header X-Store-Key. Tanpa sesi, jadi tidak terkena CSRF.
Route::post('v1/store/orders', [StoreOrderController::class, 'store'])->middleware('throttle:120,1');

Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    Route::get('check-ins', [CheckInController::class, 'index'])->middleware('feature:check_in,view');
    Route::post('check-ins', [CheckInController::class, 'store'])->middleware('feature:check_in,create');
});
