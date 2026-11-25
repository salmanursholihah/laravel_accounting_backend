<?php

namespace App\Http\Controllers\Api\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Accounting\AccountHistoryLedgerReportRequest;
use App\Http\Requests\Api\Accounting\TrialBalanceLedgerReportRequest;
use App\Services\Accounting\Ledger\AccountBalanceService;
use App\Services\Accounting\Ledger\AccountHistoryService;
use App\Models\AccountingPeriod;
use Illuminate\Http\JsonResponse;

/** Histori Akun (UC-22) dan Neraca Saldo. */
class LedgerReportController extends Controller
{
    public function accountHistory(AccountHistoryLedgerReportRequest $request, AccountHistoryService $svc): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $svc->history(
            (int) $d['account_id'],
            $request->date('dari')->toDateString(),
            $request->date('sampai')->toDateString(),
            $d['cursor'] ?? null,
            (int) ($d['limit'] ?? 100),
            $request->boolean('termasuk_penutup'),
        )]);
    }

    public function trialBalance(TrialBalanceLedgerReportRequest $request, AccountBalanceService $svc): JsonResponse
    {
        $d = $request->validated();
        $period = AccountingPeriod::query()->findOrFail((int) $d['period_id']); // terfilter perusahaan aktif

        return response()->json(['data' => $svc->trialBalance($period, $request->boolean('termasuk_penutup'))]);
    }
}
