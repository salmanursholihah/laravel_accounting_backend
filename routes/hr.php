<?php

use App\Http\Controllers\Api\Hr\ContactController;
use App\Http\Controllers\Api\Hr\EmployeeController;
use App\Http\Controllers\Api\Hr\PayrollRunController;
use App\Http\Controllers\Api\Hr\RecurringController;
use App\Http\Controllers\Api\Hr\SalaryComponentController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(['api', 'auth:sanctum', 'company'])->group(function () {
    // Posting/Void Pencatatan Gaji: POST documents/payroll_run/{id}/post|void
    $crud = [
        ['contacts', ContactController::class, 'kontak'],              // UC-10 (Kontak)
        ['employees', EmployeeController::class, 'karyawan'],           // UC-11
        ['salary-components', SalaryComponentController::class, 'gaji_tunjangan'],
        ['payroll-runs', PayrollRunController::class, 'pencatatan_gaji'], // UC-19 (draft)
        ['recurring-templates', RecurringController::class, 'transaksi_berulang'], // UC-12
    ];
    foreach ($crud as [$path, $ctl, $feat]) {
        Route::get($path, [$ctl, 'index'])->middleware("feature:{$feat},view");
        Route::post($path, [$ctl, 'store'])->middleware("feature:{$feat},create");
        Route::get("{$path}/{id}", [$ctl, 'show'])->whereNumber('id')->middleware("feature:{$feat},view");
        Route::put("{$path}/{id}", [$ctl, 'update'])->whereNumber('id')->middleware("feature:{$feat},update");
        Route::delete("{$path}/{id}", [$ctl, 'destroy'])->whereNumber('id')->middleware("feature:{$feat},delete");
    }
    Route::post('recurring-templates/{id}/run', [RecurringController::class, 'run'])->whereNumber('id')->middleware('feature:transaksi_berulang,update');
});
