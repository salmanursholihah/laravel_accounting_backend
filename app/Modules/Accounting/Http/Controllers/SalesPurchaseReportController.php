<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Reports\SalesPurchaseReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Laporan Penjualan (izin umur_piutang: Owner/Admin/Akuntan/Kasir) dan Laporan Pembelian (izin umur_utang: Owner/Admin/Akuntan/Purchasing).
 * Dipisah dari laporan_keuangan agar Kasir dan Purchasing melihat laporan transaksinya saja, sesuai matriks Tahap 2.
 */
class SalesPurchaseReportController extends Controller
{
    public function sales(Request $request, SalesPurchaseReportService $svc): JsonResponse
    {
        return $this->run($request, $svc, 'penjualan');
    }

    public function purchases(Request $request, SalesPurchaseReportService $svc): JsonResponse
    {
        return $this->run($request, $svc, 'pembelian');
    }

    private function run(Request $request, SalesPurchaseReportService $svc, string $sisi): JsonResponse
    {
        $d = $request->validate([
            'dari' => ['required', 'date'],
            'sampai' => ['required', 'date', 'after_or_equal:dari'],
            'kelompok' => ['sometimes', 'in:' . implode(',', SalesPurchaseReportService::KELOMPOK)],
        ]);

        return response()->json(['data' => $svc->build($sisi, $request->date('dari')->toDateString(), $request->date('sampai')->toDateString(), $d['kelompok'] ?? 'kontak')]);
    }
}
