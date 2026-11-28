<?php

namespace App\Support\Web;

use Carbon\Carbon;
use InvalidArgumentException;

/**
 * Pembaca berkas rekening koran (CSV) untuk wizard Rekening Koran di panel Web. Server hanya membaca teks CSV, menebak pemisah,
 * dan memetakan kolom ke baris terstruktur; semua aturan simpan (saldo cocok, periode, satu sisi nilai) tetap di BankStatementService.
 */
class StatementImport
{
    public const MAX_BARIS = 2000;

    public const DATE_FORMATS = ['d/m/Y' => 'dd/mm/yyyy', 'd-m-Y' => 'dd-mm-yyyy', 'Y-m-d' => 'yyyy-mm-dd', 'm/d/Y' => 'mm/dd/yyyy', 'd/m/y' => 'dd/mm/yy', 'd.m.Y' => 'dd.mm.yyyy'];

    public const NUMBER_FORMATS = ['id' => '1.234.567,89 (titik ribuan, koma desimal)', 'en' => '1,234,567.89 (koma ribuan, titik desimal)'];

    /** @return list<list<string>> baris mentah (termasuk baris judul bila ada) */
    public static function parse(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'ISO-8859-1');
        }
        $first = strtok($content, "\r\n") ?: '';
        $count = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t"), '|' => substr_count($first, '|')];
        arsort($count);
        $delim = array_key_first($count);

        $h = fopen('php://temp', 'r+');
        fwrite($h, $content);
        rewind($h);
        $rows = [];
        while (($r = fgetcsv($h, 0, $delim, '"', '\\')) !== false) {
            $r = array_map(fn ($c) => trim((string) $c), $r);
            if (implode('', $r) === '') {
                continue;
            }
            $rows[] = $r;
        }
        fclose($h);

        return $rows;
    }

    /** Tebakan pemetaan kolom dari baris judul. @return array<string,?int> */
    public static function guess(array $header): array
    {
        $want = [
            'tanggal' => '/tanggal|tgl|date/i', 'deskripsi' => '/deskripsi|keterangan|uraian|remark|description|berita/i',
            'debit' => '/debit|debet|keluar|withdraw/i', 'kredit' => '/kredit|credit|masuk|deposit/i',
            'saldo' => '/saldo|balance/i', 'jumlah' => '/jumlah|amount|nominal/i',
        ];
        $map = array_fill_keys(array_keys($want), null);
        foreach ($want as $k => $re) {
            foreach ($header as $i => $name) {
                if (preg_match($re, (string) $name) && ! in_array($i, array_filter($map, fn ($v) => $v !== null), true)) {
                    $map[$k] = $i;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * @param list<list<string>> $rows tanpa baris judul
     * @param array<string,?int> $map kolom: tanggal, deskripsi, debit, kredit, saldo, jumlah
     * @param string $mode dua_kolom (debit dan kredit terpisah) | satu_kolom (jumlah bertanda: negatif = debit, positif = kredit)
     * @return list<array{tanggal:string,deskripsi:?string,debit:string,kredit:string,saldo:?string}>
     */
    public static function mapRows(array $rows, array $map, string $dateFormat, string $numberFormat, string $mode): array
    {
        if ($map['tanggal'] === null) {
            throw new InvalidArgumentException('Pilih kolom tanggal.');
        }
        if ($mode === 'satu_kolom' ? $map['jumlah'] === null : ($map['debit'] === null && $map['kredit'] === null)) {
            throw new InvalidArgumentException($mode === 'satu_kolom' ? 'Pilih kolom jumlah.' : 'Pilih kolom debit dan/atau kredit.');
        }

        $out = [];
        foreach ($rows as $i => $r) {
            $no = $i + 1;
            $cell = fn (?int $c) => $c === null ? '' : trim((string) ($r[$c] ?? ''));
            if ($cell($map['tanggal']) === '' && $cell($map['debit']) === '' && $cell($map['kredit']) === '' && $cell($map['jumlah']) === '') {
                continue;
            }

            try {
                $tanggal = self::toDate($cell($map['tanggal']), $dateFormat);
                if ($mode === 'satu_kolom') {
                    [$abs, $neg] = self::toNumber($cell($map['jumlah']), $numberFormat);
                    $debit = $neg ? ($abs ?? '0') : '0';
                    $kredit = $neg ? '0' : ($abs ?? '0');
                } else {
                    $debit = self::toNumber($cell($map['debit']), $numberFormat)[0] ?? '0';
                    $kredit = self::toNumber($cell($map['kredit']), $numberFormat)[0] ?? '0';
                }
                $saldoRaw = $cell($map['saldo']);
                $saldo = null;
                if ($saldoRaw !== '') {
                    [$s, $sneg] = self::toNumber($saldoRaw, $numberFormat);
                    $saldo = ($sneg ? '-' : '') . $s;
                }
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException("Baris data {$no}: " . $e->getMessage());
            }

            $out[] = ['tanggal' => $tanggal, 'deskripsi' => $cell($map['deskripsi']) ?: null, 'debit' => $debit, 'kredit' => $kredit, 'saldo' => $saldo];
        }

        return $out;
    }

    /** @return array{0:?string,1:bool} nilai mutlak (null bila kosong) dan penanda negatif */
    public static function toNumber(string $s, string $format): array
    {
        $s = trim($s);
        if ($s === '') {
            return [null, false];
        }
        $neg = str_contains($s, '-') || (str_starts_with($s, '(') && str_ends_with($s, ')'));
        $s = preg_replace('/[^0-9.,]/', '', $s) ?? '';
        $s = $format === 'id' ? str_replace(',', '.', str_replace('.', '', $s)) : str_replace(',', '', $s);
        if (! preg_match('/^\d+(\.\d+)?$/', $s)) {
            throw new InvalidArgumentException('angka tidak dapat dibaca. Periksa format angka yang dipilih.');
        }

        return [$s, $neg];
    }

    public static function toDate(string $s, string $format): string
    {
        $s = trim(preg_split('/[ T]/', trim($s))[0] ?? '');
        $d = $s === '' ? false : Carbon::createFromFormat('!' . $format, $s);
        $err = Carbon::getLastErrors();
        if (! $d || ($err && ($err['warning_count'] > 0 || $err['error_count'] > 0))) {
            throw new InvalidArgumentException("tanggal '{$s}' tidak sesuai format yang dipilih.");
        }

        return $d->toDateString();
    }
}
