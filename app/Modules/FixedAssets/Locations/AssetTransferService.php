<?php

namespace App\Modules\FixedAssets\Locations;

use App\Models\User;
use App\Modules\FixedAssets\FixedAssetException;
use App\Modules\FixedAssets\Models\AssetLocation;
use App\Modules\FixedAssets\Models\AssetTransfer;
use App\Modules\FixedAssets\Models\FixedAsset;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Pindah Aset (UC-56): hanya mengubah lokasi dan mencatat riwayat. TIDAK membuat jurnal (Tahap 3, bagian 5). */
class AssetTransferService
{
    public function __construct(private CurrentCompany $current, private AuditLogger $audit)
    {
    }

    public function move(int $assetId, int $tujuanId, string $tanggal, ?string $keterangan, User $user): AssetTransfer
    {
        $tgl = Carbon::parse($tanggal)->toDateString();

        return DB::transaction(function () use ($assetId, $tujuanId, $tgl, $keterangan, $user) {
            $a = FixedAsset::query()->lockForUpdate()->findOrFail($assetId);
            if ($a->status !== 'aktif') {
                throw new FixedAssetException("Aset {$a->kode} sudah dilepas dan tidak bisa dipindah.", 'asset_disposed', 409);
            }
            $tujuan = AssetLocation::query()->find($tujuanId) ?? throw new FixedAssetException('Lokasi tujuan tidak ditemukan.', 'location_not_found', 404);
            if (! $tujuan->is_aktif) {
                throw new FixedAssetException("Lokasi tujuan '{$tujuan->kode}' nonaktif.", 'location_inactive');
            }
            if ($a->location_id !== null && (int) $a->location_id === $tujuanId) {
                throw new FixedAssetException('Aset sudah berada di lokasi tersebut.', 'same_location');
            }
            if ($tgl < $a->tanggal_perolehan->toDateString()) {
                throw new FixedAssetException('Tanggal pindah tidak boleh sebelum tanggal perolehan aset.', 'transfer_before_acquisition');
            }

            $asal = $a->location_id !== null ? (int) $a->location_id : null;
            $t = AssetTransfer::create([
                'asset_id' => $a->getKey(), 'lokasi_asal_id' => $asal, 'lokasi_tujuan_id' => $tujuanId, 'tanggal' => $tgl,
                'keterangan' => $keterangan !== null && trim($keterangan) !== '' ? mb_substr(trim($keterangan), 0, 500) : null, 'created_by' => $user->getKey(),
            ]);
            $a->forceFill(['location_id' => $tujuanId, 'updated_by' => $user->getKey()])->save();
            $this->audit->log('asset_transfer', (int) $t->getKey(), 'create', ['location_id' => $asal], ['location_id' => $tujuanId, 'asset_id' => (int) $a->getKey(), 'tanggal' => $tgl], null, null, (int) $user->getKey());

            return $t;
        });
    }

    public function history(?int $assetId, ?int $beforeId, int $limit = 50): array
    {
        $q = AssetTransfer::query()->orderByDesc('id');
        if ($assetId) {
            $q->where('asset_id', $assetId);
        }
        if ($beforeId) {
            $q->where('id', '<', $beforeId);
        }
        $rows = $q->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit)->values();

        return [
            'data' => $rows->map(fn (AssetTransfer $t) => [
                'id' => (int) $t->id, 'asset_id' => (int) $t->asset_id, 'lokasi_asal_id' => $t->lokasi_asal_id, 'lokasi_tujuan_id' => (int) $t->lokasi_tujuan_id,
                'tanggal' => $t->tanggal->toDateString(), 'keterangan' => $t->keterangan,
            ])->all(),
            'next_before_id' => $more ? (int) $rows->last()->id : null,
        ];
    }
}
