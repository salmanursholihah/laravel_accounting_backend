<?php

namespace App\Services\Integration;

use App\Services\Platform\Plans\FeatureFlags;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Toko Aplikasi: katalog layanan tambahan Kasira beserta statusnya untuk perusahaan aktif. Hanya membaca; tiap kartu menautkan
 * ke halaman pengaturan layanan itu. Tidak ada pembelian atau langganan di sini.
 * SA-3: daftar berasal dari tabel marketplace_apps (diatur Super Admin); bila tabel belum ada/kosong, memakai config/apps_catalog.php.
 */
class AppCatalogService
{
    public function __construct(private CurrentCompany $current)
    {
    }

    /** @return list<array{nama:string, deskripsi:string, fitur:string, route:string, status:string, tone:string, grup:string, harga:?string}> */
    public function items(): array
    {
        $cid = $this->current->id();
        $flags = app(FeatureFlags::class); // SA-2: flag per paket/perusahaan

        return array_map(function (array $r) use ($flags, $cid) {
            $on = $flags->enabled($cid, $r['kode']);
            [$label, $tone] = $r['status'] === 'segera' ? ['Segera', 'off'] : ($on ? $this->statusFor($r['cek'], $cid) : [$flags->disabledLabel($r['kode']), 'off']);

            return [
                'grup' => $r['grup'], 'nama' => $r['nama'], 'deskripsi' => $r['deskripsi'], 'fitur' => $r['kode'], 'route' => $r['route'],
                'status' => $label, 'tone' => $tone,
                'harga' => ($r['harga'] ?? null) !== null && (float) $r['harga'] > 0 ? 'Rp ' . number_format((float) $r['harga'], 0, ',', '.') . ' / bulan' : null,
            ];
        }, $this->rows());
    }

    /** Baris katalog aktif berurutan; cadangan ke config bila tabel tidak ada atau kosong. */
    public function rows(): array
    {
        if (Schema::hasTable('marketplace_apps')) {
            $rows = DB::table('marketplace_apps')->where('is_active', true)->orderBy('urutan')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
            if ($rows) {
                return $rows;
            }
        }

        return array_map(fn ($a) => $a + ['harga' => null, 'status' => 'tersedia'], array_values(config('apps_catalog', [])));
    }

    /** @return array{0:string,1:string} [label, tone] kesiapan layanan untuk satu perusahaan */
    public function statusFor(string $cek, int $cid): array
    {
        $aktif = fn (bool $v, string $on = 'Aktif', string $off = 'Belum aktif') => $v ? [$on, 'ok'] : [$off, 'off'];

        return match ($cek) {
            'midtrans' => $aktif(DB::table('integration_configs')->where('company_id', $cid)->where('provider', 'midtrans')->whereIn('status', ['aktif', 'active'])->exists()),
            'ecommerce' => (function () use ($cid, $aktif) {
                $n = DB::table('ecommerce_connections')->where('company_id', $cid)->where('status', 'aktif')->count();

                return $aktif($n > 0, $n . ' toko aktif');
            })(),
            'npwp' => $aktif((string) DB::table('companies')->where('id', $cid)->value('npwp') !== '', 'Siap', 'NPWP belum diisi'),
            'ai' => $aktif(DB::table('ai_configs')->where('company_id', $cid)->where('status', 'aktif')->exists()),
            default => ['Tersedia', 'ok'],
        };
    }
}
