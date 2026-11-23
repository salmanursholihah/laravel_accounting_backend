<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Sales\Models\SalesQuotation;
use App\Modules\Sales\Orders\AbstractSalesOrderService;
use App\Modules\Sales\Quotations\SalesQuotationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesQuotationController extends AbstractSalesOrderController
{
    public function __construct(private SalesQuotationService $service)
    {
    }

    protected function service(): AbstractSalesOrderService
    {
        return $this->service;
    }

    protected function model(): string
    {
        return SalesQuotation::class;
    }

    protected function extraColumns(): array
    {
        return ['berlaku_sampai'];
    }

    /** Salin penawaran Open menjadi Pesanan draft. */
    public function toOrder(Request $request, int $id): JsonResponse
    {
        $so = $this->service->toOrder($id, $request->user());

        return response()->json(['data' => ['sales_order_id' => (int) $so->getKey(), 'status' => $so->status, 'total' => (string) $so->total]], 201);
    }
}
