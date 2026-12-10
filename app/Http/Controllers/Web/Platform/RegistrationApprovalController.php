<?php

namespace App\Http\Controllers\Web\Platform;

use App\Exceptions\AccessException;
use App\Http\Controllers\Controller;
use App\Services\Platform\Access\AccessGroupService;
use App\Services\Registrasi\RegistrasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Persetujuan pengguna + pengaturan kode perusahaan (/panel/pengaturan/pengguna/persetujuan).
 * Route dilindungi feature.web:khusus,kelola_pengguna (Owner & Admin). Aturan tambahan di RegistrasiService:
 * semua query dibatasi company aktif (cegah IDOR), Owner tidak bisa diberikan, Admin hanya oleh Owner,
 * pengaturan kode & daftar mandiri hanya Owner.
 */
class RegistrationApprovalController extends Controller
{
    private const INDEX = 'web.settings.users.approvals.index';

    public function index(RegistrasiService $svc, AccessGroupService $groups): View
    {
        $isOwner = $svc->aktorOwner();
        $khusus = (array) config('registrasi.role_khusus_owner', ['Admin']);
        $roleOptions = collect($groups->list())
            ->reject(fn (array $r) => $r['nama'] === 'Owner' && $r['is_sistem'])
            ->reject(fn (array $r) => ! $isOwner && $r['is_sistem'] && in_array($r['nama'], $khusus, true))
            ->mapWithKeys(fn (array $r) => [$r['id'] => $r['nama']])->all();

        return view('pages.platform.users.approvals', [
            'pending' => $svc->daftarMenunggu(),
            'roleOptions' => $roleOptions,
            'divisiOptions' => $svc->divisiOptions(),
            'isOwner' => $isOwner,
            'setelan' => $svc->pengaturan(),
            'fiturAktif' => (bool) config('registrasi.mandiri_aktif'),
        ]);
    }

    public function approve(Request $request, int $id, RegistrasiService $svc): RedirectResponse
    {
        $d = $request->validate(['role_id' => ['nullable', 'integer'], 'division_id' => ['nullable', 'integer']]);

        try {
            $svc->setujui($id, isset($d['role_id']) ? (int) $d['role_id'] : null, isset($d['division_id']) ? (int) $d['division_id'] : null, $request->user());
        } catch (AccessException $e) { // termasuk QuotaException
            return redirect()->route(self::INDEX)->with('error', $e->getMessage());
        }

        return redirect()->route(self::INDEX)->with('success', 'Pendaftar disetujui dan sudah bisa masuk.');
    }

    public function reject(Request $request, int $id, RegistrasiService $svc): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['nullable', 'string', 'max:255']]);

        try {
            $svc->tolak($id, $d['alasan'] ?? null, $request->user());
        } catch (AccessException $e) {
            return redirect()->route(self::INDEX)->with('error', $e->getMessage());
        }

        return redirect()->route(self::INDEX)->with('success', 'Pendaftaran ditolak.');
    }

    public function regenerate(Request $request, RegistrasiService $svc): RedirectResponse
    {
        try {
            $svc->regenerateKode($request->user());
        } catch (AccessException $e) {
            return redirect()->route(self::INDEX)->with('error', $e->getMessage());
        }

        return redirect()->route(self::INDEX)->with('success', 'Kode perusahaan baru dibuat. Kode lama tidak berlaku lagi.');
    }

    public function toggle(Request $request, RegistrasiService $svc): RedirectResponse
    {
        $d = $request->validate(['aktif' => ['required', 'boolean']]);

        try {
            $svc->setDaftarMandiri((bool) $d['aktif'], $request->user());
        } catch (AccessException $e) {
            return redirect()->route(self::INDEX)->with('error', $e->getMessage());
        }

        return redirect()->route(self::INDEX)->with('success', $d['aktif'] ? 'Daftar mandiri diaktifkan.' : 'Daftar mandiri dimatikan.');
    }
}
