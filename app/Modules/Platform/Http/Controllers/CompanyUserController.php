<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Access\CompanyUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyUserController extends Controller
{
    public function index(Request $request, CompanyUserService $s): JsonResponse
    {
        return response()->json(['data' => $s->list($request->user())]);
    }

    public function invite(Request $request, CompanyUserService $s): JsonResponse
    {
        $d = $request->validate(['email' => ['required', 'email', 'max:190'], 'role_id' => ['required', 'integer']]);

        return response()->json(['data' => $s->invite($d['email'], (int) $d['role_id'], $request->user())], 201);
    }

    public function revokeInvitation(int $id, CompanyUserService $s): JsonResponse
    {
        $s->revokeInvitation($id);

        return response()->json(['message' => 'Undangan dibatalkan.']);
    }

    public function changeRole(int $id, Request $request, CompanyUserService $s): JsonResponse
    {
        $d = $request->validate(['role_id' => ['required', 'integer']]);
        $s->changeRole($id, (int) $d['role_id'], $request->user());

        return response()->json(['message' => 'Role pengguna diubah.']);
    }

    public function setStatus(int $id, Request $request, CompanyUserService $s): JsonResponse
    {
        $d = $request->validate(['status' => ['required', 'in:active,inactive']]);
        $s->setStatus($id, $d['status'], $request->user());

        return response()->json(['message' => 'Status pengguna diperbarui.']);
    }

    /** Tanpa konteks perusahaan: user login yang menerima undangan. */
    public function accept(Request $request, CompanyUserService $s): JsonResponse
    {
        $d = $request->validate(['token' => ['required', 'string', 'max:100']]);

        return response()->json(['data' => $s->accept($d['token'], $request->user())]);
    }
}
