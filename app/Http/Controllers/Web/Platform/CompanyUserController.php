<?php

namespace App\Http\Controllers\Web\Platform;

use App\Exceptions\AccessException;
use App\Http\Controllers\Controller;
use App\Services\Platform\Access\AccessGroupService;
use App\Services\Platform\Access\CompanyUserService;
use App\Services\Platform\Access\PermissionChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pengguna (UC-04), halaman Web. Melihat daftar = fitur 'pengguna'; undang, ubah role, aktif/nonaktif, dan batalkan undangan
 * = hak khusus 'kelola_pengguna' (sama dengan API). Aturan (tidak bisa mengubah diri sendiri, role Owner hanya oleh Owner) di CompanyUserService.
 * Token undangan hanya tampil sekali setelah undangan dibuat; yang tersimpan di database hanya hash-nya.
 */
class CompanyUserController extends Controller
{
    public function index(Request $request, CompanyUserService $svc, AccessGroupService $groups, PermissionChecker $checker, \App\Services\Registrasi\RegistrasiService $registrasi): View
    {
        $data = $svc->list($request->user());

        return view('pages.platform.users.index', [
            'members' => $data['members'],
            'invitations' => $data['invitations'],
            // Owner tunggal: Owner tidak pernah ditawarkan; role khusus (Admin) hanya ditawarkan ke Owner. Service tetap menegakkan.
            'roleOptions' => collect($groups->list())
                ->reject(fn (array $r) => $r['is_sistem'] && $r['nama'] === 'Owner')
                ->reject(fn (array $r) => $r['is_sistem'] && in_array($r['nama'], (array) config('registrasi.role_khusus_owner', ['Admin']), true) && ! $registrasi->aktorOwner())
                ->mapWithKeys(fn (array $r) => [$r['id'] => $r['nama']])->all(),
            'jumlahMenunggu' => $registrasi->jumlahMenunggu(),
            'canManage' => $checker->can($request->user(), 'khusus', 'kelola_pengguna'),
            'invite' => session('invite'),
        ]);
    }

    public function invite(Request $request, CompanyUserService $svc): RedirectResponse
    {
        $d = $request->validate(['email' => ['required', 'email', 'max:190'], 'role_id' => ['required', 'integer']]);

        try {
            $inv = $svc->invite($d['email'], (int) $d['role_id'], $request->user());
        } catch (AccessException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.settings.users.index')->with('invite', $inv)->with('success', 'Undangan dibuat.');
    }

    public function revokeInvitation(int $id, CompanyUserService $svc): RedirectResponse
    {
        try {
            $svc->revokeInvitation($id);
        } catch (AccessException $e) {
            return redirect()->route('web.settings.users.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.settings.users.index')->with('success', 'Undangan dibatalkan.');
    }

    public function changeRole(Request $request, int $id, CompanyUserService $svc): RedirectResponse
    {
        $d = $request->validate(['role_id' => ['required', 'integer']]);

        try {
            $svc->changeRole($id, (int) $d['role_id'], $request->user());
        } catch (AccessException $e) {
            return redirect()->route('web.settings.users.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.settings.users.index')->with('success', 'Role pengguna diubah.');
    }

    public function setStatus(Request $request, int $id, CompanyUserService $svc): RedirectResponse
    {
        $d = $request->validate(['status' => ['required', 'in:active,inactive']]);

        try {
            $svc->setStatus($id, $d['status'], $request->user());
        } catch (AccessException $e) {
            return redirect()->route('web.settings.users.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.settings.users.index')->with('success', 'Status pengguna diperbarui.');
    }
}
