<?php

/**
 * Batch 5b: tantangan kode 2FA saat login (tamu). Di-require dari grup Route::prefix('panel')->name('web.')
 * di routes/web/panel.php, TEPAT di bawah require lupa-sandi.php, di luar grup web.auth.
 */

use App\Http\Controllers\Web\Auth\TwoFactorChallengeController;
use Illuminate\Support\Facades\Route;

Route::get('masuk/verifikasi', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
Route::post('masuk/verifikasi', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:10,1')->name('two-factor.verify');
Route::post('masuk/verifikasi/batal', [TwoFactorChallengeController::class, 'cancel'])->name('two-factor.cancel');
