<?php

namespace App\Http\Controllers\Api\Sales;

use App\Http\Controllers\Controller;
use App\Services\Sales\CheckIn\CheckInService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API Check In untuk aplikasi mobile (Flutter): POST mencatat, GET melihat riwayat. Header X-Company-Id seperti endpoint lain. */
class CheckInController extends Controller
{
    public function __construct(private CheckInService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'user_id' => ['sometimes', 'nullable', 'integer'], 'contact_id' => ['sometimes', 'nullable', 'integer'],
            'dari' => ['sometimes', 'nullable', 'date'], 'sampai' => ['sometimes', 'nullable', 'date'], 'saya' => ['sometimes', 'boolean'],
        ]);
        if ($request->boolean('saya')) {
            $f['user_id'] = $request->user()->getKey();
        }

        return response()->json(['data' => $this->service->list($f, 200)->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate($this->service->rules());
        try {
            $row = $this->service->record($d, $request->user());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $row], 201);
    }
}
