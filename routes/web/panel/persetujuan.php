<?php

use App\Http\Controllers\Web\Approvals\ApprovalInboxController;
use Illuminate\Support\Facades\Route;

/*
 * B22 (Batch B): Kotak Persetujuan. Di-require dari dalam grup panel (auth + company.web), seperti laporan.php.
 * Tanpa middleware feature.web: sama dengan API /api/v1/approvals. Isi kotak dibatasi per role oleh ApprovalService,
 * hak memutuskan dicek service, dan pengajuan perusahaan lain tidak terbaca (global scope perusahaan => 404).
 */
Route::prefix('persetujuan')->name('approvals.')->group(function () {
    $c = ApprovalInboxController::class;
    Route::get('/', [$c, 'index'])->name('index');
    Route::post('{id}/setujui', [$c, 'approve'])->whereNumber('id')->name('approve');
    Route::post('{id}/tolak', [$c, 'reject'])->whereNumber('id')->name('reject');
    Route::post('{id}/batal', [$c, 'cancel'])->whereNumber('id')->name('cancel');
});
