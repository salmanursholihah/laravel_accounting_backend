<?php

/**
 * B29: Pengajuan Anggaran (RAB) dengan persetujuan bertahap Akuntan lalu Owner (final).
 * Di-require dari dalam grup 'company.web' di routes/web/panel.php, sesudah batch27.php (jadi middleware dan awalan nama ikut).
 * Keputusan setujui/tolak hanya butuh hak 'view': siapa yang BOLEH memutuskan dijaga BudgetRequestService (role tahap, config/rab.php).
 */

use App\Http\Controllers\Web\Ledger\BudgetRequestAttachmentController;
use App\Http\Controllers\Web\Ledger\BudgetRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('buku-besar/pengajuan-anggaran')->name('ledger.budget-requests.')->group(function () {
    $c = BudgetRequestController::class;
    $f = 'pengajuan_anggaran';

    Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
    Route::get('baru', [$c, 'create'])->middleware("feature.web:{$f},create")->name('create');
    Route::post('/', [$c, 'store'])->middleware("feature.web:{$f},create")->name('store');
    Route::get('{id}', [$c, 'show'])->whereNumber('id')->middleware("feature.web:{$f},view")->name('show');
    Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('edit');
    Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('update');
    Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware("feature.web:{$f},delete")->name('destroy');

    Route::get('{id}/cetak', [$c, 'print'])->whereNumber('id')->middleware("feature.web:{$f},print")->name('print');
    Route::post('{id}/ajukan', [$c, 'submit'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('submit');
    Route::post('{id}/tarik', [$c, 'withdraw'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('withdraw');
    Route::post('{id}/setujui', [$c, 'approve'])->whereNumber('id')->middleware("feature.web:{$f},view")->name('approve');
    Route::post('{id}/tolak', [$c, 'reject'])->whereNumber('id')->middleware("feature.web:{$f},view")->name('reject');

    // Lampiran (step 2). Unduh cukup hak 'view'; tambah/hapus butuh 'update' lalu dicek lagi di service (pembuat/Owner, draft/ditolak).
    $a = BudgetRequestAttachmentController::class;
    Route::post('{id}/lampiran', [$a, 'store'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('attachments.store');
    Route::get('{id}/lampiran/{fileId}', [$a, 'download'])->whereNumber(['id', 'fileId'])->middleware("feature.web:{$f},view")->name('attachments.download');
    Route::delete('{id}/lampiran/{fileId}', [$a, 'destroy'])->whereNumber(['id', 'fileId'])->middleware("feature.web:{$f},update")->name('attachments.destroy');
});
