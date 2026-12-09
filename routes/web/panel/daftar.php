<?php

/**
 * Pendaftaran mandiri. Di-require dari dalam grup Route::prefix('panel')->name('web.') di routes/web/panel.php,
 * sehingga URL /panel/daftar dan nama route web.register, web.register.store.
 */

use App\Http\Controllers\Web\Auth\RegisterController;
use Illuminate\Support\Facades\Route;

Route::get('daftar', [RegisterController::class, 'create'])->name('register');
Route::post('daftar', [RegisterController::class, 'store'])->middleware('throttle:6,10')->name('register.store'); // 6 percobaan / 10 menit / IP
