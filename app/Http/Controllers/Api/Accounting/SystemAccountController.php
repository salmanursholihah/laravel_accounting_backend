<?php

namespace App\Http\Controllers\Api\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Accounting\UpdateSystemAccountRequest;
use App\Services\Accounting\ChartOfAccounts\SystemAccountService;
use Illuminate\Http\JsonResponse;

class SystemAccountController extends Controller
{
    public function index(SystemAccountService $service): JsonResponse
    {
        return response()->json(['data' => $service->all()]);
    }

    public function update(UpdateSystemAccountRequest $request, string $key, SystemAccountService $service): JsonResponse
    {
        $data = $request->validated();
        $service->map($key, (int) $data['account_id'], (int) $request->user()->getKey());

        return response()->json(['data' => $service->all()]);
    }
}
