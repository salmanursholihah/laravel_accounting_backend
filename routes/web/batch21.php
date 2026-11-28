<?php

/**
 * B21 (Batch A): laporan keuangan dan operasional di panel Web (hanya baca).
 * Di-require dari dalam grup 'company.web' di routes/web/panel.php (oleh pasang_batch_a.php).
 * Hak mengikuti API: laporan_keuangan, umur_piutang, umur_utang, barang_per_gudang.
 */

use App\Http\Controllers\Web\Reports\AgingReportController;
use App\Http\Controllers\Web\Reports\FinancialReportController;
use App\Http\Controllers\Web\Reports\StockCardController;
use Illuminate\Support\Facades\Route;

Route::prefix('laporan')->name('reports.')->group(function () {
    $fin = FinancialReportController::class;
    Route::get('neraca', [$fin, 'balanceSheet'])->middleware('feature.web:laporan_keuangan,view')->name('balance-sheet');
    Route::get('laba-rugi', [$fin, 'incomeStatement'])->middleware('feature.web:laporan_keuangan,view')->name('income-statement');
    Route::get('neraca-saldo', [$fin, 'trialBalance'])->middleware('feature.web:laporan_keuangan,view')->name('trial-balance');
    Route::get('buku-besar', [$fin, 'generalLedger'])->middleware('feature.web:laporan_keuangan,view')->name('general-ledger');
    Route::get('arus-kas', [$fin, 'cashFlow'])->middleware('feature.web:laporan_keuangan,view')->name('cash-flow');

    $age = AgingReportController::class;
    Route::get('umur-piutang', [$age, 'receivables'])->middleware('feature.web:umur_piutang,view')->name('ar-aging');
    Route::get('umur-utang', [$age, 'payables'])->middleware('feature.web:umur_utang,view')->name('ap-aging');

    Route::get('kartu-stok', [StockCardController::class, 'index'])->middleware('feature.web:barang_per_gudang,view')->name('stock-card');
});
