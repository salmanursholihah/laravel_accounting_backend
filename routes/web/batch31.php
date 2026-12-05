<?php

/**
 * B31 tahap 3: Rekap gabungan RAB Tahunan final (hanya baca) + ekspor Excel/PDF.
 * Di-require dari dalam grup 'company.web' (lihat catatan titik sambung di akhir routes/web/batch29.php).
 * Hak: lihat = 'pengajuan_anggaran,view'; ekspor = 'pengajuan_anggaran,print' (Kasir tidak punya).
 */

use App\Http\Controllers\Web\Ledger\BudgetRecapController;
use Illuminate\Support\Facades\Route;

Route::prefix('buku-besar/rekap-rab')->name('ledger.budget-recap.')->group(function () {
    $c = BudgetRecapController::class;
    $f = BudgetRecapController::FITUR;

    Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
    Route::get('excel', [$c, 'excel'])->middleware("feature.web:{$f},print")->name('excel');
    Route::get('pdf', [$c, 'pdf'])->middleware("feature.web:{$f},print")->name('pdf');
});
