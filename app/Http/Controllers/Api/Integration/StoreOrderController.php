<?php

namespace App\Http\Controllers\Api\Integration;

use App\Http\Controllers\Controller;
use App\Services\Integration\Ecommerce\EcommerceStoreService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pintu masuk pesanan dari toko online sendiri. Publik (tanpa login pengguna); keamanan = kunci API per koneksi di header
 * X-Store-Key (atau Authorization: Bearer). Idempoten menurut order_id: kirim ulang mengembalikan pesanan yang sama (HTTP 200).
 */
class StoreOrderController extends Controller
{
    public function store(Request $request, EcommerceStoreService $svc): JsonResponse
    {
        $conn = EcommerceStoreService::authenticate($request->header('X-Store-Key') ?: $request->bearerToken());
        if (! $conn) {
            return response()->json(['message' => 'Kunci API toko tidak valid.'], 401);
        }

        try {
            $res = $svc->importAs($conn, (array) $request->json()->all());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['message' => 'Data pesanan tidak valid.', 'errors' => $e->errors()], 422);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $res], $res['created'] ? 201 : 200);
    }
}
