<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Invoices\SalesInvoiceService;
use Illuminate\Http\JsonResponse;

class SalesInvoiceBillableController extends Controller
{
    /** Baris Pengiriman Posted yang masih bisa ditagih, untuk "salin dari Pengiriman" di form faktur. */
    public function show(int $deliveryId, SalesInvoiceService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->billable($deliveryId)]);
    }
}
