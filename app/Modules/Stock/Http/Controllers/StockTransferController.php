<?php

namespace App\Modules\Stock\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Stock\Models\StockTransfer;
use App\Modules\Stock\Transfers\StockTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CRUD Draft Pemindahan Barang. Posting/Void lewat /documents/stock_transfer/{id}/post|void. */
class StockTransferController extends Controller
{
    public function __construct(private StockTransferService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'in:draft,pending_approval,posted,void'], 'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100']]);
        $limit = (int) $request->input('limit', 50);
        $q = StockTransfer::query()->withCount('lines')->orderByDesc('id');
        if ($request->filled('status')) {
            $q->where('status', $request->input('status'));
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

    private function present(StockTransfer $d, bool $lines): array
    {
        $o = [
            'id' => (int) $d->id, 'public_id' => $d->public_id, 'nomor' => $d->nomor, 'tanggal' => $d->tanggal->toDateString(), 'status' => $d->status,
            'gudang_asal_id' => (int) $d->gudang_asal_id, 'gudang_tujuan_id' => (int) $d->gudang_tujuan_id, 'memo' => $d->memo, 'version' => (int) $d->version,
            'diposting_pada' => $d->diposting_pada?->toIso8601String(), 'void_pada' => $d->void_pada?->toIso8601String(), 'alasan_void' => $d->alasan_void,
        ];

        return $lines
            ? $o + ['lines' => $d->lines->map(fn ($l) => ['line_no' => (int) $l->line_no, 'item_id' => (int) $l->item_id, 'deskripsi' => $l->deskripsi, 'qty' => (string) $l->qty, 'harga_satuan' => (string) $l->harga_satuan, 'nilai' => (string) $l->nilai])->values()]
            : $o + ['jumlah_baris' => (int) ($d->lines_count ?? 0)];
    }
}
