<?php

namespace App\Http\Controllers\Web\Stock;

use App\Exceptions\StockException;
use App\Http\Controllers\Controller;
use App\Services\Stock\Reports\OrderFulfillmentService;
use App\Services\Stock\Reservations\StockReservationService;
use App\Support\Web\LookupOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pemenuhan Pesanan: sisa pesanan dibandingkan stok gudang, dengan tombol Tahan/Lepas stok per baris pesanan. */
class OrderFulfillmentController extends Controller
{
    public function index(Request $request, OrderFulfillmentService $svc, LookupOptions $lookup): View
    {
        $f = $request->validate([
            'warehouse_id' => ['sometimes', 'nullable', 'integer'],
            'q' => ['sometimes', 'nullable', 'string', 'max:50'],
            'hanya_kurang' => ['sometimes', 'boolean'],
        ]);
        $onlyShort = $request->boolean('hanya_kurang');

        return view('pages.stock.order-fulfillment.index', [
            'f' => $f, 'onlyShort' => $onlyShort, 'warehouses' => $lookup->warehouses(false),
            'rows' => $svc->list($f + ['hanya_kurang' => $onlyShort]),
        ]);
    }

    public function reserve(Request $request, int $line, StockReservationService $svc): RedirectResponse
    {
        $d = $request->validate(['qty' => ['required', 'regex:/^\d+(\.\d{1,4})?$/']]);
        try {
            $svc->reserve($line, $d['qty']);
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Stok ditahan untuk pesanan.');
    }

    public function release(int $line, StockReservationService $svc): RedirectResponse
    {
        $svc->release($line);

        return back()->with('success', 'Tahanan stok dilepas.');
    }
}
