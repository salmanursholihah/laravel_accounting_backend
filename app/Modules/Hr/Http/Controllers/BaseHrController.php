<?php

namespace App\Modules\Hr\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CRUD generik; service wajib punya rules(), list(array), find(int), create(array, User), update(int, array, User), delete(int, User). */
abstract class BaseHrController extends Controller
{
    abstract protected function service(): object;

    /** Ubah hasil create/update (Model) menjadi array bila perlu. */
    protected function out(mixed $r): mixed
    {
        return $r;
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->service()->list($request->query()));
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['data' => $this->service()->find($id)]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate($this->service()->rules());

        return response()->json(['data' => $this->out($this->service()->create($d, $request->user()))], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $d = $request->validate($this->service()->rules());

        return response()->json(['data' => $this->out($this->service()->update($id, $d, $request->user()))]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->service()->delete($id, $request->user());

        return response()->json(null, 204);
    }
}
