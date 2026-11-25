<?php

namespace App\Http\Controllers\Api\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Accounting\BalanceSheetFinancialReportRequest;
use App\Http\Requests\Api\Accounting\GeneralLedgerFinancialReportRequest;
use App\Http\Requests\Api\Accounting\IncomeStatementFinancialReportRequest;
use App\Models\AccountingPeriod;
use App\Services\Accounting\Reports\FinancialStatementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/** Neraca, Laba Rugi, Buku Besar (6B). Izin: fitur laporan_keuangan (Owner, Admin, Akuntan). */
class FinancialReportController extends Controller
{
    public function balanceSheet(BalanceSheetFinancialReportRequest $request, FinancialStatementService $svc): JsonResponse
    {
        $d = $request->validated();
        $period = AccountingPeriod::query()->findOrFail((int) $d['period_id']); // terfilter perusahaan aktif

        return response()->json(['data' => $svc->balanceSheet($period, $d['mode'] ?? 'rinci', $d['bandingkan'] ?? null)]);
    }

    public function incomeStatement(IncomeStatementFinancialReportRequest $request, FinancialStatementService $svc): JsonResponse
    {
        $d = $request->validated();
        $dari = AccountingPeriod::query()->findOrFail((int) $d['dari_period_id']);
        $sampai = isset($d['sampai_period_id']) ? AccountingPeriod::query()->findOrFail((int) $d['sampai_period_id']) : $dari;

        if ($sampai->tanggal_selesai->lt($dari->tanggal_mulai)) {
            throw ValidationException::withMessages(['sampai_period_id' => 'Periode akhir tidak boleh lebih awal dari periode awal.']);
        }

        return response()->json(['data' => $svc->incomeStatement($dari, $sampai, $d['mode'] ?? 'rinci', $d['bandingkan'] ?? null)]);
    }

    public function generalLedger(GeneralLedgerFinancialReportRequest $request, FinancialStatementService $svc): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $svc->generalLedger(
            $request->date('dari')->toDateString(),
            $request->date('sampai')->toDateString(),
            $d['cursor'] ?? null,
            (int) ($d['limit'] ?? 50),
            $request->boolean('termasuk_penutup'),
        )]);
    }
}
