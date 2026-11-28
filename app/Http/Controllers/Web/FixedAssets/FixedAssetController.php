<?php

namespace App\Http\Controllers\Web\FixedAssets;

use App\Exceptions\FixedAssetException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\FixedAssets\FixedAssetRequest;
use App\Models\AssetCategory;
use App\Models\FixedAsset;
use App\Services\FixedAssets\Assets\FixedAssetService;
use App\Support\Web\ResolvesAbilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Aset Tetap (master), halaman Web. Penguncian field keuangan setelah ada jadwal penyusutan, penolakan ubah pada aset dilepas,
 * dan awal penyusutan ada di FixedAssetService (sama dengan API). Perubahan/disposisi/pindah aset bukan bagian halaman ini.
 */
class FixedAssetController extends Controller
{
    use ResolvesAbilities;

    private const FITUR = 'aset_tetap';

    public function index(Request $request, FixedAssetService $svc): View
    {
        $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:50'],
            'status' => ['sometimes', 'nullable', 'in:aktif,dilepas'],
            'category_id' => ['sometimes', 'nullable', 'integer'],
            'before_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
        $r = $svc->list(array_filter($request->only(['q', 'status', 'category_id', 'before_id']) + ['limit' => 25], fn ($v) => $v !== null && $v !== ''));

        return view('pages.fixed-assets.assets.index', [
            'rows' => $r['data'],
            'next' => $r['next_before_id'],
            'kategori' => $this->categoryLabels(false),
            'filters' => $request->only(['q', 'status', 'category_id']),
            'can' => $this->abilities($request, self::FITUR),
        ]);
    }

    public function create(): View
    {
        return view('pages.fixed-assets.assets.form', [
            'row' => ['tanggal_perolehan' => now()->toDateString(), 'nilai_residu' => 0], 'isEdit' => false, 'locked' => false, 'disposed' => false, 'schedule' => [],
            'kategoriOptions' => $this->categoryLabels(true),
        ]);
    }

    public function store(FixedAssetRequest $request, FixedAssetService $svc): RedirectResponse
    {
        try {
            $svc->create($request->validated(), $request->user());
        } catch (FixedAssetException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.fixed-assets.assets.index')->with('success', 'Aset tetap disimpan.');
    }

    public function edit(int $id, FixedAssetService $svc): View
    {
        $a = $svc->find($id);

        return view('pages.fixed-assets.assets.form', [
            'row' => $a->attributesToArray(), 'id' => $id, 'isEdit' => true,
            'locked' => $this->hasSchedule($a), 'disposed' => $a->status === 'dilepas',
            'schedule' => $svc->schedule($id),
            'kategoriOptions' => $this->categoryLabels(true, (int) $a->category_id),
        ]);
    }

    public function update(FixedAssetRequest $request, int $id, FixedAssetService $svc): RedirectResponse
    {
        $a = $svc->find($id);
        $data = $request->validated();
        if ($this->hasSchedule($a)) {
            // Field keuangan terkunci setelah ada jadwal; hanya nama dan keterangan yang dikirim ke service.
            $data = array_intersect_key($data, array_flip(['nama', 'keterangan']));
        }

        try {
            $svc->update($id, $data, $request->user());
        } catch (FixedAssetException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.fixed-assets.assets.index')->with('success', 'Aset tetap diperbarui.');
    }

    public function destroy(Request $request, int $id, FixedAssetService $svc): RedirectResponse
    {
        $svc->find($id);

        try {
            $svc->delete($id, $request->user());
        } catch (FixedAssetException $e) {
            return redirect()->route('web.fixed-assets.assets.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.fixed-assets.assets.index')->with('success', 'Aset tetap dihapus.');
    }

    private function hasSchedule(FixedAsset $a): bool
    {
        return DB::table('depreciation_schedules')->where('company_id', $a->company_id)->where('asset_id', $a->getKey())->exists();
    }

    /** @return array<int,string> Kategori untuk filter (semua) atau formulir (aktif saja, ditambah kategori aset ini bila nonaktif). */
    private function categoryLabels(bool $onlyActive, ?int $keep = null): array
    {
        return AssetCategory::query()
            ->when($onlyActive, fn ($q) => $q->where(fn ($w) => $w->where('is_aktif', true)->when($keep, fn ($x) => $x->orWhere('id', $keep))))
            ->orderBy('kode')->get()->mapWithKeys(fn ($c) => [$c->id => "{$c->kode} - {$c->nama}"])->all();
    }
}
