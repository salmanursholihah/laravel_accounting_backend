<?php

namespace App\Services\Ledger\Budgets;

use App\Models\User;
use App\Services\Platform\Tenancy\CurrentCompany;
use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;
use ZipArchive;

/**
 * Ekspor Rekap RAB: PDF (DomPDF, sama dengan cetak RAB) dan XLSX (ditulis sendiri lewat ZipArchive, TANPA paket composer baru).
 */
class BudgetRecapExport
{
    public function __construct(private CurrentCompany $current)
    {
    }

    public function filename(int $tahun, string $ext): string
    {
        return "Rekap-RAB-{$tahun}.{$ext}";
    }

    public function pdf(array $r, User $by, ?string $divisiLabel): string
    {
        $html = view('pages.budget-recap.print', [
            'r' => $r, 'bulan' => BudgetRecapService::BULAN, 'perusahaan' => $this->current->company()->nama,
            'divisiLabel' => $divisiLabel, 'dicetak_oleh' => $by->name,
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
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 26, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.5, [0.4, 0.4, 0.4]);
        $canvas->page_text(36, $canvas->get_height() - 26, 'Dicetak ' . now()->format('d/m/Y H:i') . ' oleh ' . $by->name, $font, 7.5, [0.4, 0.4, 0.4]);

        return (string) $pdf->output();
    }

    /** Menulis berkas .xlsx sementara dan mengembalikan path-nya (hapus setelah dikirim). */
    public function xlsx(array $r): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP zip belum aktif, ekspor Excel tidak bisa dibuat.');
        }
        $T = fn ($v, $s = 0) => ['t', (string) $v, $s];
        $N = fn ($v, $s = 2) => ['n', (string) $v, $s];

        // Sheet 1: per divisi
        $s1 = [[$T("Rekap RAB Tahunan {$r['tahun']} (hanya yang final)", 1)], []];
        $s1[] = [$T('Kode', 1), $T('Divisi', 1), $T('Nomor RAB', 1), $T('Item', 1), $T('Subtotal', 1), $T('Cadangan %', 1), $T('Cadangan', 1), $T('Total', 1)];
        foreach ($r['divisi'] as $d) {
            $s1[] = [$T($d['kode']), $T($d['nama']), $T($d['nomor'] ?? ''), $N($d['item'], 0), $N($d['subtotal']), $N($d['persen']), $N($d['cadangan']), $N($d['grand'])];
        }
        $s1[] = [$T('TOTAL', 1), $T(''), $T(''), $T(''), $N($r['total']['subtotal'], 3), $T(''), $N($r['total']['cadangan'], 3), $N($r['total']['grand'], 3)];

        // Sheet 2: per kategori
        $s2 = [[$T('Per kategori (semua divisi dalam rekap, tanpa cadangan)', 1)], [], [$T('Kategori', 1), $T('Item', 1), $T('Subtotal', 1)]];
        foreach ($r['kategori'] as $k) {
            $s2[] = [$T($k['kategori']), $N($k['item'], 0), $N($k['subtotal'])];
        }

        // Sheet 3: matriks per bulan
        $head = [$T('Divisi', 1)];
        foreach (BudgetRecapService::BULAN as $nm) {
            $head[] = $T($nm, 1);
        }
        $head[] = $T('Tanpa bulan', 1);
        $head[] = $T('Total', 1);
        $s3 = [[$T('Per bulan rencana (nilai item, tanpa cadangan)', 1)], [], $head];
        foreach ($r['bulan'] as $b) {
            $row = [$T("{$b['kode']} - {$b['nama']}")];
            for ($m = 1; $m <= 12; $m++) {
                $row[] = $N($b['nilai'][$m]);
            }
            $row[] = $N($b['nilai'][0]);
            $row[] = $N($b['total']);
            $s3[] = $row;
        }
        $tot = [$T('TOTAL', 1)];
        for ($m = 1; $m <= 12; $m++) {
            $tot[] = $N($r['total_bulan'][$m], 3);
        }
        $tot[] = $N($r['total_bulan'][0], 3);
        $tot[] = $N($r['total']['subtotal'], 3);
        $s3[] = $tot;

