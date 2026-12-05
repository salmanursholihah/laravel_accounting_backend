<?php

namespace App\Services\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Accounting\Numbering\NumberingService;
use App\Services\Platform\Templates\TemplateRepository as Repo;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Menu 6: ubah template bawaan (data, bukan deploy). Berlaku untuk perusahaan BARU; perusahaan yang sudah ada tidak diubah. */
class TemplateAdminService
{
    public function save(User $actor, string $key, string $json, string $reason): int
    {
        $this->assertKey($key);
        $data = json_decode($json, true);
        if (! is_array($data)) {
            throw new DomainException('JSON tidak valid.');
        }
        if ($errors = $this->validate($key, $data)) {
            throw new DomainException('Template ditolak: ' . implode(' | ', array_slice($errors, 0, 6)) . (count($errors) > 6 ? ' (+' . (count($errors) - 6) . ' lagi)' : ''));
        }

        return DB::transaction(function () use ($actor, $key, $data, $reason) {
            $row = DB::table('platform_templates')->where('kunci', $key)->lockForUpdate()->first();
            $versi = ($row->versi ?? 0) + 1;
            $enc = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($row) {
                DB::table('platform_templates')->where('id', $row->id)->update(['data_json' => $enc, 'versi' => $versi, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            } else {
                DB::table('platform_templates')->insert(['kunci' => $key, 'data_json' => $enc, 'versi' => $versi, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            }
            DB::table('platform_template_revisions')->insert(['kunci' => $key, 'versi' => $versi, 'data_json' => $enc, 'alasan' => $reason, 'actor_id' => $actor->getKey(), 'created_at' => now()]);
            PlatformAuditLog::record($actor, 'template.update', 'template', null, $key, $reason, ['versi' => $versi]);

            return $versi;
        });
    }

    /** Hapus override: kembali memakai config bawaan. */
    public function reset(User $actor, string $key, string $reason): void
    {
        $this->assertKey($key);
        DB::transaction(function () use ($actor, $key, $reason) {
            if (! DB::table('platform_templates')->where('kunci', $key)->lockForUpdate()->exists()) {
                throw new DomainException('Template ini sudah memakai bawaan config.');
            }
            DB::table('platform_templates')->where('kunci', $key)->delete();
            DB::table('platform_template_revisions')->insert(['kunci' => $key, 'versi' => 0, 'data_json' => null, 'alasan' => $reason, 'actor_id' => $actor->getKey(), 'created_at' => now()]);
            PlatformAuditLog::record($actor, 'template.reset', 'template', null, $key, $reason);
        });
    }

    /** @return list<string> daftar galat; kosong = valid */
    public function validate(string $key, array $d): array
    {
        return match ($key) {
            'coa' => $this->validateCoa($d),
            'tax_defaults' => $this->validateTax($d),
            'numbering' => $this->validateNumbering($d),
        };
    }

    private function validateCoa(array $d): array
    {
        $e = [];
        $rows = $d['accounts'] ?? null;
        if (! is_array($rows) || ! array_is_list($rows) || $rows === []) {
            return ['"accounts" wajib berupa daftar tidak kosong.'];
        }
        $templates = (array) config('coa.templates');
        $sysKeys = array_keys((array) config('system_accounts'));
        foreach ($rows as $i => $a) {
            $n = $i + 1;
            if (! is_array($a) || ! is_string($a['kode'] ?? null) || trim($a['kode']) === '' || ! is_string($a['nama'] ?? null) || trim($a['nama']) === '') {
                $e[] = "Baris {$n}: kode dan nama wajib.";
            } elseif (! in_array($a['tipe'] ?? null, Repo::TIPE, true)) {
                $e[] = "Baris {$n} ({$a['kode']}): tipe tidak dikenal.";
            }
            if (isset($a['key']) && ! in_array($a['key'], $sysKeys, true)) {
                $e[] = "Baris {$n}: kunci akun sistem '{$a['key']}' tidak dikenal.";
            }
            if (isset($a['normal']) && ! in_array($a['normal'], ['debit', 'credit'], true)) {
                $e[] = "Baris {$n}: normal harus debit atau credit.";
            }
            if (isset($a['only']) && (! is_array($a['only']) || array_diff($a['only'], $templates))) {
                $e[] = "Baris {$n}: 'only' harus berisi template yang dikenal (" . implode(', ', $templates) . ').';
            }
        }
        if ($e) {
            return $e;
        }

        $defaultKeys = [];
        foreach (Repo::toFriendly((array) config('coa.accounts')) as $a) {
            foreach ($templates as $t) {
                if (isset($a['key']) && (! isset($a['only']) || in_array($t, $a['only'], true))) {
                    $defaultKeys[$t][$a['key']] = true;
                }
            }
        }
        foreach ($templates as $t) {
            $seen = [];
            $keys = [];
            foreach ($rows as $a) {
                if (isset($a['only']) && ! in_array($t, $a['only'], true)) {
                    continue;
                }
                if (isset($seen[$a['kode']])) {
                    $e[] = "Template {$t}: kode {$a['kode']} dobel.";
                }
                if (! empty($a['induk'])) {
                    $p = $seen[$a['induk']] ?? null;
                    if (! $p) {
                        $e[] = "Template {$t}: induk {$a['induk']} (untuk {$a['kode']}) harus ditulis lebih dulu.";
                    } elseif ($p['tipe'] !== $a['tipe']) {
                        $e[] = "Template {$t}: {$a['kode']} harus bertipe sama dengan induknya.";
                    } elseif (empty($p['header'])) {
                        $e[] = "Template {$t}: induk {$a['induk']} harus akun header.";
                    }
                }
                $seen[$a['kode']] = $a;
                if (isset($a['key'])) {
                    if (isset($keys[$a['key']])) {
                        $e[] = "Template {$t}: kunci sistem {$a['key']} dipakai dua kali.";
                    }
                    $keys[$a['key']] = true;
                    if (! empty($a['header'])) {
                        $e[] = "Template {$t}: akun sistem {$a['kode']} tidak boleh header.";
                    }
                }
            }
            foreach (array_keys($defaultKeys[$t] ?? []) as $k) {
                if (! isset($keys[$k])) {
                    $e[] = "Template {$t}: akun sistem '{$k}' wajib ada (dipakai jurnal otomatis).";
                }
            }
        }

        return $e;
    }

    private function validateTax(array $d): array
    {
        $e = [];
        $sys = array_keys((array) config('system_accounts'));
        foreach (($d['payment_terms'] ?? []) as $i => $t) {
            if (! is_string($t['nama'] ?? null) || trim($t['nama']) === '' || ! is_int($t['jumlah_hari'] ?? null) || $t['jumlah_hari'] < 0) {
                $e[] = 'Syarat pembayaran ' . ($i + 1) . ': nama dan jumlah_hari (bilangan bulat >= 0) wajib.';
            }
        }
        foreach (($d['tax_codes'] ?? []) as $i => $c) {
            $n = $i + 1;
            if (! is_string($c['kode'] ?? null) || $c['kode'] === '' || ! is_string($c['nama'] ?? null) || ! in_array($c['jenis'] ?? null, ['ppn', 'ppnbm', 'pph'], true)) {
                $e[] = "Kode pajak {$n}: kode, nama, dan jenis (ppn|ppnbm|pph) wajib.";
            }
            foreach (['akun_penjualan', 'akun_pembelian'] as $f) {
                if (isset($c[$f]) && ! in_array($c[$f], $sys, true)) {
                    $e[] = "Kode pajak {$n}: {$f} bukan kunci akun sistem.";
                }
            }
            if (empty($c['versi']) || ! is_array($c['versi'])) {
                $e[] = "Kode pajak {$n}: minimal satu versi tarif.";
                continue;
            }
            foreach ($c['versi'] as $v) {
                $ok = is_numeric($v['tarif'] ?? null) && $v['tarif'] >= 0 && $v['tarif'] <= 1
                    && is_array($v['dpp'] ?? null) && count($v['dpp']) === 2 && (int) $v['dpp'][0] > 0 && (int) $v['dpp'][1] > 0
                    && is_string($v['berlaku_dari'] ?? null) && strtotime($v['berlaku_dari']) !== false
                    && (! isset($v['berlaku_sampai']) || strtotime((string) $v['berlaku_sampai']) !== false);
                if (! $ok) {
                    $e[] = "Kode pajak {$n}: versi tarif tidak valid (tarif 0..1, dpp [pembilang, penyebut] > 0, tanggal berlaku).";
                }
            }
        }

        return $e;
    }

    private function validateNumbering(array $d): array
    {
        $e = [];
        $format = $d['default_format'] ?? null;
        $reset = $d['default_reset'] ?? null;
        if (! is_string($format) || ! in_array($reset, ['none', 'yearly', 'monthly'], true)) {
            return ['default_format wajib teks dan default_reset salah satu none|yearly|monthly.'];
        }
        if ($err = NumberingService::formatError($format, $reset)) {
            $e[] = $err;
        }
        $types = array_keys((array) config('numbering.types'));
        foreach (($d['prefixes'] ?? []) as $doc => $p) {
            if (! in_array($doc, $types, true)) {
                $e[] = "Jenis dokumen '{$doc}' tidak dikenal.";
            } elseif (! is_string($p) || ! preg_match('/^[A-Z0-9]{1,10}$/', $p)) {
                $e[] = "Prefix {$doc}: huruf besar/angka, 1-10 karakter.";
            }
        }

        return $e;
    }

    private function assertKey(string $key): void
    {
        if (! in_array($key, Repo::KEYS, true)) {
            throw new DomainException('Template tidak dikenal.');
        }
    }
}
