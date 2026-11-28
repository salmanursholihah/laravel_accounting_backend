<?php

namespace App\Http\Controllers\Web\FixedAssets;

use App\Exceptions\FixedAssetException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\FixedAssets\AssetCategoryRequest;
use App\Models\Account;
use App\Services\FixedAssets\Categories\AssetCategoryService;
use App\Support\Web\ResolvesAbilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Kategori Aset, halaman Web. Pemetaan tiga akun dan penguncian akun bila sudah dipakai aset ada di AssetCategoryService (sama dengan API). */
class AssetCategoryController extends Controller
{
    use ResolvesAbilities;

    private const FITUR = 'kategori_aset';

    public function index(Request $request, AssetCategoryService $svc): View
    {
        $request->validate(['aktif' => ['sometimes', 'nullable', 'boolean']]);
        $rows = $svc->list($request->filled('aktif') ? $request->boolean('aktif') : null);
        $akun = Account::query()->whereIn('id', $rows->flatMap(fn ($c) => [$c->akun_aset_id, $c->akun_akumulasi_id, $c->akun_beban_id])->unique()->all())->get()->keyBy('id');
        $dipakai = DB::table('fixed_assets')->whereIn('category_id', $rows->pluck('id')->all())->distinct()->pluck('category_id')->flip();

        return view('pages.fixed-assets.categories.index', [
            'rows' => $rows,
            'akun' => $akun,
            'dipakai' => $dipakai,
            'filters' => ['aktif' => $request->input('aktif')],
            'can' => $this->abilities($request, self::FITUR),
        ]);
    }

    public function create(): View
    {
        return view('pages.fixed-assets.categories.form', ['row' => ['is_aktif' => true], 'isEdit' => false, 'locked' => false] + $this->options());
    }

    public function store(AssetCategoryRequest $request, AssetCategoryService $svc): RedirectResponse
    {
        try {
            $svc->create($request->safe()->except('is_aktif'), $request->user());
        } catch (FixedAssetException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.fixed-assets.categories.index')->with('success', 'Kategori aset disimpan.');
    }

    public function edit(int $id, AssetCategoryService $svc): View
    {
        $cat = $svc->find($id);

        return view('pages.fixed-assets.categories.form', [
            'row' => $cat->attributesToArray(), 'id' => $id, 'isEdit' => true,
            'locked' => DB::table('fixed_assets')->where('company_id', $cat->company_id)->where('category_id', $id)->exists(),
        ] + $this->options());
    }

    public function update(AssetCategoryRequest $request, int $id, AssetCategoryService $svc): RedirectResponse
    {
        $svc->find($id); // 404 bila bukan milik perusahaan aktif

        try {
            $svc->update($id, $request->validated(), $request->user());
        } catch (FixedAssetException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.fixed-assets.categories.index')->with('success', 'Kategori aset diperbarui.');
    }

    public function destroy(Request $request, int $id, AssetCategoryService $svc): RedirectResponse
    {
        $svc->find($id);

        try {
            $svc->delete($id, $request->user());
        } catch (FixedAssetException $e) {
            return redirect()->route('web.fixed-assets.categories.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.fixed-assets.categories.index')->with('success', 'Kategori aset dihapus.');
    }

    /** @return array{asetOptions:array<int,string>, bebanOptions:array<int,string>} Akun aktif non-induk menurut tipe yang diwajibkan service. */
    private function options(): array
    {
        $by = fn (string $tipe) => Account::query()->where('is_header', false)->where('is_aktif', true)->where('tipe', $tipe)->orderBy('kode')->get()
            ->mapWithKeys(fn (Account $a) => [$a->id => "{$a->kode} - {$a->nama}"])->all();

        return ['asetOptions' => $by('asset'), 'bebanOptions' => $by('expense')];
    }
}
