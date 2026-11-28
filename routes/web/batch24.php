<?php

/**
 * Batch 5: lupa dan reset kata sandi (tamu, tanpa login).
 * Di-require dari dalam grup Route::prefix('panel')->name('web.') di routes/web/panel.php (oleh pasang_batch_5.php),
 * sehingga URL /panel/lupa-sandi dan nama route web.password.*.
 */

use App\Http\Controllers\Web\Auth\PasswordResetController;
use Illuminate\Support\Facades\Route;

Route::get('lupa-sandi', [PasswordResetController::class, 'forgot'])->name('password.request');
Route::post('lupa-sandi', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
Route::get('reset-sandi/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
Route::post('reset-sandi', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');
