<?php

namespace App\Http\Controllers\Api\CashBank;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CashBank\ShowBankHistoryRequest;
use App\Services\CashBank\History\BankHistoryService;
use Illuminate\Http\JsonResponse;

/** Histori Bank per rekening: mutasi dari semua modul dengan saldo berjalan. */
class BankHistoryController extends Controller
{
    public function show(ShowBankHistoryRequest $request, int $id, BankHistoryService $service): JsonResponse
    {
        $q = $request->validated();

        return response()->json(['data' => $service->history(
            $id,
            $request->date('dari')->toDateString(),
            $request->date('sampai')->toDateString(),
            $q['cursor'] ?? null,
            (int) ($q['limit'] ?? 100),
        )]);
    }
}
