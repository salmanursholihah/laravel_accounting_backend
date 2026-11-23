<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Orders\AbstractSalesOrderService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CRUD + open/cancel/close untuk Penawaran dan Pesanan Penjualan. */
abstract class AbstractSalesOrderController extends Controller
{
    abstract protected function service(): AbstractSalesOrderService;

    /** @return class-string<Model> */
    abstract protected function model(): string;

    /** Kolom header tambahan yang ditampilkan. */
    abstract protected function extraColumns(): array;

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'string', 'max:20'], 'contact_id' => ['sometimes', 'integer'], 'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100']]);
        $limit = (int) $request->input('limit', 50);
        $q = $this->model()::query()->orderByDesc('id');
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
        return response()->json(['data' => $this->present($this->service()->find($id), true)]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($this->service()->create($request->validate($this->service()->rules()), $request->user()), true)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->service()->update($id, $request->validate($this->service()->rules()), $request->user()), true)]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->service()->delete($id, $request->user());

        return response()->json(null, 204);
    }

    public function open(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->service()->open($id, $request->user()), true)]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:500']]);

        return response()->json(['data' => $this->present($this->service()->cancel($id, $d['alasan'], $request->user()), true)]);
    }

    public function close(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->service()->close($id, $request->user()), true)]);
    }

    protected function present(Model $d, bool $full): array
    {
        $o = $d->only(array_merge(['id', 'public_id', 'nomor', 'status', 'contact_id', 'kode_mata_uang', 'subtotal', 'diskon', 'dpp', 'total_pajak', 'total', 'memo', 'alasan_batal', 'source_type', 'source_id', 'version'], $this->extraColumns()));
        $o['tanggal'] = $d->tanggal->toDateString();
        foreach (['berlaku_sampai', 'tanggal_kirim_diminta'] as $c) {
            if (in_array($c, $this->extraColumns(), true)) {
                $o[$c] = $d->{$c}?->toDateString();
            }
        }
        if ($full) {
            $o['lines'] = $d->lines->map(fn ($l) => $l->only(['line_no', 'item_id', 'account_id', 'deskripsi', 'qty', 'unit_id', 'harga', 'diskon_persen', 'tax_code_id', 'jumlah', 'warehouse_id', 'qty_dikirim', 'qty_ditagih', 'qty_sisa']))->values();
        }

        return $o;
    }
}
