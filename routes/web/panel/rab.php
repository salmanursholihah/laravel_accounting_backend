<?php

/**
 * B29: Pengajuan Anggaran (RAB) dengan persetujuan bertahap Akuntan lalu Owner (final).
 * Di-require dari dalam grup 'company.web' di routes/web/panel.php, sesudah kalender-ebanking.php (jadi middleware dan awalan nama ikut).
 * Keputusan setujui/tolak hanya butuh hak 'view': siapa yang BOLEH memutuskan dijaga BudgetRequestService (role tahap, config/rab.php).
 */

use App\Http\Controllers\Web\Ledger\BudgetRequestAttachmentController;
use App\Http\Controllers\Web\Ledger\BudgetDeadlineController;
use App\Http\Controllers\Web\Ledger\BudgetMonthlyController;
use App\Http\Controllers\Web\Ledger\BudgetPlanController;
use App\Http\Controllers\Web\Ledger\BudgetRequestController;
use App\Http\Controllers\Web\Settings\DivisionController;
use Illuminate\Support\Facades\Route;

// B30 tahap 1: RAB Tahunan berbasis item. Persetujuan, lampiran, tarik, dan cetak memakai route pengajuan-anggaran di atas (id yang sama).
Route::prefix('buku-besar/rab-tahunan')->name('ledger.budget-plans.')->group(function () {
    $c = BudgetPlanController::class;
    $f = 'pengajuan_anggaran';

    Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
    Route::get('baru', [$c, 'create'])->middleware("feature.web:{$f},create")->name('create');
    Route::post('/', [$c, 'store'])->middleware("feature.web:{$f},create")->name('store');
    Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('edit');
    Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('update');
    // Kode akun diisi penyetuju yang sedang bergiliran; hak sebenarnya dijaga BudgetPlanService::canAssign.
    // B30 tahap 5: revisi RAB Tahunan final (membuat draft revisi). Aturan item terkunci dijaga BudgetPlanRevision.
    Route::post('{id}/revisi', [$c, 'revise'])->whereNumber('id')->middleware("feature.web:{$f},create")->name('revise');
    Route::put('{id}/kode-akun', [$c, 'assignAccounts'])->whereNumber('id')->middleware("feature.web:{$f},view")->name('assign');
});

// B30 tahap 2: RAB Bulanan (item dari RAB Tahunan final, sekali pakai, dan item di luar RAB).
Route::prefix('buku-besar/rab-bulanan')->name('ledger.budget-monthly.')->group(function () {
    $c = BudgetMonthlyController::class;
    $f = 'pengajuan_anggaran';

    Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
    Route::get('baru', [$c, 'create'])->middleware("feature.web:{$f},create")->name('create');
    Route::post('/', [$c, 'store'])->middleware("feature.web:{$f},create")->name('store');
    Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('edit');
    Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('update');
});

// B30 tahap 1: Divisi (fitur RBAC `pengguna`).
Route::prefix('pengaturan/divisi')->name('settings.divisions.')->group(function () {
    $c = DivisionController::class;
    $f = 'pengguna';

    Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
    Route::post('/', [$c, 'store'])->middleware("feature.web:{$f},create")->name('store');
    Route::put('anggota', [$c, 'assign'])->middleware("feature.web:{$f},update")->name('assign');
    Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('update');
    Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware("feature.web:{$f},delete")->name('destroy');
});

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

// B31 tahap 1: penutupan usulan RAB per tahun. Hak dasar 'pengajuan_anggaran'; siapa yang boleh mengatur dijaga BudgetDeadlineService::mayManage (config rab.penutupan.pengelola).
Route::prefix('buku-besar/penutupan-usulan-rab')->name('ledger.budget-deadlines.')->group(function () {
    $c = BudgetDeadlineController::class;
    $f = 'pengajuan_anggaran';

    Route::get('/', [$c, 'index'])->middleware("feature.web:{$f},view")->name('index');
    Route::post('/', [$c, 'save'])->middleware("feature.web:{$f},update")->name('save');
    Route::post('buka-kembali', [$c, 'reopen'])->middleware("feature.web:{$f},update")->name('reopen');
    Route::delete('buka-kembali/{id}', [$c, 'revoke'])->whereNumber('id')->middleware("feature.web:{$f},update")->name('revoke');
});


require __DIR__ . '/rab-rekap.php';
