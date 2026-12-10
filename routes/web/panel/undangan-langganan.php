<?php

/**
 * SA-13: halaman terima undangan dari email, dan halaman Langganan (pilih paket + bayar Midtrans).
 * Di-require dari dalam grup Route::prefix('panel')->name('web.') di routes/web/panel.php,
 * sehingga URL /panel/undangan/{token}, /panel/langganan, dan nama route web.invitation.*, web.subscription.*.
 */

use App\Http\Controllers\Web\Platform\InvitationAcceptController;
use App\Http\Controllers\Web\Platform\SubscriptionController;
use Illuminate\Support\Facades\Route;

// Halaman undangan terbuka untuk tamu (Jalur C: tamu ditawari Masuk atau Buat akun). Bila registrasi.undangan_aktif
// mati, controller mengarahkan tamu ke login seperti perilaku lama. Menerima undangan tetap wajib login.
Route::get('undangan/{token}', [InvitationAcceptController::class, 'show'])->middleware('throttle:30,1')->name('invitation.show');
Route::middleware(['web.auth', \App\Http\Middleware\Web\EnsureRegistrationApproved::class])->group(function () {
    Route::post('undangan/{token}', [InvitationAcceptController::class, 'accept'])->middleware('throttle:10,1')->name('invitation.accept');
});

// Langganan: butuh login dan perusahaan aktif di sesi. Melihat = semua anggota; membayar = Owner (dicek di controller).
Route::middleware(['web.auth', 'company.web'])->group(function () {
    Route::get('langganan', [SubscriptionController::class, 'index'])->name('subscription.index');
    Route::post('langganan/bayar', [SubscriptionController::class, 'checkout'])->middleware('throttle:10,1')->name('subscription.checkout');
    Route::post('langganan/{id}/cek', [SubscriptionController::class, 'sync'])->whereNumber('id')->middleware('throttle:20,1')->name('subscription.sync');
    Route::get('langganan/{id}/bayar', [SubscriptionController::class, 'pay'])->whereNumber('id')->middleware('throttle:30,1')->name('subscription.pay');
});
