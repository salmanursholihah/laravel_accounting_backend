<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Reports\CashFlowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Laporan Arus Kas (fitur laporan_keuangan). */
class CashFlowController extends Controller
{
    public function __invoke(Request $request, CashFlowService $svc): JsonResponse
    {
        $d = $request->validate(['dari' => ['required', 'date'], 'sampai' => ['required', 'date', 'after_or_equal:dari'], 'mode' => ['sometimes', 'in:ringkas,rinci']]);

        return response()->json(['data' => $svc->build($request->date('dari')->toDateString(), $request->date('sampai')->toDateString(), $d['mode'] ?? 'ringkas')]);
    }
}
