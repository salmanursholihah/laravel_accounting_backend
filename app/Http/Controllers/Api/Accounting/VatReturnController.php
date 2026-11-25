<?php

namespace App\Http\Controllers\Api\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Accounting\VatReturnRequest;
use App\Services\Accounting\Reports\VatReturnService;
use Illuminate\Http\JsonResponse;

class VatReturnController extends Controller
{
    public function __invoke(VatReturnRequest $r, VatReturnService $svc): JsonResponse
    {
        $d = $r->validated();

        return response()->json(['data' => $svc->build($d['masa'], (bool) ($d['rinci'] ?? false))]);
    }
}
