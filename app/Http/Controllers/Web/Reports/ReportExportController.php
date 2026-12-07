<?php

namespace App\Http\Controllers\Web\Reports;

use App\Http\Controllers\Controller;
use App\Support\Web\Reports\ReportExporter;
use App\Support\Web\Reports\ReportTableParser;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Batch 4: ekspor PDF dan Excel untuk laporan panel Web.
 *
 * Cara kerja: tiap laporan tetap dihitung oleh controller aslinya (filter, hak akses, dan angka sama persis dengan layar).
 * Controller ini memanggil aksi laporan itu, mengambil HTML bagian "content", lalu mengubah tabelnya menjadi PDF atau Excel.
 * Hak akses ditegakkan oleh middleware route (lihat routes/web/panel/laporan-ekspor.php), sama dengan halaman laporannya.
 */
class ReportExportController extends Controller
{
    /**
     * Batas baris agar server tidak kehabisan memori (memori puncak DomPDF diukur: 1.000 baris x 8 kolom = sekitar 260 MB, 1.500 baris sudah melewati 512 MB).
     * Excel lebih longgar karena tidak dirender per halaman.
     */
    private const MAX_ROWS = ['pdf' => 1000, 'xlsx' => 10000];

    /** slug => laporan. 'paged' = laporan berkursor, semua halaman digabung. */
    public const REPORTS = [
        'neraca' => ['controller' => FinancialReportController::class, 'method' => 'balanceSheet', 'judul' => 'Neraca', 'paged' => false, 'fitur' => 'laporan_keuangan'],
        'laba-rugi' => ['controller' => FinancialReportController::class, 'method' => 'incomeStatement', 'judul' => 'Laba Rugi', 'paged' => false, 'fitur' => 'laporan_keuangan'],
        'neraca-saldo' => ['controller' => FinancialReportController::class, 'method' => 'trialBalance', 'judul' => 'Neraca Saldo', 'paged' => false, 'fitur' => 'laporan_keuangan'],
        'buku-besar' => ['controller' => FinancialReportController::class, 'method' => 'generalLedger', 'judul' => 'Buku Besar', 'paged' => true, 'fitur' => 'laporan_keuangan'],
        'arus-kas' => ['controller' => FinancialReportController::class, 'method' => 'cashFlow', 'judul' => 'Arus Kas', 'paged' => false, 'fitur' => 'laporan_keuangan'],
        'umur-piutang' => ['controller' => AgingReportController::class, 'method' => 'receivables', 'judul' => 'Umur Piutang', 'paged' => false, 'fitur' => 'umur_piutang'],
        'umur-utang' => ['controller' => AgingReportController::class, 'method' => 'payables', 'judul' => 'Umur Utang', 'paged' => false, 'fitur' => 'umur_utang'],
        'histori-akun' => ['controller' => ReportController::class, 'method' => 'accountHistory', 'judul' => 'Histori Akun', 'paged' => true, 'fitur' => 'histori_akun'],
    ];

    public function __invoke(Request $request, string $format, string $report): Response
    {
        $def = self::REPORTS[$report] ?? null;
        abort_if($def === null || ! in_array($format, ['pdf', 'xlsx'], true), 404);

        $this->raiseLimits();
        $controller = app($def['controller']);
        $max = self::MAX_ROWS[$format];

        $doc = null;
        $cursor = null;
        $seen = [];
        $dipotong = false;

        for ($page = 0; $page < 500; $page++) {
            if ($def['paged']) {
                $request->merge(['cursor' => $cursor]);
            }
            $view = app()->call([$controller, $def['method']], ['request' => $request]);
            abort_unless($view instanceof View, 500, 'Laporan tidak bisa diekspor.');

            $parsed = ReportTableParser::parse((string) ($view->renderSections()['content'] ?? ''));

            if ($doc === null) {
                $doc = $parsed;
            } elseif (isset($parsed['tables'][0], $doc['tables'][0])) {
                array_push($doc['tables'][0]['rows'], ...$parsed['tables'][0]['rows']);
            }

            if (! $def['paged']) {
                break;
            }
            $data = $view->getData()['data'] ?? null;
            $cursor = is_array($data) ? ($data['next_cursor'] ?? null) : null;
            if ($cursor === null || isset($seen[(string) $cursor])) {
                break;
            }
            $seen[(string) $cursor] = true;
            if (($doc['tables'][0]['rows'] ?? []) !== [] && count($doc['tables'][0]['rows']) >= $max) {
                $dipotong = true;
                break;
            }
        }

        $doc ??= ['notes' => [], 'tables' => []];
        foreach ($doc['tables'] as $i => $t) {
            if (count($t['rows']) > $max) {
                $doc['tables'][$i]['rows'] = array_slice($t['rows'], 0, $max);
                $dipotong = true;
            }
        }
        if ($dipotong) {
            $doc['notes'][] = 'Data dipotong pada ' . number_format($max, 0, ',', '.') . ' baris. Persempit rentang tanggal' . ($format === 'pdf' ? ' atau pilih ekspor Excel.' : '.');
        }
        if ($doc['tables'] === []) {
            abort(422, 'Tidak ada data untuk diekspor. Atur filter laporan lalu coba lagi.');
        }

        $company = (string) (ViewFacade::shared('activeCompany')?->nama ?? '');
        $by = (string) ($request->user()?->name ?? '');
        $name = Str::slug($report . '-' . $company) . '-' . now()->format('Ymd');

        if ($format === 'pdf') {
            return response(ReportExporter::pdf($doc, $company, $def['judul'], $by), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "inline; filename=\"{$name}.pdf\"",
            ]);
        }

        return response(ReportExporter::xlsx($doc, $company, $def['judul'], $by), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$name}.xlsx\"",
        ]);
    }

    private function raiseLimits(): void
    {
        @set_time_limit(180);
        $cur = ini_get('memory_limit');
        if ($cur !== false && $cur !== '-1') {
            $bytes = (int) $cur * match (strtoupper(substr($cur, -1))) {
                'G' => 1024 ** 3,
                'M' => 1024 ** 2,
                'K' => 1024,
                default => 1,
            };
            if ($bytes < 512 * 1024 ** 2) {
                @ini_set('memory_limit', '512M');
            }
        }
    }
}
