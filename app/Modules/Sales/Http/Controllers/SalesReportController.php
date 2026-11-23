<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Reports\SalesReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesReportController extends Controller
{
    public function __invoke(Request $request, SalesReportService $svc): JsonResponse
    {
        $d = $request->validate([
            'dari' => ['required', 'date'], 'sampai' => ['required', 'date', 'after_or_equal:dari'],
            'kelompok' => ['sometimes', 'in:bulan,pelanggan,barang,faktur'], 'contact_id' => ['sometimes', 'integer'],
            'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json(['data' => $svc->build(
            $d['kelompok'] ?? 'bulan', $request->date('dari')->toDateString(), $request->date('sampai')->toDateString(),
            $d['contact_id'] ?? null, $d['before_id'] ?? null, (int) ($d['limit'] ?? 50)
        )]);
    }
}
