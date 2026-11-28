<?php

namespace App\Http\Controllers\Web\Stock;

use App\Exceptions\StockException;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\ItemCategory;
use App\Models\Unit;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Stock\Masters\StockMasterService;
use App\Support\Web\StockMasterScreens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * CRUD master stok di panel Web. Satu controller untuk lima master. Jenis master ('res') dan {id} dibaca langsung dari route,
 * tidak dari urutan argumen method. Validasi dan aturan bisnis = StockMasterService (sama dengan API). Isian yang tidak ada di formulir
 * (akun override, kode pajak, penanggung jawab, konversi satuan) dipertahankan saat Ubah.
 */
class StockMasterController extends Controller
{
    public function __construct(private StockMasterService $service) {}

    public function index(Request $request, PermissionChecker $checker): View
    {
        $res = $this->res($request);
        $screen = $this->screen($res);
        $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:50'], 'is_aktif' => ['sometimes', 'nullable', 'boolean'], 'after_id' => ['sometimes', 'nullable', 'integer', 'min:1']]);
        $r = $this->service->list($res, array_filter([
            'q' => $request->input('q'),
            'is_aktif' => $request->filled('is_aktif') ? $request->boolean('is_aktif') : null,
            'after_id' => $request->input('after_id'),
            'limit' => 25,
        ], fn($v) => $v !== null && $v !== ''));
        $user = $request->user();

        return view('pages.stock.masters.index', [
            'res' => $res,
            'screen' => $screen,
            'rows' => $r['rows'],
            'next' => $r['next_after_id'],
            'filters' => ['q' => $request->input('q'), 'is_aktif' => $request->input('is_aktif')],
            'can' => [
                'create' => $checker->can($user, $screen['fitur'], 'create'),
                'update' => $checker->can($user, $screen['fitur'], 'update'),
                'delete' => $checker->can($user, $screen['fitur'], 'delete'),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $res = $this->res($request);

        return view('pages.stock.masters.form', ['res' => $res, 'screen' => $this->screen($res), 'row' => ['is_aktif' => true, 'tipe' => 'barang'], 'isEdit' => false] + $this->options($res, null));
    }

    public function store(Request $request): RedirectResponse
    {
        $res = $this->res($request);
        $screen = $this->screen($res);
        $data = $request->validate($this->service->rules($res));

        try {
            $this->service->create($res, $this->only($res, $data), $request->user());
        } catch (StockException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.stock.{$res}.index")->with('success', $screen['title'] . ' disimpan.');
    }

    public function edit(Request $request): View
    {
        $res = $this->res($request);
        $id = $this->id($request);
        $screen = $this->screen($res);

        return view('pages.stock.masters.form', [
            'res' => $res,
            'screen' => $screen,
            'row' => $this->service->find($res, $id)->attributesToArray(),
            'id' => $id,
            'isEdit' => true,
        ] + $this->options($res, $id));
    }

    public function update(Request $request): RedirectResponse
    {
        $res = $this->res($request);
        $id = $this->id($request);
        $screen = $this->screen($res);
        $data = $request->validate($this->service->rules($res));

        try {
            $current = $this->service->find($res, $id)->attributesToArray();
            // Isian di luar formulir ikut nilai tersimpan supaya tidak terhapus diam-diam.
            $keep = array_diff(array_keys($this->service->rules($res)), array_merge(StockMasterScreens::fieldNames($res), ['is_aktif', 'conversions']));
            $keep = array_filter($keep, fn($k) => ! str_contains($k, '.'));
            $merged = $this->only($res, $data) + array_intersect_key($current, array_flip($keep));
            $this->service->update($res, $id, $merged, $request->user());
        } catch (StockException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.stock.{$res}.index")->with('success', $screen['title'] . ' diperbarui.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $res = $this->res($request);
        $id = $this->id($request);
        $this->screen($res);

        try {
            $this->service->delete($res, $id, $request->user());
        } catch (StockException $e) {
            return redirect()->route("web.stock.{$res}.index")->with('error', $e->getMessage());
        }

        return redirect()->route("web.stock.{$res}.index")->with('success', 'Data dihapus.');
    }

    /** Jenis master dibaca langsung dari route (default 'res'), tidak bergantung urutan argumen method. */
    private function res(Request $request): string
    {
        return (string) $request->route('res');
    }

    private function id(Request $request): int
    {
        return (int) $request->route('id');
    }

    private function screen(string $res): array
    {
        return StockMasterScreens::get($res) ?? abort(404);
    }

    /** Hanya kunci formulir + is_aktif; sisanya diabaikan walau dikirim. */
    private function only(string $res, array $data): array
    {
        return array_intersect_key($data, array_flip(array_merge(StockMasterScreens::fieldNames($res), ['is_aktif'])));
    }

    private function options(string $res, ?int $selfId): array
    {
        $label = fn($rows) => $rows->mapWithKeys(fn($m) => [$m->id => "{$m->kode} - {$m->nama}"])->all();
        $out = [];
        if ($res === 'items') {
            $out['opts'] = [
                'tipe' => ['barang' => 'Barang', 'jasa' => 'Jasa'],
                'units' => $label(Unit::query()->where('is_aktif', true)->orderBy('kode')->get()),
                'categories' => $label(ItemCategory::query()->where('is_aktif', true)->orderBy('kode')->get()),
                'brands' => $label(Brand::query()->where('is_aktif', true)->orderBy('kode')->get()),
            ];
        } elseif ($res === 'item-categories') {
            $out['opts'] = ['parents' => $label(ItemCategory::query()->when($selfId, fn($q) => $q->where('id', '!=', $selfId))->orderBy('kode')->get())];
        } else {
            $out['opts'] = [];
        }

        return $out;
    }
}
