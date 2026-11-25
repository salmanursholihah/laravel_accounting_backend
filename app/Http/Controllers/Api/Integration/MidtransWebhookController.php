<?php

namespace App\Http\Controllers\Api\Integration;

use App\Http\Controllers\Controller;
use App\Services\Integration\MidtransNotificationHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Endpoint publik di luar autentikasi; keamanan = tanda tangan + idempotensi (Tahap 8 bagian 6). */
class MidtransWebhookController extends Controller
{
    public function __invoke(Request $r, MidtransNotificationHandler $h): JsonResponse
    {
        [$code, $body] = $h->handle((array) $r->json()->all());

        return response()->json($body, $code);
    }
}
