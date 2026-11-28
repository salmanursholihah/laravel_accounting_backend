<?php

namespace App\Http\Controllers\Web\FixedAssets;

use App\Exceptions\FixedAssetException;
use App\Http\Controllers\Controller;
use App\Services\FixedAssets\Locations\AssetLocationService;
use App\Support\Web\ResolvesAbilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Lokasi Aset (pohon), halaman Web. Hak mengikuti API: fitur pindah_aset (lihat/tambah/ubah/hapus).
 * Aturan (kode unik, induk aktif tanpa siklus, kedalaman maksimum, lokasi berisi aset tidak bisa dinonaktifkan/dihapus) ada di AssetLocationService.
 */
class AssetLocationController extends Controller
{
    use ResolvesAbilities;

    private const FITUR = 'pindah_aset';
    private const ATTR = ['kode' => 'kode', 'nama' => 'nama', 'parent_id' => 'lokasi induk'];

    public function index(Request $request, AssetLocationService $svc): View
    {
        return view('pages.fixed-assets.locations.index', ['rows' => $svc->list(), 'can' => $this->abilities($request, self::FITUR)]);
    }

    public function create(AssetLocationService $svc): View
    {
        return view('pages.fixed-assets.locations.form', ['row' => ['is_aktif' => true], 'isEdit' => false, 'parents' => $this->parents($svc, null)]);
    }

    public function store(Request $request, AssetLocationService $svc): RedirectResponse
    {
        $d = $request->validate([
            'kode' => ['required', 'string', 'max:30'], 'nama' => ['required', 'string', 'max:150'], 'parent_id' => ['sometimes', 'nullable', 'integer'],
        ], [], self::ATTR);

        try {
            $svc->create($d, $request->user());
        } catch (FixedAssetException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.fixed-assets.locations.index')->with('success', 'Lokasi aset disimpan.');
    }

    public function edit(int $id, AssetLocationService $svc): View
    {
        $l = $svc->find($id);

        return view('pages.fixed-assets.locations.form', [
            'row' => $l->only(['kode', 'nama', 'parent_id', 'is_aktif']), 'id' => $id, 'isEdit' => true, 'parents' => $this->parents($svc, $id),
        ]);
    }

    public function update(Request $request, int $id, AssetLocationService $svc): RedirectResponse
    {
        $d = $request->validate([
            'kode' => ['required', 'string', 'max:30'], 'nama' => ['required', 'string', 'max:150'],
            'parent_id' => ['sometimes', 'nullable', 'integer'], 'is_aktif' => ['sometimes', 'boolean'],
        ], [], self::ATTR);
        $d['is_aktif'] = $request->boolean('is_aktif');
        $d['parent_id'] = $d['parent_id'] ?? null;

        try {
            $svc->update($id, $d, $request->user());
        } catch (FixedAssetException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.fixed-assets.locations.index')->with('success', 'Lokasi aset diperbarui.');
    }

    public function destroy(Request $request, int $id, AssetLocationService $svc): RedirectResponse
    {
        try {
            $svc->delete($id, $request->user());
        } catch (FixedAssetException $e) {
            return redirect()->route('web.fixed-assets.locations.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.fixed-assets.locations.index')->with('success', 'Lokasi aset dihapus.');
    }

    /** Pilihan induk: lokasi aktif selain dirinya sendiri (siklus dicegah service). */
    private function parents(AssetLocationService $svc, ?int $selfId): array
    {
        return collect($svc->list())->filter(fn (array $l) => $l['is_aktif'] && $l['id'] !== $selfId)
            ->mapWithKeys(fn (array $l) => [$l['id'] => "{$l['kode']} - {$l['path']}"])->all();
    }
}
