<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Models\CompanyUser;
use App\Models\LoginHistory;
use App\Models\User;
use App\Services\SuperAdmin\UserAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends SaController
{
    public function index(Request $request): View
    {
        $q = User::query()->where('is_admin_platform', false)->orderByDesc('id');
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"));
        }
        if (in_array($st = $request->query('status'), ['active', 'suspended'], true)) {
            $q->where('status', $st);
        }

        return view('superadmin.users.index', ['rows' => $q->paginate(25)->withQueryString()]);
    }

    public function show(string $publicId): View
    {
        $u = User::query()->where('public_id', $publicId)->firstOrFail();

        return view('superadmin.users.show', [
            'u' => $u,
            'memberships' => CompanyUser::query()->where('user_id', $u->getKey())->with(['company:id,public_id,nama,status', 'role:id,nama'])->get(),
            'logins' => LoginHistory::query()->where('user_id', $u->getKey())->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function suspend(Request $r, string $id, UserAdminService $s): RedirectResponse
    {
        return $this->act(fn () => $s->suspend($r->user(), $this->find($id), $this->reason($r)), 'Akun ditangguhkan dan sesinya dicabut.');
    }

    public function activate(Request $r, string $id, UserAdminService $s): RedirectResponse
    {
        return $this->act(fn () => $s->activate($r->user(), $this->find($id), $this->reason($r)), 'Akun diaktifkan.');
    }

    public function forceReset(Request $r, string $id, UserAdminService $s): RedirectResponse
    {
        return $this->act(fn () => $s->forcePasswordReset($r->user(), $this->find($id), $this->reason($r)), 'Sandi lama dibatalkan, sesi dicabut, tautan atur ulang dikirim.');
    }

    public function revokeSessions(Request $r, string $id, UserAdminService $s): RedirectResponse
    {
        return $this->act(fn () => $s->revokeSessions($r->user(), $this->find($id), $this->reason($r)), 'Sesi dan token dicabut.');
    }

    public function resetTwoFactor(Request $r, string $id, UserAdminService $s): RedirectResponse
    {
        return $this->act(fn () => $s->resetTwoFactor($r->user(), $this->find($id), $this->reason($r)), '2FA direset.');
    }

    private function find(string $publicId): User
    {
        return User::query()->where('public_id', $publicId)->firstOrFail();
    }
}
