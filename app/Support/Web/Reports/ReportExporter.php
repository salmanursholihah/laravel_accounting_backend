<?php

namespace App\Support\Web\Reports;

use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Batch 4: membuat berkas PDF (DomPDF) dan Excel (PhpSpreadsheet) dari hasil ReportTableParser.
 *
 * @phpstan-type Cell array{t:string,r:bool}
 * @phpstan-type Doc array{notes: list<string>, tables: list<array{head: list<Cell>, rows: list<array{cls:string, cells: list<Cell>}>}>}
 */
final class ReportExporter
{
    /** Jumlah kolom tertinggi di semua tabel. */
    public static function columns(array $doc): int
    {
        $n = 1;
        foreach ($doc['tables'] as $t) {
            $n = max($n, count($t['head']));
            foreach ($t['rows'] as $r) {
                $n = max($n, count($r['cells']));
            }
        }

        return $n;
    }

    public static function pdf(array $doc, string $company, string $title, string $printedBy): string
    {
        $cols = self::columns($doc);
        $html = view('pages.reports.export-pdf', [
            'company' => $company, 'title' => $title, 'notes' => $doc['notes'], 'tables' => $doc['tables'], 'cols' => $cols,
        ])->render();

        $tmp = storage_path('app/dompdf');
        if (! is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }
        $o = new Options();
        $o->set('isRemoteEnabled', false);
        $o->set('defaultFont', 'DejaVu Sans');
        $o->set('tempDir', $tmp);
        $o->set('fontCache', $tmp);
        $o->set('chroot', base_path());

        $pdf = new Dompdf($o);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', $cols > 6 ? 'landscape' : 'portrait');
        $pdf->render();

        // Nomor halaman dan keterangan cetak di kaki setiap halaman.
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $w = $canvas->get_width();
        $h = $canvas->get_height();
        $canvas->page_text($w - 110, $h - 26, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.5, [0.4, 0.4, 0.4]);
        $canvas->page_text(36, $h - 26, 'Dicetak ' . now()->format('d/m/Y H:i') . ' oleh ' . $printedBy, $font, 7.5, [0.4, 0.4, 0.4]);

        return (string) $pdf->output();
    }

