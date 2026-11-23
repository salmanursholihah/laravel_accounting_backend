<?php

namespace App\Modules\FixedAssets\Locations;

use App\Models\User;
use App\Modules\Accounting\Support\Money;
use App\Modules\FixedAssets\FixedAssetException;
use App\Modules\FixedAssets\Models\AssetLocation;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/** Master Lokasi Aset (pohon) dan laporan Aset per Lokasi. Pindah Aset ada di AssetTransferService. */
class AssetLocationService
{
    private const MAX_DEPTH = 8;

    public function __construct(private CurrentCompany $current, private AuditLogger $audit)
    {
    }

    public function list(): array
    {
        $all = AssetLocation::query()->orderBy('kode')->get();
        $by = $all->keyBy('id');

        return $all->map(fn (AssetLocation $l) => $this->present($l, $this->path($l, $by)))->values()->all();
    }

    public function find(int $id): AssetLocation
    {
        return AssetLocation::query()->findOrFail($id);
    }

    public function create(array $data, User $user): AssetLocation
    {
        return DB::transaction(function () use ($data, $user) {
            $kode = trim((string) ($data['kode'] ?? ''));
            $nama = trim((string) ($data['nama'] ?? ''));
            if ($kode === '' || $nama === '') {
                throw new FixedAssetException('Kode dan nama lokasi wajib diisi.', 'validation');
            }
            if (AssetLocation::query()->where('kode', $kode)->exists()) {
                throw new FixedAssetException("Kode lokasi '{$kode}' sudah dipakai.", 'duplicate_code', 409);
            }
            $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;
            if ($parentId !== null) {
                $this->assertParent($parentId, null);
            }

            $l = AssetLocation::create(['kode' => $kode, 'nama' => $nama, 'parent_id' => $parentId, 'is_aktif' => true, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->audit->log('asset_location', (int) $l->getKey(), 'create', null, $l->only(['kode', 'nama', 'parent_id']), null, null, (int) $user->getKey());

            return $l;
        });
    }

    public function update(int $id, array $data, User $user): AssetLocation
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $l = AssetLocation::query()->lockForUpdate()->findOrFail($id);
            $before = $l->only(['kode', 'nama', 'parent_id', 'is_aktif']);

            if (array_key_exists('kode', $data) && trim((string) $data['kode']) !== $l->kode) {
                $kode = trim((string) $data['kode']);
                if ($kode === '' || AssetLocation::query()->where('kode', $kode)->where('id', '!=', $id)->exists()) {
                    throw new FixedAssetException("Kode lokasi '{$kode}' kosong atau sudah dipakai.", 'duplicate_code', 409);
                }
                $l->kode = $kode;
            }
            if (array_key_exists('nama', $data)) {
                $nama = trim((string) $data['nama']);
                if ($nama === '') {
                    throw new FixedAssetException('Nama lokasi wajib diisi.', 'validation');
                }
                $l->nama = $nama;
            }
            if (array_key_exists('parent_id', $data)) {
                $parentId = $data['parent_id'] !== null ? (int) $data['parent_id'] : null;
                if ($parentId !== null) {
                    $this->assertParent($parentId, $id);
                }
                $l->parent_id = $parentId;
            }
            if (array_key_exists('is_aktif', $data)) {
                $aktif = (bool) $data['is_aktif'];
                if (! $aktif && $this->activeAssetCount($id) > 0) {
                    throw new FixedAssetException('Masih ada aset aktif di lokasi ini. Pindahkan dulu sebelum menonaktifkan.', 'location_in_use', 409);
                }
                $l->is_aktif = $aktif;
            }
            $l->updated_by = $user->getKey();
            $l->save();
            $this->audit->log('asset_location', $id, 'update', $before, $l->only(array_keys($before)), null, null, (int) $user->getKey());

            return $l;
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $l = AssetLocation::query()->lockForUpdate()->findOrFail($id);
            $cid = $this->current->id();
            $dipakai = AssetLocation::query()->where('parent_id', $id)->exists()
                || DB::table('fixed_assets')->where('company_id', $cid)->where('location_id', $id)->exists()
                || DB::table('asset_transfers')->where('company_id', $cid)->where(fn ($w) => $w->where('lokasi_asal_id', $id)->orWhere('lokasi_tujuan_id', $id))->exists();
            if ($dipakai) {
                throw new FixedAssetException('Lokasi punya sub-lokasi, aset, atau riwayat pindah dan tidak bisa dihapus. Nonaktifkan saja.', 'location_in_use', 409);
            }
            $this->audit->log('asset_location', $id, 'delete', $l->only(['kode', 'nama']), null, null, null, (int) $user->getKey());
            $l->delete();
        });
    }

    /** Aset per Lokasi: jumlah, harga perolehan, dan nilai buku aset AKTIF per lokasi langsung (tanpa roll-up ke induk). */
    public function report(): array
    {
        $cid = $this->current->id();
        $akum = DB::table('depreciation_schedules')->where('company_id', $cid)->where('jenis', 'komersial')->groupBy('asset_id')->selectRaw('asset_id, MAX(akumulasi) AS akum');

        $rows = DB::table('fixed_assets as a')->leftJoinSub($akum, 'd', 'd.asset_id', '=', 'a.id')
            ->where('a.company_id', $cid)->where('a.status', 'aktif')->groupBy('a.location_id')
            ->selectRaw('a.location_id AS location_id, COUNT(*) AS jumlah, SUM(a.harga_perolehan) AS harga, SUM(a.harga_perolehan - COALESCE(d.akum, a.akumulasi_awal, 0)) AS buku')
            ->get()->keyBy(fn ($r) => (int) ($r->location_id ?? 0));

        $by = AssetLocation::query()->get()->keyBy('id');
        $out = [];
        $tot = ['jumlah' => 0, 'harga' => '0', 'buku' => '0'];
        foreach ($rows as $key => $r) {
            $loc = $key ? $by->get($key) : null;
            $out[] = [
                'location_id' => $key ?: null, 'kode' => $loc?->kode, 'lokasi' => $key ? $this->path($loc, $by) : 'Tanpa lokasi',
                'jumlah_aset' => (int) $r->jumlah, 'harga_perolehan' => Money::round((string) $r->harga), 'nilai_buku' => Money::round((string) $r->buku),
            ];
            $tot = ['jumlah' => $tot['jumlah'] + (int) $r->jumlah, 'harga' => Money::add($tot['harga'], (string) $r->harga), 'buku' => Money::add($tot['buku'], (string) $r->buku)];
        }
        usort($out, fn ($x, $y) => strcmp((string) $x['lokasi'], (string) $y['lokasi']));

        return ['data' => $out, 'total' => ['jumlah_aset' => $tot['jumlah'], 'harga_perolehan' => Money::round($tot['harga']), 'nilai_buku' => Money::round($tot['buku'])]];
    }

    public function present(AssetLocation $l, ?string $path = null): array
    {
        return ['id' => (int) $l->id, 'kode' => $l->kode, 'nama' => $l->nama, 'parent_id' => $l->parent_id, 'is_aktif' => (bool) $l->is_aktif, 'path' => $path ?? $l->nama];
    }

    // ------------------------------------------------------------------------------------------ internal

    private function activeAssetCount(int $locId): int
    {
        return DB::table('fixed_assets')->where('company_id', $this->current->id())->where('location_id', $locId)->where('status', 'aktif')->count();
    }

    /** Induk harus ada, aktif, bukan diri sendiri/keturunannya (cegah siklus), dan kedalaman maksimum terjaga. */
    private function assertParent(int $parentId, ?int $selfId): void
    {
        $by = AssetLocation::query()->get()->keyBy('id');
        $p = $by->get($parentId) ?? throw new FixedAssetException('Lokasi induk tidak ditemukan.', 'location_not_found', 404);
        if (! $p->is_aktif) {
            throw new FixedAssetException("Lokasi induk '{$p->kode}' nonaktif.", 'location_inactive');
        }

        $depth = 1;
        for ($cur = $p; $cur !== null; $cur = $cur->parent_id ? $by->get($cur->parent_id) : null) {
            if ($selfId !== null && (int) $cur->id === $selfId) {
                throw new FixedAssetException('Lokasi tidak boleh menjadi induk dirinya sendiri atau keturunannya.', 'location_cycle');
            }
            if (++$depth > self::MAX_DEPTH) {
                throw new FixedAssetException('Kedalaman lokasi maksimum ' . self::MAX_DEPTH . ' tingkat.', 'location_too_deep');
            }
        }
    }

    private function path(AssetLocation $l, $by): string
    {
        $names = [];
        for ($cur = $l, $i = 0; $cur !== null && $i <= self::MAX_DEPTH + 2; $cur = $cur->parent_id ? $by->get($cur->parent_id) : null, $i++) {
            array_unshift($names, $cur->nama);
        }

        return implode(' > ', $names);
    }
}
