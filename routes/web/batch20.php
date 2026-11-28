<?php

/**
 * B20: Toko Aplikasi, e-Faktur Coretax, Analisa AI.
 * Di-require dari dalam grup 'company.web' di routes/web/panel.php (oleh pasang_batch20.php).
 */

use App\Http\Controllers\Web\Reports\AiAnalysisController;
use App\Http\Controllers\Web\Settings\AppStoreController;
use App\Http\Controllers\Web\Tax\CtasController;
use Illuminate\Support\Facades\Route;

Route::get('pengaturan/toko-aplikasi', [AppStoreController::class, 'index'])
    ->middleware('feature.web:accurate_store,view')->name('settings.app-store');

Route::prefix('pajak/e-faktur-coretax')->name('tax.ctas.')->group(function () {
    $c = CtasController::class;
    Route::get('/', [$c, 'index'])->middleware('feature.web:e_faktur_ctas,view')->name('index');
    Route::put('pengaturan', [$c, 'saveSettings'])->middleware('feature.web:e_faktur_ctas,update')->name('settings');
    Route::post('ekspor', [$c, 'export'])->middleware('feature.web:e_faktur_ctas,export')->name('export');
});

Route::prefix('laporan/analisa-ai')->name('reports.ai.')->group(function () {
    $c = AiAnalysisController::class;
    Route::get('/', [$c, 'index'])->middleware('feature.web:analisa_ai,view')->name('index');
    Route::post('/', [$c, 'ask'])->middleware(['feature.web:analisa_ai,create', 'throttle:20,1'])->name('ask');
    Route::put('pengaturan', [$c, 'saveConfig'])->middleware('feature.web:analisa_ai,update')->name('config');
});
