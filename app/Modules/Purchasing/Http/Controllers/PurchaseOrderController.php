<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Orders\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseOrderService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'string', 'max:20'], 'contact_id' => ['sometimes', 'integer'], 'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100']]);
        $limit = (int) $request->input('limit', 50);
        $q = PurchaseOrder::query()->orderByDesc('id');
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

    public function open(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->service->open($id, $request->user()), true)]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:500']]);

        return response()->json(['data' => $this->present($this->service->cancel($id, $d['alasan'], $request->user()), true)]);
    }

    public function close(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->service->close($id, $request->user()), true)]);
    }

    private function present(PurchaseOrder $d, bool $full): array
    {
        $o = $d->only(['id', 'public_id', 'nomor', 'status', 'contact_id', 'kode_mata_uang', 'subtotal', 'diskon', 'dpp', 'total_pajak', 'total', 'tanggal_diharapkan', 'payment_term_id', 'memo', 'alasan_batal', 'version']);
        $o['tanggal'] = $d->tanggal->toDateString();
        $o['diposting_pada'] = $d->diposting_pada?->toIso8601String();
        $o['void_pada'] = $d->void_pada?->toIso8601String();
        if ($full) {
            $o['lines'] = $d->lines->map(fn ($l) => $l->only(['line_no', 'item_id', 'account_id', 'po_line_id', 'deskripsi', 'qty', 'unit_id', 'harga', 'diskon_persen', 'tax_code_id', 'jumlah', 'warehouse_id', 'qty_diterima', 'qty_sisa']))->values();
        }

        return $o;
    }
}
