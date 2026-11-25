<?php

namespace App\Http\Controllers\Api\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Accounting\CashFlowRequest;
use App\Services\Accounting\Reports\CashFlowService;
use Illuminate\Http\JsonResponse;

/** Laporan Arus Kas (fitur laporan_keuangan). */
class CashFlowController extends Controller
{
    public function __invoke(CashFlowRequest $request, CashFlowService $svc): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $svc->build($request->date('dari')->toDateString(), $request->date('sampai')->toDateString(), $d['mode'] ?? 'ringkas')]);
    }
}
