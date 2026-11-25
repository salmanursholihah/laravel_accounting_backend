<?php

namespace App\Http\Controllers\Api\Purchasing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Purchasing\PurchaseReportRequest;
use App\Services\Purchasing\Reports\PurchaseReportService;
use Illuminate\Http\JsonResponse;

class PurchaseReportController extends Controller
{
    public function __invoke(PurchaseReportRequest $request, PurchaseReportService $svc): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $svc->build(
            $d['kelompok'] ?? 'bulan', $request->date('dari')->toDateString(), $request->date('sampai')->toDateString(),
            $d['contact_id'] ?? null, $d['before_id'] ?? null, (int) ($d['limit'] ?? 50)
        )]);
    }
}
