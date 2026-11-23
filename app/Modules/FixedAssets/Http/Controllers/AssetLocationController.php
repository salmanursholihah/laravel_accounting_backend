<?php

namespace App\Modules\FixedAssets\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FixedAssets\Locations\AssetLocationService;
use App\Modules\FixedAssets\Locations\AssetTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    public function store(Request $request, AssetLocationService $svc): JsonResponse
    {
        $d = $request->validate(['kode' => ['required', 'string', 'max:30'], 'nama' => ['required', 'string', 'max:150'], 'parent_id' => ['sometimes', 'nullable', 'integer']]);

        return response()->json(['data' => $svc->present($svc->create($d, $request->user()))], 201);
    }

    public function update(Request $request, int $id, AssetLocationService $svc): JsonResponse
    {
        $d = $request->validate(['kode' => ['sometimes', 'string', 'max:30'], 'nama' => ['sometimes', 'string', 'max:150'], 'parent_id' => ['sometimes', 'nullable', 'integer'], 'is_aktif' => ['sometimes', 'boolean']]);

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

    public function transfers(Request $request, AssetTransferService $svc): JsonResponse
    {
        $request->validate(['asset_id' => ['sometimes', 'integer'], 'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100']]);

        return response()->json($svc->history($request->filled('asset_id') ? $request->integer('asset_id') : null, $request->filled('before_id') ? $request->integer('before_id') : null, (int) $request->input('limit', 50)));
    }

    public function move(Request $request, AssetTransferService $svc): JsonResponse
    {
        $d = $request->validate(['asset_id' => ['required', 'integer'], 'lokasi_tujuan_id' => ['required', 'integer'], 'tanggal' => ['required', 'date'], 'keterangan' => ['nullable', 'string', 'max:500']]);
        $t = $svc->move((int) $d['asset_id'], (int) $d['lokasi_tujuan_id'], $d['tanggal'], $d['keterangan'] ?? null, $request->user());

        return response()->json(['data' => ['id' => (int) $t->id, 'asset_id' => (int) $t->asset_id, 'lokasi_asal_id' => $t->lokasi_asal_id, 'lokasi_tujuan_id' => (int) $t->lokasi_tujuan_id, 'tanggal' => $t->tanggal->toDateString()]], 201);
    }
}
