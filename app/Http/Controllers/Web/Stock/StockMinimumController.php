<?php

namespace App\Http\Controllers\Web\Stock;

use App\Http\Controllers\Controller;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Stock\Masters\StockMinimumService;
use App\Support\Web\LookupOptions;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Barang Stok Minimum: daftar barang bersaldo di bawah minimum + pengaturan minimum per barang per gudang. */
class StockMinimumController extends Controller
{
    private const FITUR = 'barang_stok_minimum';

    public function __construct(private StockMinimumService $service)
    {
    }

    public function index(Request $request, LookupOptions $lookup, PermissionChecker $checker): View
    {
        $below = $request->boolean('di_bawah');

        return view('pages.stock.min-stock.index', [
            'rows' => $this->service->list($below), 'below' => $below,
            'items' => $lookup->items(), 'warehouses' => $lookup->warehouses(),
            'canUpdate' => $checker->can($request->user(), self::FITUR, 'update'),
        ]);
    }

    public function set(Request $request): RedirectResponse
    {
        $d = $request->validate($this->service->rules(), [], ['item_id' => 'barang', 'warehouse_id' => 'gudang', 'stok_minimum' => 'stok minimum']);
        try {
            $this->service->set((int) $d['item_id'], (int) $d['warehouse_id'], $d['stok_minimum'], $request->user()?->getKey());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.stock.min-stock.index')->with('success', 'Stok minimum disimpan.');
    }
}
