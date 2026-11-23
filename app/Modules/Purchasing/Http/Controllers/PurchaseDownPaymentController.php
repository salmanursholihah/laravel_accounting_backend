<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Purchasing\Models\PurchaseDownPayment;
use App\Modules\Purchasing\DownPayments\PurchaseDownPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseDownPaymentController extends Controller
{
    public function __construct(private PurchaseDownPaymentService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'string', 'max:20'], 'contact_id' => ['sometimes', 'integer'], 'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100']]);
        $limit = (int) $request->input('limit', 50);
        $q = PurchaseDownPayment::query()->orderByDesc('id');
        foreach (['status', 'contact_id'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->input($f));
            }
        }
        if ($request->filled('before_id')) {
            $q->where('id', '<', $request->integer('before_id'));
        }
        $rows = $q->limit($limit + 1)->get();

        return response()->json(['data' => $rows->take($limit)->map(fn ($d) => $this->present($d, false))->values(), 'next_before_id' => $rows->count() > $limit ? $rows->take($limit)->last()->id : null]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->service->find($id), true)]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($this->service->create($request->validate($this->service->rules()), $request->user()), true)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->service->update($id, $request->validate($this->service->rules()), $request->user()), true)]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->service->delete($id, $request->user());

        return response()->json(null, 204);
    }

    private function present(PurchaseDownPayment $d, bool $full): array
    {
        $o = $d->only(['id', 'public_id', 'nomor', 'status', 'contact_id', 'rekening_pembayaran_id', 'purchase_order_id', 'nominal', 'sisa_belum_dipakai', 'memo', 'journal_id', 'alasan_void', 'version']);
        $o['tanggal'] = $d->tanggal->toDateString();
        $o['diposting_pada'] = $d->diposting_pada?->toIso8601String();
        $o['void_pada'] = $d->void_pada?->toIso8601String();

        return $o;
    }
}
