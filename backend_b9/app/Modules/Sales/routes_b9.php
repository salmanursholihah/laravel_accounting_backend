<?php

use App\Modules\Accounting\Http\Controllers\VatReturnController;
use App\Modules\Sales\Http\Controllers\B9MasterController as M;
use App\Modules\Sales\Http\Controllers\CommissionController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(['api', 'auth:sanctum', 'company'])->group(function () {
    $masters = ['commission-rules' => 'komisi_penjual', 'sales-targets' => 'target_penjualan', 'print-templates' => 'desain_cetakan'];
    // desain bawaan per jenis dokumen (didaftarkan sebelum {id})
    Route::get('print-templates/default/{docType}', [M::class, 'defaultTemplate'])->middleware('feature:desain_cetakan,view');
    foreach ($masters as $uri => $fitur) {
        Route::get($uri, [M::class, 'index'])->defaults('res', $uri)->middleware("feature:{$fitur},view");
        Route::post($uri, [M::class, 'store'])->defaults('res', $uri)->middleware("feature:{$fitur},create");
        Route::get("{$uri}/{id}", [M::class, 'show'])->defaults('res', $uri)->whereNumber('id')->middleware("feature:{$fitur},view");
        Route::put("{$uri}/{id}", [M::class, 'update'])->defaults('res', $uri)->whereNumber('id')->middleware("feature:{$fitur},update");
        Route::delete("{$uri}/{id}", [M::class, 'destroy'])->defaults('res', $uri)->whereNumber('id')->middleware("feature:{$fitur},delete");
    }

    // Komisi dan Target
    Route::post('commissions/calculate', [CommissionController::class, 'calculate'])->middleware('feature:komisi_penjual,create');
    Route::get('commissions', [CommissionController::class, 'index'])->middleware('feature:komisi_penjual,view');
    Route::put('sales-invoices/{id}/salesperson', [CommissionController::class, 'setSalesperson'])->whereNumber('id')->middleware('feature:komisi_penjual,update');
    Route::get('sales-targets/{id}/achievement', [CommissionController::class, 'achievement'])->whereNumber('id')->middleware('feature:target_penjualan,view');

    // SPT PPN / PPnBM (rekap dari jurnal)
    Route::get('reports/spt-ppn', VatReturnController::class)->middleware('feature:spt_ppn_ppnbm,view');
});
