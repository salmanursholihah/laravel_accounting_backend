<?php

namespace App\Http\Controllers\Api\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Stock\UpdateOpeningStockRequest;
use App\Services\Accounting\Support\Money;
use App\Services\Stock\OpeningStock\OpeningStockService;
use Illuminate\Http\JsonResponse;

/** Saldo awal stok. Posting dan Void lewat /opening-balances/post dan /opening-balances/void (satu jurnal saldo awal). */
class OpeningStockController extends Controller
{
    public function index(OpeningStockService $svc): JsonResponse
    {
        $rows = $svc->rows();

        return response()->json(['data' => [
            'status' => $svc->isPosted() ? 'posted' : 'draft',
            'total_nilai' => Money::round(Money::sum($rows->pluck('nilai')->all())),
            'rows' => $rows,
        ]]);
    }

    public function update(UpdateOpeningStockRequest $request, OpeningStockService $svc): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => ['baris' => $svc->save($data['rows'], $request->user())]]);
    }
}
