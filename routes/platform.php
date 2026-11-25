<?php

use App\Http\Controllers\Api\Platform\AuthController;
use App\Http\Controllers\Api\Platform\CompanyController;
use App\Http\Controllers\Api\Platform\SettingsController;
use Illuminate\Support\Facades\Route;

// Publik: login (dibatasi 5x per menit per email dan IP)
Route::prefix('api/v1/auth')->middleware('api')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
});

Route::prefix('api/v1')->middleware(['api', 'auth:sanctum'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    // Tanpa konteks perusahaan
    Route::get('me/companies', [CompanyController::class, 'mine']);
    Route::post('companies', [CompanyController::class, 'store']);
    Route::post('session/company', [CompanyController::class, 'select']);

    // Wajib ada perusahaan aktif (header X-Company-Id atau session)
    Route::middleware('company')->group(function () {
        Route::get('company', [CompanyController::class, 'show']);
        Route::get('company/permissions', [CompanyController::class, 'permissions']);

        Route::get('settings', [SettingsController::class, 'show'])->middleware('feature:preferensi,view');
        Route::put('settings', [SettingsController::class, 'update'])->middleware('feature:khusus,ubah_preferensi');
    });
});
