<?php

namespace App\Services\Ledger\Budgets;

use App\Models\BudgetRequest;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use RuntimeException;
use ZipArchive;

/**
 * Excel (.xlsx) per dokumen RAB: RAB Tahunan, RAB Bulanan, dan RAB ringkas lama.
 * Data diambil dari BudgetRequestPrinter::data() (sumber yang sama dengan PDF), jadi isinya selalu sama dengan cetakan.
 * Berkas ditulis sendiri lewat ZipArchive, TANPA paket composer baru (sama seperti ekspor Rekap RAB). Dicatat di audit sebagai 'print' (format xlsx).
 */
class BudgetRequestExcel
{
    // indeks gaya di styles.xml
    private const S_TEKS = 0, S_TEBAL = 1, S_ANGKA = 2, S_ANGKA_TEBAL = 3, S_WRAP = 4, S_HEAD = 5, S_KAT = 6, S_KAT_ANGKA = 7, S_JUDUL = 8, S_PLAIN_TEBAL = 9;

    public function __construct(private BudgetRequestPrinter $printer, private AuditLogger $audit) {}

    public function filename(BudgetRequest $req): string
    {
        return (string) preg_replace('/\.pdf$/', '.xlsx', $this->printer->filename($req));
    }

    /** Menulis berkas .xlsx sementara dan mengembalikan path-nya (hapus setelah dikirim). */
    public function file(BudgetRequest $req, User $by): string
    {
        $path = $this->xlsx($this->printer->data($req, $by));
        $this->audit->log(BudgetRequestService::DOC, (int) $req->id, 'print', null, ['status' => $req->status, 'ronde' => $req->ronde, 'format' => 'xlsx'], null, null, (int) $by->getKey());

        return $path;
    }

