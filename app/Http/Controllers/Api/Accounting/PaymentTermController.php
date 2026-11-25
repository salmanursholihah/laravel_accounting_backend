<?php

namespace App\Http\Controllers\Api\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Accounting\StorePaymentTermRequest;
use App\Http\Resources\PaymentTermResource;
use App\Models\PaymentTerm;
use App\Services\Accounting\PaymentTerms\PaymentTermService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentTermController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = PaymentTerm::query()->orderBy('jumlah_hari')->orderBy('nama');
        if ($request->boolean('aktif')) {
            $q->where('is_aktif', true);
        }

        return response()->json(['data' => $q->get()->map(fn (PaymentTerm $t) => PaymentTermResource::make($t)->resolve())->values()]);
    }

    public function store(StorePaymentTermRequest $request, PaymentTermService $terms): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => PaymentTermResource::make($terms->create($data, $request->user()))->resolve()], 201);
    }

    public function update(Request $request, int $id, PaymentTermService $terms): JsonResponse
    {
        $term = PaymentTerm::query()->findOrFail($id);

        $data = $request->validate([
            'nama' => ['sometimes', 'string', 'max:80'],
            'jumlah_hari' => ['sometimes', 'integer', 'between:0,3650'],
            'diskon_persen' => ['sometimes', 'numeric', 'between:0,100'],
            'diskon_hari' => ['sometimes', 'integer', 'between:0,3650'],
            'is_aktif' => ['sometimes', 'boolean'],
        ]);

        return response()->json(['data' => PaymentTermResource::make($terms->update($term, $data, $request->user()))->resolve()]);
    }

    public function destroy(int $id, PaymentTermService $terms): JsonResponse
    {
        $terms->delete(PaymentTerm::query()->findOrFail($id));

        return response()->json(['message' => 'Syarat pembayaran dihapus.']);
    }
}