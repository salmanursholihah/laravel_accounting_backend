<?php

/**
 * Batch 4: ekspor PDF dan Excel laporan (hanya baca).
 * Di-require dari dalam grup 'company.web' di routes/web/panel.php (oleh pasang_batch_4.php).
 * Hak akses sama dengan halaman laporannya (feature.web:{fitur},view).
 * URL: /panel/laporan/ekspor/{laporan}/{pdf|xlsx}?{filter yang sama dengan halaman laporan}
 */

use App\Http\Controllers\Web\Reports\ReportExportController;
use Illuminate\Support\Facades\Route;

Route::prefix('laporan/ekspor')->name('reports.export.')->group(function () {
    foreach (ReportExportController::REPORTS as $slug => $def) {
        Route::get("{$slug}/{format}", ReportExportController::class)
            ->defaults('report', $slug)
            ->where('format', 'pdf|xlsx')
            ->middleware("feature.web:{$def['fitur']},view")
            ->name($slug);
    }
});