        // Sheet 4: belum final
        $s4 = [[$T('Divisi aktif yang belum punya RAB Tahunan final', 1)], [], [$T('Kode', 1), $T('Divisi', 1), $T('Status', 1), $T('Nomor', 1), $T('Tenggat usulan', 1)]];
        foreach ($r['belum'] as $b) {
            $s4[] = [$T($b['kode']), $T($b['nama']), $T($b['label']), $T($b['nomor'] ?? ''), $T($b['tenggat'] ?? '')];
        }

        $sheets = ['Per Divisi' => $s1, 'Per Kategori' => $s2, 'Per Bulan' => $s3, 'Belum Final' => $s4];

        $path = tempnam(sys_get_temp_dir(), 'rekaprab');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Berkas Excel sementara tidak bisa dibuat.');
        }
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

        $types = $x . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $wbSheets = '';
        $wbRels = '';
        $i = 0;
        foreach ($sheets as $name => $rows) {
            $i++;
            $types .= "<Override PartName=\"/xl/worksheets/sheet{$i}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $wbSheets .= "<sheet name=\"{$name}\" sheetId=\"{$i}\" r:id=\"rId{$i}\"/>";
            $wbRels .= "<Relationship Id=\"rId{$i}\" Type=\"{$rel}/worksheet\" Target=\"worksheets/sheet{$i}.xml\"/>";
            $zip->addFromString("xl/worksheets/sheet{$i}.xml", $this->sheetXml($rows, $x, $ns));
        }
        $types .= '</Types>';
        $zip->addFromString('[Content_Types].xml', $types);
        $zip->addFromString('_rels/.rels', $x . "<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"{$rel}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
        $zip->addFromString('xl/workbook.xml', $x . "<workbook xmlns=\"{$ns}\" xmlns:r=\"{$rel}\"><sheets>{$wbSheets}</sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', $x . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $wbRels . '<Relationship Id="rId' . ($i + 1) . "\" Type=\"{$rel}/styles\" Target=\"styles.xml\"/></Relationships>");
        $zip->addFromString('xl/styles.xml', $x . "<styleSheet xmlns=\"{$ns}\"><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"2\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill></fills><borders count=\"1\"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count=\"1\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\"/></cellStyleXfs><cellXfs count=\"4\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\"/><xf numFmtId=\"0\" fontId=\"1\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyFont=\"1\"/><xf numFmtId=\"4\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyNumberFormat=\"1\"/><xf numFmtId=\"4\" fontId=\"1\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyFont=\"1\" applyNumberFormat=\"1\"/></cellXfs><cellStyles count=\"1\"><cellStyle name=\"Normal\" xfId=\"0\" builtinId=\"0\"/></cellStyles></styleSheet>");
        $zip->close();

        return $path;
    }

    /** @param list<list<array{0:string,1:string,2:int}>> $rows */
    private function sheetXml(array $rows, string $x, string $ns): string
    {
        $xml = $x . "<worksheet xmlns=\"{$ns}\"><cols><col min=\"1\" max=\"1\" width=\"36\" customWidth=\"1\"/><col min=\"2\" max=\"16\" width=\"18\" customWidth=\"1\"/></cols><sheetData>";
        foreach ($rows as $ri => $cells) {
            $n = $ri + 1;
            $xml .= "<row r=\"{$n}\">";
            foreach ($cells as $ci => [$type, $val, $style]) {
                $ref = chr(65 + $ci) . $n;
                if ($type === 'n' && is_numeric($val)) {
                    $num = str_contains($val, '.') ? rtrim(rtrim($val, '0'), '.') : $val;
                    $xml .= "<c r=\"{$ref}\" s=\"{$style}\"><v>" . (($num === '' || $num === '-') ? '0' : $num) . '</v></c>';
                } else {
                    $xml .= "<c r=\"{$ref}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . $this->esc($val) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        return $xml . '</sheetData></worksheet>';
    }

    private function esc(string $v): string
    {
        return htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
