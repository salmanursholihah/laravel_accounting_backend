<?php

namespace App\Support\Web\Reports;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Batch 4: membaca HTML laporan yang sudah dirender (bagian "content" dari view laporan) menjadi struktur data
 * netral untuk ekspor PDF dan Excel. Angka di PDF/Excel dengan begitu persis sama dengan yang tampil di layar,
 * dan setiap laporan baru otomatis bisa diekspor selama memakai <table>.
 *
 * Dibuang: form filter, elemen .no-print, script/style, judul cetak tersembunyi.
 * Murni DOM, tanpa dependensi Laravel, supaya mudah diuji.
 */
final class ReportTableParser
{
    /**
     * @return array{
     *   notes: list<string>,
     *   tables: list<array{head: list<array{t:string,r:bool}>, rows: list<array{cls:string, cells: list<array{t:string,r:bool}>}>}>
     * }
     */
    public static function parse(string $html): array
    {
        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?><div id="rpt-root">' . $html . '</div>', LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xp = new DOMXPath($dom);
        $has = static fn (string $c): string => 'contains(concat(" ", normalize-space(@class), " "), " ' . $c . ' ")';

        foreach ($xp->query('//script|//style|//form|//*[' . $has('no-print') . ']|//*[' . $has('rpt-print-title') . ']') ?: [] as $n) {
            $n->parentNode?->removeChild($n);
        }

        // Di layar jarak kode akun dan nama dibuat CSS (margin); di teks polos harus jadi spasi nyata.
        foreach ($xp->query('//span[' . $has('kode') . ']|//br') ?: [] as $n) {
            if ($n->nodeName === 'br') {
                $n->parentNode?->replaceChild($dom->createTextNode(' '), $n);
            } else {
                $n->appendChild($dom->createTextNode(' '));
            }
        }

        // Catatan di atas tabel: paragraf langsung, kotak peringatan, dan pasangan label/nilai ringkasan (mis. kartu Histori Akun).
        $notes = [];
        foreach ($xp->query('//div[@id="rpt-root"]/p|//div[@id="rpt-root"]/div[' . $has('alert') . ']') ?: [] as $n) {
            if (! $n instanceof DOMElement || self::hasClass($n, 'rpt-note') || self::hasClass($n, 'hint')) {
                continue;
            }
            $t = self::clean($n->textContent);
            if ($t !== '') {
                $notes[] = $t;
            }
        }
        foreach ($xp->query('//div[' . $has('field') . '][span[' . $has('label') . ']]') ?: [] as $f) {
            $label = self::clean((string) $xp->evaluate('string(span[' . $has('label') . '][1])', $f));
            $val = self::clean((string) $xp->evaluate('string(div[1])', $f));
            if ($label !== '' && $val !== '') {
                $notes[] = "{$label}: {$val}";
            }
        }

        $tables = [];
        foreach ($xp->query('//table') ?: [] as $tbl) {
            $head = [];
            $rows = [];
            foreach ($xp->query('.//tr', $tbl) ?: [] as $tr) {
                if (! $tr instanceof DOMElement || self::ownerTable($tr) !== $tbl) {
                    continue;
                }
                $cells = self::cells($tr);
                if ($cells === []) {
                    continue;
                }
                if (strtolower((string) $tr->parentNode?->nodeName) === 'thead') {
                    $head = $head === [] ? $cells : $head;
                    continue;
                }
                $rows[] = ['cls' => self::rowClass($tr), 'cells' => $cells];
            }
            if ($head !== [] || $rows !== []) {
                $tables[] = ['head' => $head, 'rows' => $rows];
            }
        }

        return ['notes' => $notes, 'tables' => $tables];
    }

    /**
     * Angka dari teks sel berformat Indonesia ("Rp 1.234.567", "-Rp 500", "1.234,56", "12,5%").
     *
     * @return array{v: float, dec: int, pct: bool}|null null bila bukan angka
     */
    public static function number(string $text): ?array
    {
        $s = trim($text);
        if ($s === '') {
            return null;
        }
        $pct = str_ends_with($s, '%');
        if ($pct) {
            $s = rtrim(substr($s, 0, -1));
        }
        $neg = false;
        if (str_starts_with($s, '-')) {
            $neg = true;
            $s = ltrim(substr($s, 1));
        }
        if (stripos($s, 'Rp') === 0) {
            $s = ltrim(substr($s, 2));
        }
        if (str_starts_with($s, '-')) {
            $neg = ! $neg;
            $s = ltrim(substr($s, 1));
        }
        if (! preg_match('/^(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d+))?$/', $s, $m)) {
            return null;
        }
        $dec = isset($m[1]) ? strlen($m[1]) : 0;
        $v = (float) str_replace(',', '.', str_replace('.', '', $s));

        return ['v' => $neg ? -$v : $v, 'dec' => $dec, 'pct' => $pct];
    }

    /** @return list<array{t:string,r:bool}> sel dengan colspan diperluas (sel pertama berisi teks, sisanya kosong). */
    private static function cells(DOMElement $tr): array
    {
        $out = [];
        foreach ($tr->childNodes as $c) {
            if (! $c instanceof DOMElement || ! in_array(strtolower($c->nodeName), ['td', 'th'], true)) {
                continue;
            }
            $span = max(1, min(50, (int) $c->getAttribute('colspan')));
            $out[] = ['t' => self::clean($c->textContent), 'r' => self::hasClass($c, 'r')];
            for ($i = 1; $i < $span; $i++) {
                $out[] = ['t' => '', 'r' => false];
            }
        }

        return $out;
    }

    private static function rowClass(DOMElement $tr): string
    {
        foreach (['tot', 'sec'] as $c) {
            if (self::hasClass($tr, $c)) {
                return $c;
            }
        }

        return '';
    }

    private static function ownerTable(DOMNode $n): ?DOMNode
    {
        for ($p = $n->parentNode; $p !== null; $p = $p->parentNode) {
            if (strtolower($p->nodeName) === 'table') {
                return $p;
            }
        }

        return null;
    }

    private static function hasClass(DOMElement $e, string $class): bool
    {
        return in_array($class, preg_split('/\s+/', trim($e->getAttribute('class'))) ?: [], true);
    }

    private static function clean(string $s): string
    {
        $s = str_replace(["\u{2714}", "\u{2716}", "\u{2718}", "\u{00A0}"], ['', '', '', ' '], $s);

        return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    }
}
