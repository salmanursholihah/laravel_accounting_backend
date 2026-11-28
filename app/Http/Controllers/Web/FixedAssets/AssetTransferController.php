<?php

namespace App\Http\Controllers\Web\FixedAssets;

use App\Exceptions\FixedAssetException;
use App\Http\Controllers\Controller;
use App\Services\FixedAssets\Locations\AssetLocationService;
use App\Services\FixedAssets\Locations\AssetTransferService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Pindah Aset (UC-56), halaman Web: form pindah lokasi dan riwayat pindah. Hanya mengubah lokasi dan mencatat riwayat, TANPA jurnal.
 * Aturan (aset aktif, lokasi tujuan aktif dan berbeda, tanggal tidak sebelum perolehan) ada di AssetTransferService, sama dengan API.
 * Hak: fitur pindah_aset (lihat = view, pindah = create).
 */
class AssetTransferController extends Controller
{
    private const FITUR = 'pindah_aset';

    public function index(Request $request, AssetTransferService $svc, AssetLocationService $locations, PermissionChecker $checker): View
    {
        $f = $request->validate(['asset_id' => ['sometimes', 'nullable', 'integer'], 'before_id' => ['sometimes', 'nullable', 'integer']]);
        $hist = $svc->history(! empty($f['asset_id']) ? (int) $f['asset_id'] : null, ! empty($f['before_id']) ? (int) $f['before_id'] : null, 25);

        $allLocs = collect($locations->list());
        $cid = app(CurrentCompany::class)->id();
        $assets = DB::table('fixed_assets')->where('company_id', $cid)->orderBy('kode')->get(['id', 'kode', 'nama', 'status', 'location_id']);
        $locName = $allLocs->mapWithKeys(fn (array $l) => [$l['id'] => $l['path']])->all();

        return view('pages.fixed-assets.transfers.index', [
            'f' => $f, 'rows' => $hist['data'], 'next' => $hist['next_before_id'],
            'assetNames' => $assets->mapWithKeys(fn ($a) => [(int) $a->id => "{$a->kode} - {$a->nama}"])->all(),
            'movable' => $assets->where('status', 'aktif')->mapWithKeys(fn ($a) => [(int) $a->id => "{$a->kode} - {$a->nama} (" . ($a->location_id ? ($locName[(int) $a->location_id] ?? '?') : 'tanpa lokasi') . ')'])->all(),
            'targets' => $allLocs->where('is_aktif', true)->mapWithKeys(fn (array $l) => [$l['id'] => "{$l['kode']} - {$l['path']}"])->all(),
            'locName' => $locName,
            'canMove' => $checker->can($request->user(), self::FITUR, 'create'),
        ]);
    }

    public function store(Request $request, AssetTransferService $svc): RedirectResponse
    {
        $d = $request->validate([
            'asset_id' => ['required', 'integer'], 'lokasi_tujuan_id' => ['required', 'integer'],
            'tanggal' => ['required', 'date'], 'keterangan' => ['nullable', 'string', 'max:500'],
        ], [], ['asset_id' => 'aset', 'lokasi_tujuan_id' => 'lokasi tujuan', 'tanggal' => 'tanggal pindah']);

        try {
            $svc->move((int) $d['asset_id'], (int) $d['lokasi_tujuan_id'], $d['tanggal'], $d['keterangan'] ?? null, $request->user());
        } catch (FixedAssetException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.fixed-assets.transfers.index')->with('success', 'Aset dipindahkan. Tidak ada jurnal yang dibuat.');
    }
}
