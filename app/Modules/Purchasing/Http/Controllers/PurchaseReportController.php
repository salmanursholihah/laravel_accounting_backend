<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Purchasing\Reports\PurchaseReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseReportController extends Controller
{
    public function __invoke(Request $request, PurchaseReportService $svc): JsonResponse
    {
        $d = $request->validate([
            'dari' => ['required', 'date'], 'sampai' => ['required', 'date', 'after_or_equal:dari'],
            'kelompok' => ['sometimes', 'in:bulan,pemasok,barang,faktur'], 'contact_id' => ['sometimes', 'integer'],
            'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json(['data' => $svc->build(
            $d['kelompok'] ?? 'bulan', $request->date('dari')->toDateString(), $request->date('sampai')->toDateString(),
            $d['contact_id'] ?? null, $d['before_id'] ?? null, (int) ($d['limit'] ?? 50)
        )]);
    }
}
