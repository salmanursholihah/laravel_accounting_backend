<?php

namespace App\Http\Controllers\Api\FixedAssets;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\FixedAssets\IndexAssetCategoryRequest;
use App\Http\Requests\Api\FixedAssets\StoreAssetCategoryRequest;
use App\Http\Requests\Api\FixedAssets\UpdateAssetCategoryRequest;
use App\Services\FixedAssets\Categories\AssetCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssetCategoryController extends Controller
{
    public function index(IndexAssetCategoryRequest $request, AssetCategoryService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->list($request->has('is_aktif') ? $request->boolean('is_aktif') : null)]);
    }

    public function store(StoreAssetCategoryRequest $request, AssetCategoryService $svc): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $svc->create($d, $request->user())], 201);
    }

    public function show(int $id, AssetCategoryService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->find($id)]);
    }

    public function update(UpdateAssetCategoryRequest $request, int $id, AssetCategoryService $svc): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $svc->update($id, $d, $request->user())]);
    }

    public function destroy(Request $request, int $id, AssetCategoryService $svc): JsonResponse
    {
        $svc->delete($id, $request->user());

        return response()->json(null, 204);
    }
}
