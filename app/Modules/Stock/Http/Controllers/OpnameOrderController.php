<?php

namespace App\Modules\Stock\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Stock\Models\StockOpnameOrder;
use App\Modules\Stock\Opname\OpnameOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Perintah Stok Opname: daftar, buat (snapshot), lembar hitung (show), batalkan. */
class OpnameOrderController extends Controller
{
    public function __construct(private OpnameOrderService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'in:berjalan,selesai,batal'], 'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100']]);
        $limit = (int) $request->input('limit', 50);
        $q = StockOpnameOrder::query()->orderByDesc('id');
        if ($request->filled('status')) {
            $q->where('status', $request->input('status'));
        }
        if ($request->filled('before_id')) {
            $q->where('id', '<', $request->integer('before_id'));
        }
        $rows = $q->limit($limit + 1)->get();

        return response()->json(['data' => $rows->take($limit)->map(fn ($o) => $this->present($o, false))->values(), 'next_before_id' => $rows->count() > $limit ? $rows->take($limit)->last()->id : null]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->service->find($id), true)]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($this->service->create($request->validate($this->service->rules()), $request->user()), true)], 201);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->service->cancel($id, $request->user()), true)]);
    }

    private function present(StockOpnameOrder $o, bool $lines): array
    {
        $r = [
            'id' => (int) $o->id, 'public_id' => $o->public_id, 'nomor' => $o->nomor, 'tanggal' => $o->tanggal->toDateString(), 'status' => $o->status,
            'warehouse_id' => (int) $o->warehouse_id, 'catatan' => $o->catatan, 'version' => (int) $o->version,
        ];
        if (! $lines) {
            return $r;
        }
        $items = DB::table('items')->whereIn('id', $o->lines->pluck('item_id'))->get(['id', 'kode', 'nama'])->keyBy('id');

        return $r + ['lines' => $o->lines->map(fn ($l) => [
            'item_id' => (int) $l->item_id, 'kode' => $items[$l->item_id]->kode ?? null, 'nama' => $items[$l->item_id]->nama ?? null, 'qty_sistem' => (string) $l->qty_sistem,
        ])->values()];
    }
}
