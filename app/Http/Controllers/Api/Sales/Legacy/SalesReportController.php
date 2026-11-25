<?php

namespace App\Http\Controllers\Api\Sales\Legacy;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Sales\SalesReportRequest;
use App\Services\Sales\Reports\SalesReportService;
use Illuminate\Http\JsonResponse;

/**
 * LEGACY -- tidak terdaftar di routes (dipindah di Fase 7). Aman dihapus kalau sudah pasti tidak dipakai.
 * Lokasi semula: app/Http/Controllers/Api/Sales/SalesReportController.php
 */
class SalesReportController extends Controller
{
    public function __invoke(SalesReportRequest $request, SalesReportService $svc): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $svc->build(
            $d['kelompok'] ?? 'bulan', $request->date('dari')->toDateString(), $request->date('sampai')->toDateString(),
            $d['contact_id'] ?? null, $d['before_id'] ?? null, (int) ($d['limit'] ?? 50)
        )]);
    }
}
