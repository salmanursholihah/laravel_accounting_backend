<?php

namespace App\Http\Controllers\Web\Tax;

use App\Http\Controllers\Controller;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Tax\CtasInvoiceService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** e-Faktur Coretax: pemeriksaan kelengkapan faktur penjualan ber-PPN, pengaturan NITKU, dan ekspor XML untuk diunggah ke Coretax. */
class CtasController extends Controller
{
    public function __construct(private CtasInvoiceService $service)
    {
    }

    public function index(Request $request, PermissionChecker $checker): View
    {
        $f = $request->validate([
            'dari' => ['sometimes', 'nullable', 'date'],
            'sampai' => ['sometimes', 'nullable', 'date', 'after_or_equal:dari'],
        ]);
        $user = $request->user();

        return view('pages.tax.ctas.index', [
            'rows' => $this->service->invoices($f['dari'] ?? null, $f['sampai'] ?? null),
            'seller' => $this->service->seller(),
            'settings' => $this->service->settings(),
            'filters' => $f,
            'canExport' => $checker->can($user, 'e_faktur_ctas', 'export'),
            'canConfig' => $checker->can($user, 'e_faktur_ctas', 'update'),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $d = $request->validate(['nitku' => ['nullable', 'string', 'max:40']]);
        try {
            $this->service->saveSettings($d['nitku'] ?? null);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['nitku' => $e->getMessage()]);
        }

        return redirect()->route('web.tax.ctas.index')->with('success', 'Pengaturan e-Faktur Coretax disimpan.');
    }

    public function export(Request $request): Response|RedirectResponse
    {
        $d = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);
        try {
            $xml = $this->service->xml($d['ids'], $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.tax.ctas.index')->with('error', $e->getMessage());
        }

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="efaktur-coretax-' . now()->format('Ymd-His') . '.xml"',
        ]);
    }
}
