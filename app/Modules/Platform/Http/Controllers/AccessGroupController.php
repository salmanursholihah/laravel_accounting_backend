<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Access\AccessGroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccessGroupController extends Controller
{
    private const GRANT_RULES = [
        'grants.*.fitur' => ['required', 'string', 'max:80'],
        'grants.*.aksi' => ['required', 'string', 'max:30'],
        'grants.*.hanya_miliknya' => ['sometimes', 'boolean'],
        'grants.*.nilai_batas' => ['sometimes', 'nullable', 'numeric', 'min:0'],
    ];

    public function index(AccessGroupService $s): JsonResponse
    {
        return response()->json(['data' => $s->list()]);
    }

    public function show(int $id, AccessGroupService $s): JsonResponse
    {
        return response()->json(['data' => $s->detail($s->find($id))]);
    }

    public function store(Request $request, AccessGroupService $s): JsonResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:80'],
            'copy_from' => ['required_without:grants', 'nullable', 'integer'],
            'grants' => ['required_without:copy_from', 'array'],
        ] + self::GRANT_RULES);

        return response()->json(['data' => $s->present($s->create($data, $request->user()))], 201);
    }

    public function update(int $id, Request $request, AccessGroupService $s): JsonResponse
    {
        $data = $request->validate([
            'nama' => ['sometimes', 'string', 'max:80'],
            'grants' => ['sometimes', 'array'],
        ] + self::GRANT_RULES);

        return response()->json(['data' => $s->present($s->update($s->find($id), $data, $request->user()))]);
    }

    public function destroy(int $id, AccessGroupService $s): JsonResponse
    {
        $s->delete($s->find($id));

        return response()->json(['message' => 'Role dihapus.']);
    }
}
