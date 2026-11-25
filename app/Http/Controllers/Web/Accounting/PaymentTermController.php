<?php

namespace App\Http\Controllers\Web\Accounting;

use App\Exceptions\PaymentTermException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Accounting\StorePaymentTermRequest;
use App\Http\Requests\Web\Accounting\UpdatePaymentTermRequest;
use App\Models\PaymentTerm;
use App\Services\Accounting\PaymentTerms\PaymentTermService;
use App\Services\Platform\Access\PermissionChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * POLA fitur master Web (UC-10 Syarat Pembayaran). Controller tipis: validasi di FormRequest,
 * logika dan audit di PaymentTermService (sama dengan controller API), tampilan di
 * resources/views/pages/accounting/payment-terms/. Isolasi perusahaan lewat BelongsToCompany (CompanyScope).
 */
class PaymentTermController extends Controller
{
    public function index(Request $request, PermissionChecker $checker): View
    {
        $user = $request->user();

        return view('pages.accounting.payment-terms.index', [
            'terms' => PaymentTerm::query()->orderBy('jumlah_hari')->orderBy('nama')->get(),
            'can' => [
                'create' => $checker->can($user, 'syarat_pembayaran', 'create'),
                'update' => $checker->can($user, 'syarat_pembayaran', 'update'),
                'delete' => $checker->can($user, 'syarat_pembayaran', 'delete'),
            ],
        ]);
    }

    public function create(): View
    {
        return view('pages.accounting.payment-terms.create', [
            'term' => new PaymentTerm(['jumlah_hari' => 30, 'diskon_persen' => '0', 'diskon_hari' => 0, 'is_aktif' => true]),
        ]);
    }

    public function store(StorePaymentTermRequest $request, PaymentTermService $terms): RedirectResponse
    {
        try {
            $terms->create($request->validated(), $request->user());
        } catch (PaymentTermException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.accounting.payment-terms.index')->with('success', 'Syarat pembayaran disimpan.');
    }

    public function edit(int $id): View
    {
        return view('pages.accounting.payment-terms.edit', [
            'term' => PaymentTerm::query()->findOrFail($id),
        ]);
    }

    public function update(UpdatePaymentTermRequest $request, int $id, PaymentTermService $terms): RedirectResponse
    {
        $term = PaymentTerm::query()->findOrFail($id);

        try {
            $terms->update($term, $request->validated(), $request->user());
        } catch (PaymentTermException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.accounting.payment-terms.index')->with('success', 'Syarat pembayaran diperbarui.');
    }

    public function destroy(int $id, PaymentTermService $terms): RedirectResponse
    {
        $term = PaymentTerm::query()->findOrFail($id);

        try {
            $terms->delete($term);
        } catch (PaymentTermException $e) {
            return redirect()->route('web.accounting.payment-terms.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.accounting.payment-terms.index')->with('success', 'Syarat pembayaran dihapus.');
    }
}
