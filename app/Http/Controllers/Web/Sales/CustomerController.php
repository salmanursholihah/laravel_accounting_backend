<?php

namespace App\Http\Controllers\Web\Sales;

use App\Exceptions\SalesException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Sales\CustomerRequest;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Sales\Customers\CustomerService;
use App\Support\Web\LookupOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pelanggan (UC-28), halaman Web. Memakai CustomerService yang sama dengan API; tidak ada logika bisnis di sini. */
class CustomerController extends Controller
{
    public function index(Request $request, CustomerService $svc, PermissionChecker $checker): View
    {
        $user = $request->user();
        $aktif = $request->filled('aktif') ? $request->boolean('aktif') : null;
        $page = $svc->list($request->string('q')->toString() ?: null, $aktif, 25, $request->integer('after_id') ?: null);

        return view('pages.sales.customers.index', [
            'customers' => $page['data'],
            'next' => $page['next_after_id'],
            'filters' => ['q' => $request->input('q'), 'aktif' => $request->input('aktif')],
            'can' => [
                'create' => $checker->can($user, 'pelanggan', 'create'),
                'update' => $checker->can($user, 'pelanggan', 'update'),
            ],
        ]);
    }

    public function create(LookupOptions $lookup): View
    {
        return view('pages.sales.customers.create', ['row' => ['limit_kredit' => '0', 'level_harga' => 1, 'is_aktif' => true]] + $this->options($lookup));
    }

    public function store(CustomerRequest $request, CustomerService $svc): RedirectResponse
    {
        try {
            $svc->create($request->safe()->except('is_aktif'), $request->user());
        } catch (SalesException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.sales.customers.index')->with('success', 'Pelanggan disimpan.');
    }

    public function edit(int $id, CustomerService $svc, LookupOptions $lookup): View
    {
        try {
            $row = $svc->find($id);
        } catch (SalesException) {
            abort(404);
        }

        return view('pages.sales.customers.edit', ['row' => $row] + $this->options($lookup));
    }

    public function update(CustomerRequest $request, int $id, CustomerService $svc): RedirectResponse
    {
        try {
            $svc->update($id, $request->validated(), $request->user());
        } catch (SalesException $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.sales.customers.index')->with('success', 'Pelanggan diperbarui.');
    }

    private function options(LookupOptions $lookup): array
    {
        return ['categories' => $lookup->customerCategories(), 'terms' => $lookup->paymentTerms()];
    }
}
