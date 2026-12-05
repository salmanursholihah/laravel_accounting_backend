<?php

namespace App\Services\Platform\Branding;

use Illuminate\Support\Facades\DB;
use Throwable;

/** Pembaca tampilan platform (nama, warna, logo). Tanpa cache lintas permintaan: satu baris, kunci primer. Bila tabel belum ada, memakai bawaan. */
final class PlatformBranding
{
    public const DEFAULTS = ['nama' => 'Kasira', 'warna_utama' => '#0E7C66', 'warna_aksen' => '#F2A93B', 'warna_rail' => '#0E2B26'];

    public static function valid(?string $hex): bool
    {
        return is_string($hex) && preg_match('/^#[0-9A-Fa-f]{6}$/', $hex) === 1;
    }

    /** @return array{nama:string,warna_utama:string,warna_aksen:string,warna_rail:string,ada_logo:bool,logo_versi:int,logo_url:?string} */
    public static function get(): array
    {
        $row = null;
        try {
            $row = DB::table('platform_branding')->where('id', 1)->first(['app_nama', 'warna_utama', 'warna_aksen', 'warna_rail', 'logo_versi', DB::raw('(logo_data IS NOT NULL) as ada_logo')]);
        } catch (Throwable) {
            // tabel belum dimigrasi: pakai bawaan
        }
        $d = self::DEFAULTS;
        $pick = fn ($v, $k) => self::valid($v) ? strtoupper($v) : $d[$k];
        $ada = $row && (bool) $row->ada_logo;
        $ver = (int) ($row->logo_versi ?? 0);

        return [
            'nama' => $row && trim((string) $row->app_nama) !== '' ? (string) $row->app_nama : $d['nama'],
            'warna_utama' => $pick($row->warna_utama ?? null, 'warna_utama'),
            'warna_aksen' => $pick($row->warna_aksen ?? null, 'warna_aksen'),
            'warna_rail' => $pick($row->warna_rail ?? null, 'warna_rail'),
            'ada_logo' => $ada,
            'logo_versi' => $ver,
            'logo_url' => $ada ? route('sa.brand.logo', ['v' => $ver], false) : null,
        ];
    }

    /** @return array{mime:string,bin:string}|null */
    public static function logo(): ?array
    {
        try {
            $r = DB::table('platform_branding')->where('id', 1)->first(['logo_mime', 'logo_data']);
        } catch (Throwable) {
            return null;
        }
        if (! $r || ! $r->logo_data || ! $r->logo_mime) {
            return null;
        }
        $bin = base64_decode($r->logo_data, true);

        return $bin === false ? null : ['mime' => $r->logo_mime, 'bin' => $bin];
    }

    /** Variabel CSS. Mode terang saja; mode gelap tetap memakai palet gelap bawaan (selektor lebih spesifik di styles.blade.php). */
    public static function css(array $b): string
    {
        $rail2 = self::mix($b['warna_rail'], '#FFFFFF', 0.10);
        $ink = self::luminance($b['warna_aksen']) > 0.4 ? '#14211E' : '#FFFFFF';
        $v = "--pri:{$b['warna_utama']};--ac:{$b['warna_aksen']};--rail:{$b['warna_rail']};--rail2:{$rail2}";

        return ":root{{$v}}:root[data-theme=\"light\"]{{$v}}.logo,.av i{color:{$ink}}";
    }

    public static function luminance(string $hex): float
    {
        $c = array_map(fn ($x) => ($x = hexdec($x) / 255) <= 0.03928 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    public static function contrast(string $a, string $b): float
    {
        $x = self::luminance($a);
        $y = self::luminance($b);

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function mix(string $a, string $b, float $t): string
    {
        $pa = array_map('hexdec', str_split(ltrim($a, '#'), 2));
        $pb = array_map('hexdec', str_split(ltrim($b, '#'), 2));

        return '#' . strtoupper(implode('', array_map(fn ($i) => str_pad(dechex((int) round($pa[$i] + ($pb[$i] - $pa[$i]) * $t)), 2, '0', STR_PAD_LEFT), [0, 1, 2])));
    }
}
