<?php

/**
 * Batch 5b: Keamanan Akun (/panel/keamanan). Di-require dari dalam grup web.auth lalu company.web
 * (setelah require laporan-ekspor.php), karena halaman memakai layout panel dengan perusahaan aktif.
 */

use App\Http\Controllers\Web\Account\SecurityController;
use Illuminate\Support\Facades\Route;

Route::prefix('keamanan')->name('security.')->group(function () {
    Route::get('/', [SecurityController::class, 'index'])->name('index');
    Route::post('2fa/mulai', [SecurityController::class, 'start'])->middleware('throttle:10,1')->name('two-factor.start');
    Route::post('2fa/konfirmasi', [SecurityController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
    Route::post('2fa/kode-pemulihan', [SecurityController::class, 'regenerate'])->middleware('throttle:10,1')->name('two-factor.recovery');
    Route::post('2fa/nonaktifkan', [SecurityController::class, 'disable'])->middleware('throttle:10,1')->name('two-factor.disable');
});
