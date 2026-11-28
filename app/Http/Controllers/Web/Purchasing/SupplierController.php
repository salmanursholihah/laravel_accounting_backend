<?php

namespace App\Http\Controllers\Web\Purchasing;

use App\Exceptions\PurchasingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Purchasing\SupplierRequest;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Purchasing\Suppliers\SupplierService;
use App\Support\Web\LookupOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pemasok (UC-38), halaman Web. Memakai SupplierService yang sama dengan API. */
class SupplierController extends Controller
{
    public function index(Request $request, SupplierService $svc, PermissionChecker $checker): View
    {
        $user = $request->user();
        $aktif = $request->filled('aktif') ? $request->boolean('aktif') : null;
        $page = $svc->list($request->string('q')->toString() ?: null, $aktif, 25, $request->integer('after_id') ?: null);

        return view('pages.purchasing.suppliers.index', [
            'suppliers' => $page['data'],
            'next' => $page['next_after_id'],
            'filters' => ['q' => $request->input('q'), 'aktif' => $request->input('aktif')],
            'can' => [
                'create' => $checker->can($user, 'pemasok', 'create'),
                'update' => $checker->can($user, 'pemasok', 'update'),
            ],
        ]);
    }

    public function create(LookupOptions $lookup): View
    {
        return view('pages.purchasing.suppliers.create', ['row' => ['is_aktif' => true]] + $this->options($lookup));
    }

    public function store(SupplierRequest $request, SupplierService $svc): RedirectResponse
    {
        try {
            $svc->create($request->safe()->except('is_aktif'), $request->user());
        } catch (PurchasingException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.purchasing.suppliers.index')->with('success', 'Pemasok disimpan.');
    }

    public function edit(int $id, SupplierService $svc, LookupOptions $lookup): View
    {
        try {
            $row = $svc->find($id);
        } catch (PurchasingException) {
            abort(404);
        }

        return view('pages.purchasing.suppliers.edit', ['row' => $row] + $this->options($lookup));
    }

    public function update(SupplierRequest $request, int $id, SupplierService $svc): RedirectResponse
    {
        try {
            $svc->update($id, $request->validated(), $request->user());
        } catch (PurchasingException $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.purchasing.suppliers.index')->with('success', 'Pemasok diperbarui.');
    }

    private function options(LookupOptions $lookup): array
    {
        return ['categories' => $lookup->supplierCategories(), 'terms' => $lookup->paymentTerms()];
    }
}
