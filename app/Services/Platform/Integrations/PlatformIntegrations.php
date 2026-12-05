<?php

namespace App\Services\Platform\Integrations;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * SA-3 Menu 8: default global platform (Analisa AI bawaan, SMTP pengirim, Midtrans platform).
 * Rahasia disimpan terenkripsi (APP_KEY) di platform_integration_settings dan tidak pernah dikembalikan utuh ke tampilan.
 */
class PlatformIntegrations
{
    public const DEF = [
        'ai' => ['label' => 'Analisa AI bawaan', 'rahasia' => ['api_key' => 'Kunci API'], 'meta' => ['model', 'status']],
        'smtp' => ['label' => 'SMTP pengirim', 'rahasia' => ['password' => 'Kata sandi SMTP'], 'meta' => ['host', 'port', 'username', 'encryption', 'from_address', 'from_name', 'status']],
        'midtrans' => ['label' => 'Midtrans platform', 'rahasia' => ['server_key' => 'Server key', 'client_key' => 'Client key'], 'meta' => ['mode', 'status']],
    ];

    public function row(string $kunci): ?object
    {
        return DB::table('platform_integration_settings')->where('kunci', $kunci)->first();
    }

    public function meta(string $kunci): array
    {
        $r = $this->row($kunci);

        return $r && $r->meta_json ? (array) json_decode($r->meta_json, true) : [];
    }

    /** @return array<string,string> rahasia terdekripsi; hanya untuk pemakaian server, jangan dirender. */
    public function secrets(string $kunci): array
    {
        $r = $this->row($kunci);
        if (! $r || ! $r->nilai_terenkripsi) {
            return [];
        }
        try {
            return (array) json_decode(Crypt::decryptString($r->nilai_terenkripsi), true);
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string,?string> tersamar: titik + 4 karakter terakhir (hanya bila rahasia cukup panjang). */
    public function masked(string $kunci): array
    {
        $s = $this->secrets($kunci);
        $out = [];
        foreach (array_keys(self::DEF[$kunci]['rahasia']) as $f) {
            $v = (string) ($s[$f] ?? '');
            $out[$f] = $v === '' ? null : str_repeat('•', 8) . (strlen($v) >= 12 ? substr($v, -4) : '');
        }

        return $out;
    }

    public function active(string $kunci): bool
    {
        return ($this->meta($kunci)['status'] ?? 'nonaktif') === 'aktif';
    }

    /** Kunci Analisa AI bawaan; null bila belum aktif. Dipakai sebagai cadangan bila perusahaan tidak punya kunci sendiri. */
    public function aiDefaultKey(): ?string
    {
        if (! $this->active('ai')) {
            return null;
        }
        $k = $this->secrets('ai')['api_key'] ?? null;

        return $k !== '' ? $k : null;
    }

    public function aiDefaultModel(): ?string
    {
        return $this->active('ai') ? ($this->meta('ai')['model'] ?? null) : null;
    }

    /** Terapkan SMTP pengirim platform bila aktif. Tanpa pengaturan aktif, konfigurasi .env tidak berubah. */
    public function applyMail(): void
    {
        $m = $this->meta('smtp');
        if (($m['status'] ?? '') !== 'aktif' || empty($m['host'])) {
            return;
        }
        $s = $this->secrets('smtp');
        $enc = $m['encryption'] ?? 'tls';
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => array_merge((array) config('mail.mailers.smtp', []), [
                'transport' => 'smtp', 'host' => $m['host'], 'port' => (int) ($m['port'] ?? 587),
                'username' => $m['username'] ?? null, 'password' => $s['password'] ?? null,
                'encryption' => $enc === 'none' ? null : $enc, 'scheme' => $enc === 'ssl' ? 'smtps' : null,
            ]),
            'mail.from' => ['address' => $m['from_address'] ?? config('mail.from.address'), 'name' => $m['from_name'] ?? config('mail.from.name')],
        ]);
    }
}
