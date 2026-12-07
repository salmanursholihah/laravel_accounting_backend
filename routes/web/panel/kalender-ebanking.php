<?php

/**
 * Batch 27: Kalender dan SmartLink e-Banking ("Segera").
 * Di-require dari dalam grup 'company.web' di routes/web/panel.php, sesudah keamanan-akun.php.
 */

use App\Http\Controllers\Web\Company\CalendarController;
use Illuminate\Support\Facades\Route;

Route::get('perusahaan/kalender', [CalendarController::class, 'index'])
    ->middleware('feature.web:kalender,view')->name('company.calendar.index');

Route::view('kas-bank/smartlink-e-banking', 'pages.cashbank.ebanking')
    ->middleware('feature.web:smartlink_e_banking,view')->name('cashbank.ebanking');

// Batch 22: Tahan/Lepas stok pada Pemenuhan Pesanan (dipindah ke sini agar pasti terdaftar).
Route::post('persediaan/pemenuhan-pesanan/{line}/tahan', [\App\Http\Controllers\Web\Stock\OrderFulfillmentController::class, 'reserve'])
    ->whereNumber('line')->middleware('feature.web:pemenuhan_pesanan,update')->name('stock.fulfillment.reserve');
Route::delete('persediaan/pemenuhan-pesanan/{line}/tahan', [\App\Http\Controllers\Web\Stock\OrderFulfillmentController::class, 'release'])
    ->whereNumber('line')->middleware('feature.web:pemenuhan_pesanan,update')->name('stock.fulfillment.release');
