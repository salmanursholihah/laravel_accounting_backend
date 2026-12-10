<?php

/**
 * Registrasi ke perusahaan yang sudah ada (Jalur B: daftar mandiri dengan kode; Jalur C: daftar lewat undangan).
 * Di-require dari grup Route::prefix('panel')->name('web.') di routes/web/panel.php (TAMU, di luar web.auth).
 * Feature flag dicek di controller (config registrasi.*), BUKAN di sini, agar aman untuk route:cache.
 */

use App\Http\Controllers\Web\Registrasi\EmailVerificationController;
use App\Http\Controllers\Web\Registrasi\InvitationRegisterController;
use App\Http\Controllers\Web\Registrasi\JoinRegisterController;
use Illuminate\Support\Facades\Route;

// Jalur B
Route::get('daftar/bergabung', [JoinRegisterController::class, 'create'])->name('register.join');
Route::post('daftar/bergabung', [JoinRegisterController::class, 'store'])->middleware('throttle:registrasi-bergabung')->name('register.join.store');
Route::get('daftar/periksa-email', [JoinRegisterController::class, 'done'])->name('registrasi.done');

// Verifikasi email Jalur B (tautan bertanda tangan, tanpa login)
Route::get('daftar/verifikasi/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->whereNumber('id')->middleware(['signed', 'throttle:20,1'])->name('registrasi.verify');
Route::get('daftar/verifikasi-ulang', [EmailVerificationController::class, 'resendForm'])->name('registrasi.resend');
Route::post('daftar/verifikasi-ulang', [EmailVerificationController::class, 'resend'])->middleware('throttle:verifikasi-ulang')->name('registrasi.resend.store');

// Jalur C
Route::get('undangan/{token}/daftar', [InvitationRegisterController::class, 'create'])->middleware('throttle:30,1')->name('invitation.register');
Route::post('undangan/{token}/daftar', [InvitationRegisterController::class, 'store'])->middleware('throttle:registrasi-bergabung')->name('invitation.register.store');
