<?php

namespace App\Http\Controllers\Api\FixedAssets;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\FixedAssets\IndexFixedAssetRequest;
use App\Http\Requests\Api\FixedAssets\StoreFixedAssetRequest;
use App\Http\Requests\Api\FixedAssets\UpdateFixedAssetRequest;
use App\Services\FixedAssets\Assets\FixedAssetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FixedAssetController extends Controller
{
    public function index(IndexFixedAssetRequest $request, FixedAssetService $svc): JsonResponse
    {
        $f = $request->validated();
        $r = $svc->list($f);

        return response()->json(['data' => $r['data'], 'next_before_id' => $r['next_before_id']]);
    }

    public function store(StoreFixedAssetRequest $request, FixedAssetService $svc): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $svc->create($d, $request->user())], 201);
    }

    public function show(int $id, FixedAssetService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->find($id)]);
    }

    public function update(UpdateFixedAssetRequest $request, int $id, FixedAssetService $svc): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $svc->update($id, $d, $request->user())]);
    }

    public function destroy(Request $request, int $id, FixedAssetService $svc): JsonResponse
    {
        $svc->delete($id, $request->user());

        return response()->json(null, 204);
    }

    public function schedule(int $id, FixedAssetService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->schedule($id)]);
    }
}
