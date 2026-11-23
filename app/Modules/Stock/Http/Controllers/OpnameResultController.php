<?php

namespace App\Modules\Stock\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Stock\Models\StockOpnameResult;
use App\Modules\Stock\Opname\OpnameResultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CRUD Draft Hasil Stok Opname. Posting/Void lewat /documents/stock_opname_result/{id}/post|void. */
class OpnameResultController extends Controller
{
    public function __construct(private OpnameResultService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'in:draft,pending_approval,posted,void'], 'order_id' => ['sometimes', 'integer'], 'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100']]);
        $limit = (int) $request->input('limit', 50);
        $q = StockOpnameResult::query()->withCount('lines')->orderByDesc('id');
        foreach (['status', 'order_id'] as $f) {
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

    private function present(StockOpnameResult $d, bool $lines): array
    {
        $o = [
            'id' => (int) $d->id, 'public_id' => $d->public_id, 'nomor' => $d->nomor, 'tanggal' => $d->tanggal->toDateString(), 'status' => $d->status,
            'order_id' => (int) $d->order_id, 'warehouse_id' => (int) $d->warehouse_id, 'memo' => $d->memo, 'journal_id' => $d->journal_id, 'version' => (int) $d->version,
            'diposting_pada' => $d->diposting_pada?->toIso8601String(), 'void_pada' => $d->void_pada?->toIso8601String(), 'alasan_void' => $d->alasan_void,
        ];

        return $lines
            ? $o + ['lines' => $d->lines->map(fn ($l) => ['line_no' => (int) $l->line_no, 'item_id' => (int) $l->item_id, 'deskripsi' => $l->deskripsi, 'qty_sistem' => (string) $l->qty_sistem, 'qty_fisik' => (string) $l->qty_fisik, 'qty_selisih' => (string) $l->qty_selisih, 'harga_satuan' => $l->harga_satuan === null ? null : (string) $l->harga_satuan, 'nilai' => (string) $l->nilai])->values()]
            : $o + ['jumlah_baris' => (int) ($d->lines_count ?? 0)];
    }
}
