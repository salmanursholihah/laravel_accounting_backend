<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\SuperAdmin\CommsAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Menu 11: pengumuman dan pemberitahuan pemeliharaan terjadwal (banner di panel semua tenant). */
class AnnouncementController extends SaController
{
    public function index(): View
    {
        return view('superadmin.comms.announcements', ['rows' => DB::table('platform_announcements')->orderByDesc('id')->paginate(20)]);
    }

    public function store(Request $r, CommsAdminService $s): RedirectResponse
    {
        $d = $this->data($r);

        return $this->act(fn () => $s->saveAnnouncement($r->user(), null, $d, $this->reason($r)), 'Pengumuman dibuat.');
    }

    public function update(Request $r, int $id, CommsAdminService $s): RedirectResponse
    {
        $d = $this->data($r);

        return $this->act(fn () => $s->saveAnnouncement($r->user(), $id, $d, $this->reason($r)), 'Pengumuman diperbarui.');
    }

    public function toggle(Request $r, int $id, CommsAdminService $s): RedirectResponse
    {
        $aktif = $r->boolean('aktif');

        return $this->act(fn () => $s->setAnnouncementActive($r->user(), $id, $aktif, $this->reason($r)), $aktif ? 'Pengumuman diaktifkan.' : 'Pengumuman dinonaktifkan.');
    }

    private function data(Request $r): array
    {
        return $r->validate([
            'jenis' => ['required', 'in:pengumuman,pemeliharaan'], 'judul' => ['required', 'string', 'max:150'], 'isi' => ['required', 'string', 'max:2000'],
            'tingkat' => ['required', 'in:info,peringatan,penting'], 'tampil_mulai' => ['required', 'date'], 'tampil_sampai' => ['nullable', 'date'],
            'jadwal_mulai' => ['nullable', 'date'], 'jadwal_selesai' => ['nullable', 'date'],
        ]);
    }
}
