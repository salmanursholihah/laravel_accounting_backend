<?php

namespace App\Http\Controllers\Web\Platform;

use App\Exceptions\AccessException;
use App\Http\Controllers\Controller;
use App\Services\Platform\Access\AccessGroupService;
use App\Services\Platform\Access\PermissionChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Akses Grup (UC-05), halaman Web. Melihat = fitur 'akses_grup'; tambah, ubah, hapus = hak khusus 'kelola_pengguna' (sama dengan API).
 * Role bawaan hanya bisa dilihat dan disalin. Saat role kustom diubah, penanda "hanya miliknya" dan nilai batas
 * milik hak yang tetap dicentang dipertahankan (form ini hanya mengatur centang hak).
 */
class AccessGroupController extends Controller
{
    public function index(Request $request, AccessGroupService $svc, PermissionChecker $checker): View
    {
        return view('pages.platform.access-groups.index', [
            'roles' => $svc->list(),
            'canManage' => $checker->can($request->user(), 'khusus', 'kelola_pengguna'),
        ]);
    }

    public function create(Request $request, AccessGroupService $svc): View
    {
        $nama = '';
        $granted = [];
        if ($request->filled('salin')) {
            $src = $svc->find((int) $request->input('salin'));
            $nama = $src->nama . ' (salinan)';
            $granted = $this->keys($svc->grantsOf($src));
        }

        return view('pages.platform.access-groups.form', [
            'role' => null, 'nama' => $nama, 'granted' => $granted, 'catalog' => $svc->catalog(),
            'salin' => $request->filled('salin') ? (int) $request->input('salin') : null,
            'readonly' => false, 'action' => route('web.settings.access-groups.store'), 'method' => 'POST',
        ]);
    }

    public function store(Request $request, AccessGroupService $svc): RedirectResponse
    {
        $d = $this->validated($request);

        try {
            // Salinan: hak yang tetap dicentang mempertahankan "hanya miliknya" dan nilai batas role sumber
            // (mis. Kasir: posting hanya dokumen sendiri, batas diskon). Tanpa ini salinan Kasir lebih longgar dari aslinya.
            $existing = $request->filled('salin') ? $svc->grantsOf($svc->find((int) $request->input('salin'))) : [];
            $svc->create(['nama' => $d['nama'], 'grants' => $this->grants($request, $existing)], $request->user());
        } catch (AccessException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.settings.access-groups.index')->with('success', 'Role dibuat.');
    }

    public function edit(int $id, Request $request, AccessGroupService $svc, PermissionChecker $checker): View
    {
        $role = $svc->find($id);
        $canManage = $checker->can($request->user(), 'khusus', 'kelola_pengguna');

        return view('pages.platform.access-groups.form', [
            'role' => $svc->present($role), 'nama' => $role->nama, 'granted' => $this->keys($svc->grantsOf($role)), 'catalog' => $svc->catalog(),
            'salin' => null, 'canManage' => $canManage, 'readonly' => $role->is_sistem || ! $canManage, 'action' => route('web.settings.access-groups.update', $id), 'method' => 'PUT',
        ]);
    }

    public function update(int $id, Request $request, AccessGroupService $svc): RedirectResponse
    {
        $d = $this->validated($request);

        try {
            $role = $svc->find($id);
            $svc->update($role, ['nama' => $d['nama'], 'grants' => $this->grants($request, $svc->grantsOf($role))], $request->user());
        } catch (AccessException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.settings.access-groups.index')->with('success', 'Role diperbarui.');
    }

    public function destroy(int $id, AccessGroupService $svc): RedirectResponse
    {
        try {
            $svc->delete($svc->find($id));
        } catch (AccessException $e) {
            return redirect()->route('web.settings.access-groups.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.settings.access-groups.index')->with('success', 'Role dihapus.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'hak' => ['sometimes', 'array'],
            'hak.*' => ['string', 'max:80'],
            'salin' => ['sometimes', 'nullable', 'integer'],
        ]);
    }

    /** Daftar "fitur:aksi" dari hak yang sudah ada. */
    private function keys(array $grants): array
    {
        return array_map(fn (array $g) => $g['fitur'] . ':' . $g['aksi'], $grants);
    }

    /** Ubah centang form menjadi daftar hak; hak lama yang tetap dicentang mempertahankan hanya_miliknya dan nilai_batas. */
    private function grants(Request $request, array $existing): array
    {
        $old = [];
        foreach ($existing as $g) {
            $old[$g['fitur'] . ':' . $g['aksi']] = $g;
        }

        $out = [];
        foreach ((array) $request->input('hak', []) as $v) {
            if (! is_string($v) || ! str_contains($v, ':')) {
                continue;
            }
            [$fitur, $aksi] = explode(':', $v, 2);
            $out[$fitur . ':' . $aksi] = [
                'fitur' => $fitur, 'aksi' => $aksi,
                'hanya_miliknya' => (bool) ($old[$v]['hanya_miliknya'] ?? false),
                'nilai_batas' => $old[$v]['nilai_batas'] ?? null,
            ];
        }

        return array_values($out);
    }
}
