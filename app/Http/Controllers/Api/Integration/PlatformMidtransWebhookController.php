<?php

namespace App\Http\Controllers\Api\Integration;

use App\Http\Controllers\Controller;
use App\Services\Platform\Billing\SubscriptionBilling;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * SA-13: notifikasi pembayaran LANGGANAN dari akun Midtrans platform. Endpoint publik terpisah dari webhook tenant
 * (/api/v1/webhooks/midtrans) karena tagihan dan kunci penandatangannya berbeda. Keamanan = tanda tangan + jumlah + idempotensi.
 */
class PlatformMidtransWebhookController extends Controller
{
    public function __invoke(Request $r, SubscriptionBilling $billing): JsonResponse
    {
        [$code, $body] = $billing->handleNotification((array) $r->json()->all());

        return response()->json($body, $code);
    }
}
