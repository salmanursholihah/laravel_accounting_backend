<?php

namespace App\Http\Controllers\Web\Sales;

use App\Http\Controllers\Controller;
use App\Services\Sales\Prices\PriceAdjustmentService;
use App\Support\Web\LookupOptions;
use App\Support\Web\ResolvesAbilities;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** CRUD Web Penyesuaian Harga/Diskon (header + baris). Aturan di PriceAdjustmentService. */
class PriceAdjustmentController extends Controller
{
    use ResolvesAbilities;

    private const FITUR = 'penyesuaian_harga_diskon';
    private const ATTR = [
        'nama' => 'nama', 'tanggal_mulai' => 'tanggal mulai', 'tanggal_selesai' => 'tanggal selesai', 'berlaku_untuk' => 'berlaku untuk',
        'lines' => 'baris', 'lines.*.item_id' => 'barang baris', 'lines.*.harga' => 'harga baris', 'lines.*.diskon_persen' => 'diskon baris', 'lines.*.qty_minimum' => 'qty minimum baris',
    ];

    public function __construct(private PriceAdjustmentService $service)
    {
    }

    public function index(Request $request): View
    {
        $f = $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:50'], 'is_aktif' => ['sometimes', 'nullable', 'boolean']]);
        $rows = $this->service->list(array_filter([
            'q' => $f['q'] ?? null, 'is_aktif' => $request->filled('is_aktif') ? $request->boolean('is_aktif') : null,
        ], fn ($v) => $v !== null && $v !== ''));

        return view('pages.sales.price-adjustments.index', ['rows' => $rows, 'filter' => $f, 'can' => $this->abilities($request, self::FITUR), 'scopes' => PriceAdjustmentService::SCOPES]);
    }

    public function create(LookupOptions $lookup): View
    {
        return $this->form(null, $lookup);
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            $this->service->create($this->input($request), $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.sales.price-adjustments.index')->with('success', 'Penyesuaian harga/diskon disimpan.');
    }

    public function edit(int $id, LookupOptions $lookup): View
    {
        return $this->form($this->service->find($id), $lookup);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        try {
            $this->service->update($id, $this->input($request), $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.sales.price-adjustments.index')->with('success', 'Penyesuaian harga/diskon diperbarui.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->service->delete($id, $request->user());

        return redirect()->route('web.sales.price-adjustments.index')->with('success', 'Penyesuaian harga/diskon dihapus.');
    }

    /** Baris yang seluruhnya kosong dibuang; checkbox aktif dibaca sebagai boolean. */
    private function input(Request $request): array
    {
        $lines = collect($request->input('lines', []))
            ->filter(fn ($l) => is_array($l) && (filled($l['item_id'] ?? null) || filled($l['harga'] ?? null) || filled($l['diskon_persen'] ?? null)))
            ->values()->all();
        $request->merge(['lines' => $lines, 'is_aktif' => $request->boolean('is_aktif')]);

        return $request->validate($this->service->rules(), [], self::ATTR);
    }

    private function form($row, LookupOptions $lookup): View
    {
        $rows = $row ? $row->lines->map(fn ($l) => [
            'item_id' => $l->item_id, 'customer_category_id' => $l->customer_category_id,
            'harga' => $l->harga !== null ? rtrim(rtrim((string) $l->harga, '0'), '.') : null,
            'diskon_persen' => rtrim(rtrim((string) $l->diskon_persen, '0'), '.'), 'qty_minimum' => rtrim(rtrim((string) $l->qty_minimum, '0'), '.'),
        ])->all() : [];

        return view('pages.sales.price-adjustments.form', [
            'row' => $row, 'rows' => $rows, 'items' => $lookup->items(), 'categories' => $lookup->customerCategories(), 'scopes' => PriceAdjustmentService::SCOPES,
        ]);
    }
}
