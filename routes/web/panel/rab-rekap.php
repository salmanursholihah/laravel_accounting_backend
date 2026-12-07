<?php

/**
 * B31 tahap 3: Rekap gabungan RAB Tahunan final (hanya baca) + ekspor Excel/PDF.
 * Di-require dari dalam grup 'company.web' (lihat catatan titik sambung di akhir routes/web/panel/rab.php).
 * Batch E: Excel per dokumen RAB (Tahunan, Bulanan, ringkas), hak 'pengajuan_anggaran,print' seperti cetak PDF.
 * Hak: lihat = 'pengajuan_anggaran,view'; ekspor = 'pengajuan_anggaran,print' (Kasir tidak punya).
 */

use App\Http\Controllers\Web\Ledger\BudgetRecapController;
use App\Http\Controllers\Web\Ledger\BudgetRequestExcelController;
use Illuminate\Support\Facades\Route;

Route::prefix('buku-besar/rekap-rab')->name('ledger.budget-recap.')->group(function () {
    $c = BudgetRecapController::class;
    $f = BudgetRecapController::FITUR;

    Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
    Route::get('excel', [$c, 'excel'])->middleware("feature.web:{$f},print")->name('excel');
    Route::get('pdf', [$c, 'pdf'])->middleware("feature.web:{$f},print")->name('pdf');
});

// Batch E: unduh Excel satu dokumen RAB (id yang sama dengan cetak PDF di rab.php).
Route::get('buku-besar/pengajuan-anggaran/{id}/excel', BudgetRequestExcelController::class)
    ->whereNumber('id')
    ->middleware('feature.web:' . BudgetRequestExcelController::FITUR . ',print')
    ->name('ledger.budget-requests.excel');
