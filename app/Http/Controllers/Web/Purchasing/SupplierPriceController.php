<?php

namespace App\Http\Controllers\Web\Purchasing;

use App\Http\Controllers\Controller;
use App\Services\Purchasing\Prices\SupplierPriceService;
use App\Support\Web\LookupOptions;
use App\Support\Web\ResolvesAbilities;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** CRUD Web Harga Pemasok. Aturan di SupplierPriceService. */
class SupplierPriceController extends Controller
{
    use ResolvesAbilities;

    private const FITUR = 'harga_pemasok';
    private const ATTR = ['contact_id' => 'pemasok', 'item_id' => 'barang', 'harga_beli' => 'harga beli', 'berlaku_dari' => 'berlaku dari', 'berlaku_sampai' => 'berlaku sampai'];

    public function __construct(private SupplierPriceService $service)
    {
    }

    public function index(Request $request, LookupOptions $lookup): View
    {
        $f = $request->validate(['contact_id' => ['sometimes', 'nullable', 'integer'], 'item_id' => ['sometimes', 'nullable', 'integer']]);

        return view('pages.purchasing.supplier-prices.index', [
            'rows' => $this->service->list($f), 'filter' => $f,
            'suppliers' => $lookup->suppliers(false), 'items' => $lookup->items(false), 'can' => $this->abilities($request, self::FITUR),
        ]);
    }

    public function create(LookupOptions $lookup): View
    {
        return $this->form(null, $lookup);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->service->rules(true), [], self::ATTR);
        try {
            $this->service->create($data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.purchasing.supplier-prices.index')->with('success', 'Harga pemasok disimpan.');
    }

    public function edit(int $id, LookupOptions $lookup): View
    {
        return $this->form($this->service->find($id), $lookup);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate($this->service->rules(false), [], self::ATTR);
        try {
            $this->service->update($id, $data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.purchasing.supplier-prices.index')->with('success', 'Harga pemasok diperbarui.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->service->delete($id, $request->user());

        return redirect()->route('web.purchasing.supplier-prices.index')->with('success', 'Harga pemasok dihapus.');
    }

    private function form($row, LookupOptions $lookup): View
    {
        return view('pages.purchasing.supplier-prices.form', [
            'row' => $row, 'suppliers' => $lookup->suppliers(), 'items' => $lookup->items(),
            'supplierName' => $row ? ($lookup->suppliers(false)[$row->contact_id] ?? '—') : null,
            'itemName' => $row ? ($lookup->items(false)[$row->item_id] ?? '—') : null,
        ]);
    }
}
