<?php

namespace App\Services\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Menu 7: katalog Toko Aplikasi. Yang bisa diubah: nama, deskripsi, harga, status (tersedia/segera), urutan, tampil/sembunyi.
 * Kode, route, dan cara hitung status ('cek') tetap di kode karena butuh implementasi fitur. Statistik pemasang hanya jumlah dan nama perusahaan.
 */
class CatalogAdminService
{
    public function update(User $actor, string $kode, array $d, string $reason): void
    {
        DB::transaction(function () use ($actor, $kode, $d, $reason) {
            $a = DB::table('marketplace_apps')->where('kode', $kode)->lockForUpdate()->first();
            if (! $a) {
                throw new DomainException('Aplikasi tidak ditemukan.');
            }
            if (! in_array($d['status'], ['tersedia', 'segera'], true)) {
                throw new DomainException('Status harus tersedia atau segera.');
            }
            $new = [
                'nama' => $d['nama'], 'deskripsi' => array_key_exists('deskripsi', $d) ? $d['deskripsi'] : $a->deskripsi,
                'harga' => ! array_key_exists('harga', $d) ? $a->harga : (($d['harga'] ?? '') === '' ? null : (float) $d['harga']),
                'status' => $d['status'], 'urutan' => (int) ($d['urutan'] ?? $a->urutan), 'is_active' => (bool) ($d['is_active'] ?? false),
            ];
            $norm = fn ($v) => $v === null ? '' : (is_bool($v) ? (string) (int) $v : (is_numeric($v) ? (string) (float) $v : (string) $v));
            $diff = [];
            foreach ($new as $k => $v) {
                if ($norm($a->{$k}) !== $norm($v)) {
                    $diff[$k] = ['dari' => $a->{$k}, 'ke' => is_bool($v) ? (int) $v : $v];
                }
            }
            DB::table('marketplace_apps')->where('id', $a->id)->update($new + ['updated_at' => now()]);
            PlatformAuditLog::record($actor, 'catalog.update', 'marketplace_app', (int) $a->id, $a->kode, $reason, ['perubahan' => $diff]);
        });
    }

    /**
     * Pemasang = perusahaan yang layanannya sudah siap/aktif menurut cara hitung 'cek'. Hanya id/nama perusahaan; null = tidak dilacak.
     * @return array{jumlah:?int, contoh:list<string>}
     */
    public function installers(string $cek, int $limit = 8): array
    {
        $q = match ($cek) {
            'midtrans' => DB::table('integration_configs')->where('provider', 'midtrans')->whereIn('status', ['aktif', 'active'])->select('company_id'),
            'ecommerce' => DB::table('ecommerce_connections')->where('status', 'aktif')->select('company_id'),
            'ai' => DB::table('ai_configs')->where('status', 'aktif')->select('company_id'),
            'npwp' => DB::table('companies')->whereNotNull('npwp')->where('npwp', '!=', '')->select('id as company_id'),
            default => null,
        };
        if (! $q) {
            return ['jumlah' => null, 'contoh' => []];
        }
        $ids = $q->distinct()->pluck('company_id');

        return [
            'jumlah' => $ids->count(),
            'contoh' => DB::table('companies')->whereIn('id', $ids->take($limit * 4))->where('status', 'active')->orderBy('nama')->limit($limit)->pluck('nama')->all(),
        ];
    }
}
