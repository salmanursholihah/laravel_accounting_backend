<?php

namespace App\Http\Controllers\Api\Sales;

use App\Http\Controllers\Controller;
use App\Services\Sales\Invoices\SalesInvoiceService;
use Illuminate\Http\JsonResponse;

class SalesInvoiceBillableController extends Controller
{
    /** Baris Pengiriman Posted yang masih bisa ditagih, untuk "salin dari Pengiriman" di form faktur. */
    public function show(int $deliveryId, SalesInvoiceService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->billable($deliveryId)]);
    }
}