    public static function xlsx(array $doc, string $company, string $title, string $printedBy): string
    {
        $ss = new Spreadsheet();
        $ws = $ss->getActiveSheet();
        $ws->setTitle(self::sheetTitle($title));
        $cols = self::columns($doc);
        $last = Coordinate::stringFromColumnIndex($cols);

        $r = 1;
        $ws->setCellValue("A{$r}", $company);
        $ws->getStyle("A{$r}")->getFont()->setBold(true)->setSize(14);
        $r++;
        $ws->setCellValue("A{$r}", $title);
        $ws->getStyle("A{$r}")->getFont()->setBold(true)->setSize(12);
        $r++;
        foreach ($doc['notes'] as $note) {
            $ws->setCellValueExplicit("A{$r}", $note, DataType::TYPE_STRING);
            $r++;
        }
        $r++;

        $width = array_fill(1, $cols, 8.0);
        $firstHeaderRow = null;

        foreach ($doc['tables'] as $t) {
            // Format angka per kolom: kolom disebut angka bila ada sel rata kanan yang isinya angka.
            $fmt = [];
            foreach ($t['rows'] as $row) {
                foreach ($row['cells'] as $i => $c) {
                    $num = $c['r'] ? ReportTableParser::number($c['t']) : null;
                    if ($num !== null) {
                        $f = $fmt[$i] ?? ['dec' => 0, 'pct' => true];
                        $fmt[$i] = ['dec' => max($f['dec'], $num['dec']), 'pct' => $f['pct'] && $num['pct']];
                    }
                }
            }

            $headRow = null;
            if ($t['head'] !== []) {
                $headRow = $r;
                $firstHeaderRow ??= $r;
                foreach ($t['head'] as $i => $c) {
                    $ws->setCellValueExplicit(Coordinate::stringFromColumnIndex($i + 1) . $r, $c['t'], DataType::TYPE_STRING);
                    $width[$i + 1] = max($width[$i + 1] ?? 8.0, mb_strlen($c['t']) + 2);
                }
                $st = $ws->getStyle("A{$r}:{$last}{$r}");
                $st->getFont()->setBold(true);
                $st->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE8ECEA');
                $r++;
            }
            $from = $r;
            $bold = [];

            foreach ($t['rows'] as $row) {
                foreach ($row['cells'] as $i => $c) {
                    $coord = Coordinate::stringFromColumnIndex($i + 1) . $r;
                    $num = isset($fmt[$i]) && $c['r'] ? ReportTableParser::number($c['t']) : null;
                    if ($num !== null) {
                        $ws->setCellValueExplicit($coord, ($num['pct'] && $fmt[$i]['pct']) ? $num['v'] / 100 : $num['v'], DataType::TYPE_NUMERIC);
                        $width[$i + 1] = max($width[$i + 1] ?? 8.0, 16.0);
                    } elseif ($c['t'] !== '') {
                        $ws->setCellValueExplicit($coord, $c['t'], DataType::TYPE_STRING);
                        if ($row['cls'] !== 'sec') {
                            $width[$i + 1] = max($width[$i + 1] ?? 8.0, min(60.0, mb_strlen($c['t']) + 2));
                        }
                    }
                }
                if ($row['cls'] !== '') {
                    $bold[] = ['row' => $r, 'tot' => $row['cls'] === 'tot'];
                }
                $r++;
            }
            $to = $r - 1;

            foreach ($fmt as $i => $f) {
                $col = Coordinate::stringFromColumnIndex($i + 1);
                $code = $f['pct'] ? '0.0%' : ($f['dec'] > 0 ? '#,##0.' . str_repeat('0', min(4, $f['dec'])) : '#,##0');
                if ($to >= $from) {
                    $ws->getStyle("{$col}{$from}:{$col}{$to}")->getNumberFormat()->setFormatCode($code);
                    $ws->getStyle("{$col}{$from}:{$col}{$to}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
                if ($headRow !== null) {
                    $ws->getStyle("{$col}{$headRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
            }
            foreach ($bold as $b) {
                $st = $ws->getStyle("A{$b['row']}:{$last}{$b['row']}");
                $st->getFont()->setBold(true);
                if ($b['tot']) {
                    $st->getBorders()->getTop()->setBorderStyle('thin');
                }
            }
            $r++;
        }

        $ws->setCellValueExplicit("A{$r}", 'Dicetak ' . now()->format('d/m/Y H:i') . ' oleh ' . $printedBy, DataType::TYPE_STRING);
        $ws->getStyle("A{$r}")->getFont()->setItalic(true)->setSize(9);

        foreach ($width as $i => $wd) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(min(60.0, $wd));
        }
        if (count($doc['tables']) === 1 && $firstHeaderRow !== null) {
            $ws->freezePane('A' . ($firstHeaderRow + 1));
        }
        $ws->getPageSetup()->setOrientation($cols > 6 ? 'landscape' : 'portrait');
        $ps = $ws->getPageSetup();
        if (method_exists($ps, 'setFitToPage')) {
            $ps->setFitToPage(true);
        }
        $ps->setFitToWidth(1);
        $ps->setFitToHeight(0);

        $file = tempnam(sys_get_temp_dir(), 'rpt');
        try {
            (new Xlsx($ss))->save($file);
            $bin = (string) file_get_contents($file);
        } finally {
            @unlink($file);
            $ss->disconnectWorksheets();
        }

        return $bin;
    }

    /** Nama sheet Excel: maks 31 karakter dan tanpa karakter terlarang. */
    private static function sheetTitle(string $title): string
    {
        $t = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $title));

        return mb_substr($t === '' ? 'Laporan' : $t, 0, 31);
    }
}
