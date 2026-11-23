<?php

use App\Modules\Platform\Http\Controllers\AccessGroupController;
use App\Modules\Platform\Http\Controllers\ActivityLogController;
use App\Modules\Platform\Http\Controllers\CompanyUserController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(['api', 'auth:sanctum'])->group(function () {
    // Tanpa konteks perusahaan: menerima undangan
    Route::post('invitations/accept', [CompanyUserController::class, 'accept']);

    Route::middleware('company')->group(function () {
        // Akses Grup (UC-05): lihat = fitur akses_grup; ubah = hak khusus kelola_pengguna
        Route::get('access-groups', [AccessGroupController::class, 'index'])->middleware('feature:akses_grup,view');
        Route::get('access-groups/{id}', [AccessGroupController::class, 'show'])->middleware('feature:akses_grup,view');
        Route::post('access-groups', [AccessGroupController::class, 'store'])->middleware('feature:khusus,kelola_pengguna');
        Route::put('access-groups/{id}', [AccessGroupController::class, 'update'])->middleware('feature:khusus,kelola_pengguna');
        Route::delete('access-groups/{id}', [AccessGroupController::class, 'destroy'])->middleware('feature:khusus,kelola_pengguna');

        // Pengguna (UC-04)
        Route::get('users', [CompanyUserController::class, 'index'])->middleware('feature:pengguna,view');
        Route::post('users/invitations', [CompanyUserController::class, 'invite'])->middleware('feature:khusus,kelola_pengguna');
        Route::delete('users/invitations/{id}', [CompanyUserController::class, 'revokeInvitation'])->middleware('feature:khusus,kelola_pengguna');
        Route::put('users/{id}/role', [CompanyUserController::class, 'changeRole'])->middleware('feature:khusus,kelola_pengguna');
        Route::put('users/{id}/status', [CompanyUserController::class, 'setStatus'])->middleware('feature:khusus,kelola_pengguna');

        // Log Aktivitas (UC-09)
        Route::get('activity-logs', [ActivityLogController::class, 'index'])->middleware('feature:khusus,lihat_log');
    });
});
