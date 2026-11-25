<?php

namespace App\Http\Controllers\Api\Accounting;

use App\Services\Accounting\Support\DraftService;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CRUD Draft generik (B8). Posting/Void dokumen akuntansi lewat /documents/{type}/{id}/post|void. */
abstract class DraftDocController extends Controller
{
    abstract protected function service(): DraftService;

    abstract protected function model(): string;

    abstract protected function present(Model $d, bool $detail): array;

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'string', 'max:20'], 'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100']]);
        $limit = (int) $request->input('limit', 50);
        $q = ($this->model())::query()->orderByDesc('id');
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
}
