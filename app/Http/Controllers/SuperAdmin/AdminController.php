<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Models\User;
use App\Services\SuperAdmin\AdminAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Kelola akun Super Admin (menu 3, bagian akhir). */
class AdminController extends SaController
{
    public function index(AdminAccountService $svc): View
    {
        return view('superadmin.admins.index', [
            'admins' => User::query()->where('is_admin_platform', true)->orderBy('id')->get(),
            'aktif' => $svc->activeCount(), 'minimum' => AdminAccountService::MINIMUM,
        ]);
    }

    public function store(Request $r, AdminAccountService $svc): RedirectResponse
    {
        $d = $r->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:190'], 'password' => ['required', 'string', 'min:12', 'max:200']]);
        $reason = $this->reason($r);

        return $this->act(fn () => $svc->create($r->user(), $d['name'], $d['email'], $d['password'], $reason), 'Super Admin dibuat. Ia wajib mengaktifkan 2FA saat masuk pertama.');
    }

    public function grant(Request $r, AdminAccountService $svc): RedirectResponse
    {
        $d = $r->validate(['email' => ['required', 'email']]);
        $reason = $this->reason($r);

        return $this->act(function () use ($r, $svc, $d, $reason) {
            $t = User::query()->where('email', $d['email'])->first() ?? throw new \DomainException('Pengguna tidak ditemukan.');
            $svc->grant($r->user(), $t, $reason);
        }, 'Hak Super Admin diberikan.');
    }

    public function revoke(Request $r, string $id, AdminAccountService $svc): RedirectResponse
    {
        $reason = $this->reason($r);

        return $this->act(fn () => $svc->revoke($r->user(), User::query()->where('public_id', $id)->firstOrFail(), $reason), 'Hak Super Admin dicabut.');
    }
}
