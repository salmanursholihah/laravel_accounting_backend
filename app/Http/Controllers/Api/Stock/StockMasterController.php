<?php

namespace App\Http\Controllers\Api\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Stock\IndexStockMasterRequest;
use App\Services\Stock\Masters\StockMasterService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CRUD master stok. Jenis master datang dari default route ('res'); hak dicek middleware feature: per route. */
class StockMasterController extends Controller
{
    public function __construct(private StockMasterService $service)
    {
    }

    public function index(IndexStockMasterRequest $request, string $res): JsonResponse
    {
        $f = $request->validated();
        $r = $this->service->list($res, $f);

        return response()->json(['data' => $r['rows']->map(fn (Model $m) => $this->present($res, $m))->values(), 'next_after_id' => $r['next_after_id']]);
    }

    public function show(int $id, string $res): JsonResponse
    {
        return response()->json(['data' => $this->present($res, $this->service->find($res, $id))]);
    }

    public function store(Request $request, string $res): JsonResponse
    {
        $data = $request->validate($this->service->rules($res));

        return response()->json(['data' => $this->present($res, $this->service->create($res, $data, $request->user()))], 201);
    }

    public function update(Request $request, int $id, string $res): JsonResponse
    {
        $data = $request->validate($this->service->rules($res));

        return response()->json(['data' => $this->present($res, $this->service->update($res, $id, $data, $request->user()))]);
    }

    public function destroy(Request $request, int $id, string $res): JsonResponse
    {
        $this->service->delete($res, $id, $request->user());

        return response()->json(null, 204);
    }

    private function present(string $res, Model $m): array
    {
        $a = $m->attributesToArray();
        unset($a['company_id'], $a['created_by'], $a['updated_by']);
        if ($res === 'items') {
            $a['conversions'] = $m->relationLoaded('conversions') ? $m->conversions->map(fn ($c) => ['unit_id' => (int) $c->unit_id, 'rasio_ke_dasar' => (string) $c->rasio_ke_dasar])->values() : [];
        }

        return $a;
    }
}
