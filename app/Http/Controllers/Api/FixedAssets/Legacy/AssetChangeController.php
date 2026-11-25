<?php

namespace App\Http\Controllers\Api\FixedAssets\Legacy;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\FixedAssets\IndexAssetChangeRequest;
use App\Http\Requests\Api\FixedAssets\PreviewAssetChangeRequest;
use App\Services\FixedAssets\Changes\AssetChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * LEGACY -- tidak terdaftar di routes (dipindah di Fase 7). Aman dihapus kalau sudah pasti tidak dipakai.
 * Lokasi semula: app/Http/Controllers/Api/FixedAssets/AssetChangeController.php
 */
/** Perubahan Aset Tetap (draf). Posting dan Void lewat endpoint generik documents/asset_change/{id}/post|void. */
class AssetChangeController extends Controller
{
    public function index(IndexAssetChangeRequest $request, AssetChangeService $svc): JsonResponse
    {
        $r = $svc->list($request->only(['status', 'asset_id', 'before_id', 'limit']));

        return response()->json(['data' => $r['data']->map(fn ($c) => $svc->present($c))->values(), 'next_before_id' => $r['next_before_id']]);
    }

    public function preview(PreviewAssetChangeRequest $request, AssetChangeService $svc): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $svc->preview(
            (int) $d['asset_id'], $d['tanggal'], $d['tambah_harga'] ?? '0', isset($d['umur_baru']) ? (int) $d['umur_baru'] : null,
            $d['residu_baru'] ?? null, isset($d['akun_sumber_id']) ? (int) $d['akun_sumber_id'] : null,
        )]);
    }

    public function show(int $id, AssetChangeService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->present($svc->find($id))]);
    }

    public function store(Request $request, AssetChangeService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->present($svc->create($request->validate($svc->rules()), $request->user()))], 201);
    }

    public function update(Request $request, int $id, AssetChangeService $svc): JsonResponse
    {
        $rules = array_map(fn ($r) => array_merge(['sometimes'], array_values(array_filter($r, fn ($x) => $x !== 'required' && $x !== 'sometimes'))), $svc->rules());

        return response()->json(['data' => $svc->present($svc->update($id, $request->validate($rules), $request->user()))]);
    }

    public function destroy(Request $request, int $id, AssetChangeService $svc): JsonResponse
    {
        $svc->delete($id, $request->user());

        return response()->json(null, 204);
    }
}
