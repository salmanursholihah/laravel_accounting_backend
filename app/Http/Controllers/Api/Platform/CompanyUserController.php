<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Platform\AcceptCompanyUserRequest;
use App\Http\Requests\Api\Platform\ChangeRoleCompanyUserRequest;
use App\Http\Requests\Api\Platform\InviteCompanyUserRequest;
use App\Http\Requests\Api\Platform\SetStatusCompanyUserRequest;
use App\Services\Platform\Access\CompanyUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyUserController extends Controller
{
    public function index(Request $request, CompanyUserService $s): JsonResponse
    {
        return response()->json(['data' => $s->list($request->user())]);
    }

    public function invite(InviteCompanyUserRequest $request, CompanyUserService $s): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $s->invite($d['email'], (int) $d['role_id'], $request->user())], 201);
    }

    public function revokeInvitation(int $id, CompanyUserService $s): JsonResponse
    {
        $s->revokeInvitation($id);

        return response()->json(['message' => 'Undangan dibatalkan.']);
    }

    public function changeRole(int $id, ChangeRoleCompanyUserRequest $request, CompanyUserService $s): JsonResponse
    {
        $d = $request->validated();
        $s->changeRole($id, (int) $d['role_id'], $request->user());

        return response()->json(['message' => 'Role pengguna diubah.']);
    }

    public function setStatus(int $id, SetStatusCompanyUserRequest $request, CompanyUserService $s): JsonResponse
    {
        $d = $request->validated();
        $s->setStatus($id, $d['status'], $request->user());

        return response()->json(['message' => 'Status pengguna diperbarui.']);
    }

    /** Tanpa konteks perusahaan: user login yang menerima undangan. */
    public function accept(AcceptCompanyUserRequest $request, CompanyUserService $s): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $s->accept($d['token'], $request->user())]);
    }
}