    /** @param array<string,mixed> $d keluaran BudgetRequestPrinter::data() */
    public function xlsx(array $d): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP zip belum aktif, ekspor Excel tidak bisa dibuat.');
        }
        [$rows, $widths] = $this->rows($d);

        $path = tempnam(sys_get_temp_dir(), 'rabxls');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Berkas Excel sementara tidak bisa dibuat.');
        }
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $zip->addFromString('[Content_Types].xml', $x . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', $x . "<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"{$rel}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
        $zip->addFromString('xl/workbook.xml', $x . "<workbook xmlns=\"{$ns}\" xmlns:r=\"{$rel}\"><sheets><sheet name=\"RAB\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', $x . "<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"{$rel}/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"{$rel}/styles\" Target=\"styles.xml\"/></Relationships>");
        $zip->addFromString('xl/styles.xml', $x . $this->styles($ns));
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->sheetXml($rows, $widths, $x, $ns));
        $zip->close();

        return $path;
    }

    /**
     * Baris sheet: tiap sel [tipe, nilai, gaya]. Dipisah dari xlsx() agar isinya bisa diuji tanpa membuka berkas.
     *
     * @return array{0:list<list<array{0:string,1:string,2:int}>>,1:list<int>}
     */
    public function rows(array $d): array
    {
        $T = fn ($v, $s = self::S_TEKS) => ['t', (string) $v, $s];
        $N = fn ($v, $s = self::S_ANGKA) => ['n', (string) $v, $s];
        $req = $d['req'];
        $jenis = ['tahunan' => 'RAB TAHUNAN', 'bulanan' => 'RAB BULANAN'][$d['jenis']] ?? 'PENGAJUAN ANGGARAN';

        $rows = [
            [$T($d['perusahaan'], self::S_JUDUL)],
            [$T($jenis . ' - ' . $req->judul, self::S_PLAIN_TEBAL)],
            [$T('Nomor', self::S_TEBAL), $T($req->nomor ?: '(draft)')],
            [$T('Status', self::S_TEBAL), $T($d['banner']['teks'] ?? '')],
        ];
        $dok = $d['dokumen'];
        if ($dok) {
            $rows[] = [$T('Divisi', self::S_TEBAL), $T($dok['divisi'])];
            $rows[] = [$T('Tanggal dibuat', self::S_TEBAL), $T($dok['tanggal'] ?? '')];
            if (! empty($dok['acuan'])) {
                $rows[] = [$T('Acuan RAB Tahunan', self::S_TEBAL), $T($dok['acuan'])];
            }
        }
        $rows[] = [];

        if ($dok) {
            $widths = [6, 34, 12, 26, 38, 10, 10, 18, 20, 12, 24];
            $rows[] = array_map(fn ($h) => $T($h, self::S_HEAD), ['No', 'Uraian', 'Kode Akun', 'Akun', 'Spesifikasi', 'Volume', 'Satuan', 'Harga Satuan', 'Jumlah', 'Bulan', 'Keterangan']);
            foreach ($dok['groups'] as $g) {
                $rows[] = array_merge([$T($g['huruf'], self::S_KAT), $T($g['kategori'], self::S_KAT)], array_fill(0, 9, $T('', self::S_KAT)));
                foreach ($g['items'] as $it) {
                    $spek = is_array($it['spek']) ? implode("\n", array_map('strval', $it['spek'])) : (string) $it['spek'];
                    $ket = array_filter([$it['luar'] ? 'DI LUAR RAB' : null, $it['online'] ? '* Online' : null, $it['sumber'] ?: null]);
                    $rows[] = [
                        $T($it['no'], self::S_WRAP), $T($it['uraian'], self::S_WRAP), $T($it['kode'] ?? '', self::S_WRAP), $T($it['akun'] ?? '', self::S_WRAP), $T($spek, self::S_WRAP),
                        $T($it['volume'], self::S_WRAP), $T($it['satuan'] ?? '', self::S_WRAP), $N($it['harga']), $N($it['jumlah']),
                        $T($it['bulan'] ? ($d['bulan'][$it['bulan']] ?? $it['bulan']) : '', self::S_WRAP), $T(implode(' | ', $ket), self::S_WRAP),
                    ];
                }
                $rows[] = array_merge(array_fill(0, 7, $T('', self::S_KAT)), [$T('Subtotal ' . $g['huruf'], self::S_KAT), $N($g['subtotal'], self::S_KAT_ANGKA), $T('', self::S_KAT), $T('', self::S_KAT)]);
            }
            $rows[] = [];
            $rows[] = array_merge(array_fill(0, 7, $T('')), [$T('Total', self::S_TEBAL), $N($dok['total'], self::S_ANGKA_TEBAL)]);
            $rows[] = array_merge(array_fill(0, 7, $T('')), [$T("Cadangan tak terduga ({$this->persen($dok['persen'])}%)", self::S_TEBAL), $N($dok['cadangan'], self::S_ANGKA_TEBAL)]);
            $rows[] = array_merge(array_fill(0, 7, $T('')), [$T('Total + cadangan', self::S_TEBAL), $N($dok['grand'], self::S_ANGKA_TEBAL)]);
            if ((float) $dok['luar_total'] > 0) {
                $rows[] = array_merge(array_fill(0, 7, $T('')), [$T('Di antaranya DI LUAR RAB', self::S_TEBAL), $N($dok['luar_total'], self::S_ANGKA_TEBAL)]);
            }
        } else {
            // RAB ringkas lama: daftar rincian akun x bulan
            $widths = [40, 14, 20, 40];
            $rows[] = array_map(fn ($h) => $T($h, self::S_HEAD), ['Akun', 'Bulan', 'Nominal', 'Catatan']);
            $tot = '0';
            foreach ($d['daftar'] as $l) {
                $tot = bcadd($tot, (string) $l['nominal'], 4);
                $rows[] = [$T($l['akun'], self::S_WRAP), $T($d['bulan'][$l['periode']] ?? $l['periode'], self::S_WRAP), $N($l['nominal']), $T($l['catatan'] ?? '', self::S_WRAP)];
            }
            $rows[] = [$T('TOTAL', self::S_KAT), $T('', self::S_KAT), $N($tot, self::S_KAT_ANGKA), $T('', self::S_KAT)];
        }

        $rows[] = [];
        $rows[] = array_map(fn ($s) => $T($s['label'], self::S_TEBAL), $d['tanda_tangan']);
        $rows[] = array_map(fn ($s) => $T($s['nama'] ?? ($s['catatan'] ?? '')), $d['tanda_tangan']);
        $rows[] = array_map(fn ($s) => $T($s['tanggal'] ?? ''), $d['tanda_tangan']);
        if (! empty($d['lampiran'])) {
            $rows[] = [];
            $rows[] = [$T('Lampiran', self::S_TEBAL), $T(implode(', ', $d['lampiran']))];
        }
        $rows[] = [];
        $rows[] = [$T('Dicetak ' . now()->format('d/m/Y H:i') . ' oleh ' . $d['dicetak_oleh'])];

        return [$rows, $widths];
    }

    /** "10.0000" menjadi "10", "7.5000" menjadi "7.5" (kolom persen disimpan 4 desimal). */
    private function persen(mixed $v): string
    {
        $v = (string) $v;

        return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;
    }

    private function styles(string $ns): string
    {
        $b = '<border><left style="thin"><color rgb="FF999999"/></left><right style="thin"><color rgb="FF999999"/></right><top style="thin"><color rgb="FF999999"/></top><bottom style="thin"><color rgb="FF999999"/></bottom><diagonal/></border>';

        return "<styleSheet xmlns=\"{$ns}\">"
            . '<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts>'
            . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFD9D9D9"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF2F2F2"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $b . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="10">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'                                                                                                                                         // 0 teks
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                                                                                                          // 1 tebal
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"><alignment vertical="top"/></xf>'                                                                                    // 2 angka
            . '<xf numFmtId="3" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'                                                                                                    // 3 angka tebal
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'                                                                          // 4 wrap
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'                  // 5 header
            . '<xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'                                                                                             // 6 kategori
            . '<xf numFmtId="3" fontId="1" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>'                                                                       // 7 subtotal
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                                                                                                          // 8 judul
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                                                                                                          // 9 tebal polos
            . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    /** @param list<list<array{0:string,1:string,2:int}>> $rows @param list<int> $widths */
    private function sheetXml(array $rows, array $widths, string $x, string $ns): string
    {
        $cols = '';
        foreach ($widths as $i => $w) {
            $n = $i + 1;
            $cols .= "<col min=\"{$n}\" max=\"{$n}\" width=\"{$w}\" customWidth=\"1\"/>";
        }
        $xml = $x . "<worksheet xmlns=\"{$ns}\"><cols>{$cols}</cols><sheetData>";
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
