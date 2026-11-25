<?php

namespace App\Http\Controllers\Api\FixedAssets\Legacy;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\FixedAssets\IndexAssetTransferRequest;
use App\Http\Requests\Api\FixedAssets\MoveAssetLocationRequest;
use App\Http\Requests\Api\FixedAssets\StoreAssetLocationRequest;
use App\Http\Requests\Api\FixedAssets\UpdateAssetLocationRequest;
use App\Services\FixedAssets\Locations\AssetLocationService;
use App\Services\FixedAssets\Locations\AssetTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * LEGACY -- tidak terdaftar di routes (dipindah di Fase 7). Aman dihapus kalau sudah pasti tidak dipakai.
 * Lokasi semula: app/Http/Controllers/Api/FixedAssets/AssetLocationController.php
 */
/** Lokasi Aset, Pindah Aset, dan Aset per Lokasi. Hak: pindah_aset (master + pindah) dan aset_per_lokasi (laporan). */
class AssetLocationController extends Controller
{
    public function index(AssetLocationService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->list()]);
    }

    public function show(int $id, AssetLocationService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->present($svc->find($id))]);
    }

    public function store(StoreAssetLocationRequest $request, AssetLocationService $svc): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $svc->present($svc->create($d, $request->user()))], 201);
    }

    public function update(UpdateAssetLocationRequest $request, int $id, AssetLocationService $svc): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $svc->present($svc->update($id, $d, $request->user()))]);
    }

    public function destroy(Request $request, int $id, AssetLocationService $svc): JsonResponse
    {
        $svc->delete($id, $request->user());

        return response()->json(null, 204);
    }

    public function report(AssetLocationService $svc): JsonResponse
    {
        return response()->json($svc->report());
    }

    public function transfers(IndexAssetTransferRequest $request, AssetTransferService $svc): JsonResponse
    {
        return response()->json($svc->history($request->filled('asset_id') ? $request->integer('asset_id') : null, $request->filled('before_id') ? $request->integer('before_id') : null, (int) $request->input('limit', 50)));
    }

    public function move(MoveAssetLocationRequest $request, AssetTransferService $svc): JsonResponse
    {
        $d = $request->validated();
        $t = $svc->move((int) $d['asset_id'], (int) $d['lokasi_tujuan_id'], $d['tanggal'], $d['keterangan'] ?? null, $request->user());

        return response()->json(['data' => ['id' => (int) $t->id, 'asset_id' => (int) $t->asset_id, 'lokasi_asal_id' => $t->lokasi_asal_id, 'lokasi_tujuan_id' => (int) $t->lokasi_tujuan_id, 'tanggal' => $t->tanggal->toDateString()]], 201);
    }
}