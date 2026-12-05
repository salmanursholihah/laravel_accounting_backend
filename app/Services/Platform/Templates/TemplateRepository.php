<?php

namespace App\Services\Platform\Templates;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Template bawaan perusahaan baru sebagai DATA (dapat diedit Super Admin tanpa deploy), dengan fallback ke config.
 * Kunci: coa (bagan akun), tax_defaults (kode pajak, syarat pembayaran), numbering (format, reset, prefix).
 * Pemakaian: ganti config('coa.accounts') menjadi TemplateRepository::cfg('coa.accounts'). Jalur lain tetap config().
 * Tidak ada cache lintas request. Bila tabel belum ada atau galat baca, selalu jatuh ke config (perusahaan baru tidak boleh gagal dibuat).
 * "rbac" dan "system_accounts" sengaja TIDAK di sini (lihat catatan SA-2).
 */
class TemplateRepository
{
    public const KEYS = ['coa', 'tax_defaults', 'numbering'];

    public const TIPE = ['asset', 'liability', 'equity', 'revenue', 'cogs', 'expense', 'other_income', 'other_expense'];

    public static function cfg(string $path, mixed $default = null): mixed
    {
        [$key, $rest] = array_pad(explode('.', $path, 2), 2, null);
        if (! in_array($key, self::KEYS, true)) {
            return config($path, $default);
        }

        return $rest === null ? self::effective($key) : Arr::get(self::effective($key), $rest, $default);
    }

    public static function override(string $key): ?array
    {
        try {
            $json = DB::table('platform_templates')->where('kunci', $key)->value('data_json');
        } catch (\Throwable) {
            return null;
        }

        return $json ? json_decode($json, true) : null;
    }

    public static function effective(string $key): array
    {
        $base = (array) config($key);
        $o = self::override($key);
        if ($o === null) {
            return $base;
        }

        return match ($key) {
            'coa' => isset($o['accounts']) ? ['accounts' => self::toConfigRows($o['accounts'])] + $base : $base,
            'tax_defaults' => array_replace($base, Arr::only($o, ['tax_codes', 'payment_terms'])),
            'numbering' => self::mergeNumbering($base, $o),
            default => $base,
        };
    }

    /** Bentuk yang ditampilkan di editor: persis isi yang akan dipakai (override bila ada, selain itu bawaan config). */
    public static function editable(string $key): array
    {
        $o = self::override($key);
        if ($o !== null) {
            return $o;
        }
        $c = (array) config($key);

        return match ($key) {
            'coa' => ['accounts' => self::toFriendly($c['accounts'])],
            'tax_defaults' => Arr::only($c, ['payment_terms', 'tax_codes']),
            'numbering' => ['default_format' => $c['default_format'], 'default_reset' => $c['default_reset'], 'prefixes' => collect($c['types'])->map(fn ($t) => $t['prefix'])->all()],
        };
    }

    /** Baris bagan akun: [kode,nama,tipe,sub_tipe,induk, opsi...] dari bentuk objek yang mudah diedit. */
    public static function toConfigRows(array $accounts): array
    {
        return array_map(function (array $a) {
            $row = [$a['kode'], $a['nama'], $a['tipe'], $a['sub_tipe'] ?? null, $a['induk'] ?? null];
            foreach (['header', 'key', 'normal', 'only'] as $opt) {
                if (isset($a[$opt]) && $a[$opt] !== false && $a[$opt] !== '' && $a[$opt] !== []) {
                    $row[$opt] = $a[$opt];
                }
            }

            return $row;
        }, $accounts);
    }

    public static function toFriendly(array $rows): array
    {
        return array_map(function (array $r) {
            $a = ['kode' => $r[0], 'nama' => $r[1], 'tipe' => $r[2], 'sub_tipe' => $r[3], 'induk' => $r[4]];
            foreach (['header', 'key', 'normal', 'only'] as $opt) {
                if (isset($r[$opt])) {
                    $a[$opt] = $r[$opt];
                }
            }

            return $a;
        }, $rows);
    }

    private static function mergeNumbering(array $base, array $o): array
    {
        $out = $base;
        foreach (['default_format', 'default_reset'] as $k) {
            if (isset($o[$k])) {
                $out[$k] = $o[$k];
            }
        }
        foreach (($o['prefixes'] ?? []) as $doc => $prefix) {
            if (isset($out['types'][$doc])) {
                $out['types'][$doc]['prefix'] = $prefix;
            }
        }

        return $out;
    }
}
