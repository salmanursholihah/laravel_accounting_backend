<?php

namespace App\Support\Web;

use Carbon\Carbon;

/** Format tampilan panel: uang "Rp 11.100.000", tanggal dd/mm/yyyy, qty tanpa nol berlebih. Hanya untuk tampilan. */
final class Fmt
{
    public static function rp(string|float|int|null $v): string
    {
        $n = round((float) $v);
        if ($n == 0.0) {
            $n = 0.0; // hindari "-Rp 0"
        }

        return ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
    }

    public static function tgl(?string $v): string
    {
        return $v === null || $v === '' ? '-' : Carbon::parse($v)->format('d/m/Y');
    }

    public static function qty(string|float|int|null $v): string
    {
        $s = number_format((float) $v, 4, ',', '.');

        return rtrim(rtrim($s, '0'), ',');
    }

    public static function persen(string|float|int|null $v): string
    {
        return $v === null ? '-' : number_format((float) $v, 1, ',', '.') . '%';
    }
}
