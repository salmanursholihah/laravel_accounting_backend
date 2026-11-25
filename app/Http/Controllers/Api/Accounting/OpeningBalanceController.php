<?php

namespace App\Http\Controllers\Api\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Accounting\UpdateOpeningBalanceRequest;
use App\Http\Requests\Api\Accounting\VoidOpeningBalanceRequest;
use App\Services\Accounting\Ledger\OpeningBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** UC-16 Saldo awal. */
class OpeningBalanceController extends Controller
{
    public function index(OpeningBalanceService $svc): JsonResponse
    {
        $active = $svc->activeJournal();

        return response()->json(['data' => [
            'status' => $active ? 'posted' : 'draft',
            'journal_id' => $active?->id,
            'nomor' => $active?->nomor,
            'rows' => $svc->rows(),
        ]]);
    }

    public function update(UpdateOpeningBalanceRequest $request, OpeningBalanceService $svc): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => ['baris' => $svc->save($data['rows'], $request->user())]]);
    }

    public function post(Request $request, OpeningBalanceService $svc): JsonResponse
    {
        $j = $svc->post($request->user());

        return response()->json(['data' => ['journal_id' => $j->id, 'nomor' => $j->nomor]], 201);
    }

    public function void(VoidOpeningBalanceRequest $request, OpeningBalanceService $svc): JsonResponse
    {
        $data = $request->validated();
        $rev = $svc->void($data['alasan'], $request->user());

        return response()->json(['data' => ['journal_id' => $rev->id, 'nomor' => $rev->nomor]]);
    }
}
