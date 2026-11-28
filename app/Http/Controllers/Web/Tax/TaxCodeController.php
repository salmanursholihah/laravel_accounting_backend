<?php

namespace App\Http\Controllers\Web\Tax;

use App\Exceptions\TaxException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Tax\TaxCodeRequest;
use App\Models\Account;
use App\Models\TaxCode;
use App\Services\Accounting\Tax\TaxCodeService;
use App\Services\Platform\Access\PermissionChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kode Pajak (UC-10), halaman Web. Logika versi tarif, kunci versi terpakai, dan non-PKP ada di TaxCodeService (sama dengan API).
 * Tarif diisi dalam persen di formulir; kode dan jenis tidak bisa diubah setelah dibuat.
 */
class TaxCodeController extends Controller
{
    public function index(Request $request, PermissionChecker $checker, TaxCodeService $taxes): View
    {
        $user = $request->user();
        $rows = TaxCode::query()->orderBy('kode')->orderBy('berlaku_dari')->get();

        return view('pages.tax.codes.index', [
            'rows' => $rows,
            'used' => $rows->mapWithKeys(fn (TaxCode $t) => [$t->id => $taxes->isUsed($t)])->all(),
            'can' => [
                'create' => $checker->can($user, 'pajak', 'create'),
                'update' => $checker->can($user, 'pajak', 'update'),
                'delete' => $checker->can($user, 'pajak', 'delete'),
            ],
        ]);
    }

    public function create(): View
    {
        return view('pages.tax.codes.form', [
            'tax' => new TaxCode(['jenis' => 'ppn', 'tarif' => '0.11', 'dpp_pembilang' => 1, 'dpp_penyebut' => 1, 'is_aktif' => true, 'berlaku_dari' => now()]),
            'isEdit' => false, 'accounts' => $this->accounts(),
        ]);
    }

    public function store(TaxCodeRequest $request, TaxCodeService $taxes): RedirectResponse
    {
        try {
            $taxes->create($request->safe()->except(['tarif_persen', 'is_aktif']) + ['is_aktif' => true], $request->user());
        } catch (TaxException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.tax.codes.index')->with('success', 'Kode pajak disimpan.');
    }

    public function edit(int $id): View
    {
        return view('pages.tax.codes.form', ['tax' => TaxCode::query()->findOrFail($id), 'isEdit' => true, 'accounts' => $this->accounts()]);
    }

    public function update(TaxCodeRequest $request, int $id, TaxCodeService $taxes): RedirectResponse
    {
        $tax = TaxCode::query()->findOrFail($id);

        try {
            $taxes->update($tax, $request->safe()->except(['tarif_persen']), $request->user());
        } catch (TaxException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.tax.codes.index')->with('success', 'Kode pajak diperbarui.');
    }

    public function destroy(int $id, TaxCodeService $taxes): RedirectResponse
    {
        $tax = TaxCode::query()->findOrFail($id);

        try {
            $taxes->delete($tax);
        } catch (TaxException $e) {
            return redirect()->route('web.tax.codes.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.tax.codes.index')->with('success', 'Kode pajak dihapus.');
    }

    /** Akun yang boleh dipilih untuk pajak: aktif dan bukan induk. @return array<int,string> */
    private function accounts(): array
    {
        return Account::query()->where('is_aktif', true)->where('is_header', false)->orderBy('kode')->get()
            ->mapWithKeys(fn (Account $a) => [$a->id => "{$a->kode} - {$a->nama}"])->all();
    }
}
