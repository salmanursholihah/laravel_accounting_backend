<?php

/**
 * B17: Anggaran, Monitor Anggaran, Transfer Anggaran, Transaksi Favorit, Kategori Aset Tetap Pajak, Email Faktur Pajak.
 * Di-require dari dalam grup 'company.web' di routes/web/panel.php (oleh pasang_batch17.php), jadi middleware dan awalan nama ikut.
 */

use App\Http\Controllers\Web\Ledger\BudgetController;
use App\Http\Controllers\Web\Ledger\BudgetMonitorController;
use App\Http\Controllers\Web\Ledger\BudgetTransferController;
use App\Http\Controllers\Web\Ledger\FavoriteTransactionController;
use App\Http\Controllers\Web\Tax\TaxAssetCategoryController;
use App\Http\Controllers\Web\Tax\TaxInvoiceEmailController;
use Illuminate\Support\Facades\Route;

$crud = function (string $prefix, string $name, string $controller, string $fitur) {
    Route::prefix($prefix)->name($name . '.')->group(function () use ($controller, $fitur) {
        Route::get('/', [$controller, 'index'])->middleware("feature.web:{$fitur},view")->name('index');
        Route::get('baru', [$controller, 'create'])->middleware("feature.web:{$fitur},create")->name('create');
        Route::post('/', [$controller, 'store'])->middleware("feature.web:{$fitur},create")->name('store');
        Route::get('{id}/ubah', [$controller, 'edit'])->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('edit');
        Route::put('{id}', [$controller, 'update'])->whereNumber('id')->middleware("feature.web:{$fitur},update")->name('update');
        Route::delete('{id}', [$controller, 'destroy'])->whereNumber('id')->middleware("feature.web:{$fitur},delete")->name('destroy');
    });
};

$crud('buku-besar/anggaran', 'ledger.budgets', BudgetController::class, 'anggaran');
$crud('perusahaan/transaksi-favorit', 'company.favorites', FavoriteTransactionController::class, 'transaksi_favorit');
$crud('pajak/kategori-aset-tetap', 'tax.asset-categories', TaxAssetCategoryController::class, 'kategori_aset_tetap_pajak');

Route::get('buku-besar/monitor-anggaran', [BudgetMonitorController::class, 'index'])->middleware('feature.web:monitor_anggaran,view')->name('ledger.budget-monitor');

Route::prefix('buku-besar/transfer-anggaran')->name('ledger.budget-transfers.')->group(function () {
    $c = BudgetTransferController::class;
    Route::get('/', [$c, 'index'])->middleware('feature.web:transfer_anggaran,view')->name('index');
    Route::get('baru', [$c, 'create'])->middleware('feature.web:transfer_anggaran,create')->name('create');
    Route::post('/', [$c, 'store'])->middleware('feature.web:transfer_anggaran,create')->name('store');
    Route::post('{id}/batal', [$c, 'cancel'])->whereNumber('id')->middleware('feature.web:transfer_anggaran,delete')->name('cancel');
});

Route::prefix('pajak/email-faktur')->name('tax.invoice-emails.')->group(function () {
    $c = TaxInvoiceEmailController::class;
    Route::get('/', [$c, 'index'])->middleware('feature.web:email_faktur_pajak,view')->name('index');
    Route::get('baru', [$c, 'create'])->middleware('feature.web:email_faktur_pajak,create')->name('create');
    Route::post('/', [$c, 'store'])->middleware('feature.web:email_faktur_pajak,create')->name('store');
});
