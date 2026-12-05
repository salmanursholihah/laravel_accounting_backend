<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\SuperAdmin\AccessSecurityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** SA-7 Menu "Keamanan akses": daftar IP dan batas waktu sesi. Semua perubahan wajib alasan dan tercatat. */
class SecurityController extends SaController
{
    public function index(Request $r, AccessSecurityService $s): View
    {
        return view('superadmin.security.index', ['aktif' => $s->ipActive(), 'entries' => $s->entries(), 'ipSaya' => (string) $r->ip(), 'sesi' => $s->sessionSettings(), 'bypass' => (bool) config('platform_ops.ip_allowlist_bypass')]);
    }

    public function addIp(Request $r, AccessSecurityService $s): RedirectResponse
    {
        $d = $r->validate(['cidr' => ['required', 'string', 'max:64'], 'label' => ['nullable', 'string', 'max:120']]);
        $reason = $this->reason($r);

        return $this->act(fn () => $s->add($r->user(), $d['cidr'], $d['label'] ?? null, $reason), 'Alamat ditambahkan.');
    }

    public function removeIp(Request $r, int $id, AccessSecurityService $s): RedirectResponse
    {
        $reason = $this->reason($r);

        return $this->act(fn () => $s->remove($r->user(), $id, (string) $r->ip(), $reason), 'Alamat dihapus.');
    }

    public function enableIp(Request $r, AccessSecurityService $s): RedirectResponse
    {
        $reason = $this->reason($r);

        return $this->act(fn () => $s->enable($r->user(), (string) $r->ip(), $reason), 'Daftar IP AKTIF. Hanya alamat di daftar yang bisa membuka /platform.');
    }

    public function disableIp(Request $r, AccessSecurityService $s): RedirectResponse
    {
        $reason = $this->reason($r);

        return $this->act(fn () => $s->disable($r->user(), $reason), 'Daftar IP dinonaktifkan.');
    }

    public function saveSession(Request $r, AccessSecurityService $s): RedirectResponse
    {
        $d = $r->validate(['idle_menit' => ['required', 'integer', 'min:5', 'max:240'], 'maks_jam' => ['required', 'integer', 'min:1', 'max:24']]);
        $reason = $this->reason($r);

        return $this->act(fn () => $s->saveSession($r->user(), (int) $d['idle_menit'], (int) $d['maks_jam'], $reason), 'Batas sesi disimpan. Berlaku pada permintaan berikutnya.');
    }
}
