<?php

use App\Http\Controllers\Api\Integration\IntegrationController;
use App\Http\Controllers\Api\Integration\MidtransWebhookController;
use App\Http\Controllers\Api\Integration\PlatformMidtransWebhookController;
use Illuminate\Support\Facades\Route;

// Awalan 'api' dan middleware 'api' berasal dari RouteServiceProvider (lewat routes/api/index.php).
// Publik: daftarkan URL ini sebagai Payment Notification URL di dashboard Midtrans.
Route::post('v1/webhooks/midtrans', MidtransWebhookController::class)->middleware('throttle:120,1');

// SA-13: notifikasi pembayaran LANGGANAN dari akun Midtrans platform. Daftarkan URL ini di dashboard Midtrans milik platform (bukan milik tenant).
Route::post('v1/webhooks/midtrans-platform', PlatformMidtransWebhookController::class)->middleware('throttle:120,1');

Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    // hak khusus "Atur integrasi" (Owner, Admin)
    Route::get('integrations/midtrans', [IntegrationController::class, 'show'])->middleware('feature:khusus,atur_integrasi');
    Route::put('integrations/midtrans', [IntegrationController::class, 'save'])->middleware('feature:khusus,atur_integrasi');

    Route::get('payment-links', [IntegrationController::class, 'links'])->middleware('feature:penerimaan_penjualan,view');
    Route::post('payment-links', [IntegrationController::class, 'createLink'])->middleware('feature:penerimaan_penjualan,create');
    Route::post('payment-links/{id}/sync', [IntegrationController::class, 'sync'])->whereNumber('id')->middleware('feature:penerimaan_penjualan,create');
});
