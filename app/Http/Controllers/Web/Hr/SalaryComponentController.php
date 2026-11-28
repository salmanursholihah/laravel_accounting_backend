<?php

namespace App\Http\Controllers\Web\Hr;

use App\Exceptions\HrException;
use App\Http\Requests\Web\Hr\SalaryComponentRequest;
use App\Models\Account;
use App\Services\Hr\Payroll\SalaryComponentService;
use App\Services\Platform\Access\PermissionChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Gaji/Tunjangan, halaman Web. Aturan akun per tipe dan penguncian komponen terpakai ada di SalaryComponentService (sama dengan API). */
class SalaryComponentController extends HrWebController
{
    public const TIPE = ['tunjangan' => 'Tunjangan', 'pph21' => 'PPh 21', 'bpjs' => 'BPJS', 'potongan_lain' => 'Potongan lain'];

    public function index(Request $request, SalaryComponentService $svc, PermissionChecker $checker): View
    {
        $request->validate(['aktif' => ['sometimes', 'nullable', 'boolean']]);
        $rows = $svc->list(['aktif' => $request->input('aktif')])['data'];
        $accounts = Account::query()->whereIn('id', $rows->pluck('akun_id')->filter()->all())->get()->keyBy('id');
        $user = $request->user();

        return view('pages.hr.salary-components.index', [
            'rows' => $rows,
            'accounts' => $accounts,
            'tipeLabels' => self::TIPE,
            'filters' => ['aktif' => $request->input('aktif')],
            'can' => [
                'create' => $checker->can($user, 'gaji_tunjangan', 'create'),
                'update' => $checker->can($user, 'gaji_tunjangan', 'update'),
                'delete' => $checker->can($user, 'gaji_tunjangan', 'delete'),
            ],
        ]);
    }

    public function create(): View
    {
        return view('pages.hr.salary-components.form', ['row' => ['tipe' => 'tunjangan', 'kena_pajak' => false, 'is_aktif' => true], 'isEdit' => false] + $this->options());
    }

    public function store(SalaryComponentRequest $request, SalaryComponentService $svc): RedirectResponse
    {
        try {
            $svc->create($request->safe()->except('is_aktif'), $request->user());
        } catch (HrException $e) {
            return $this->fail($e);
        }

        return redirect()->route('web.hr.salary-components.index')->with('success', 'Komponen disimpan.');
    }

    public function edit(int $id, SalaryComponentService $svc): View
    {
        try {
            $row = $svc->find($id);
        } catch (HrException $e) {
            $this->notFound($e);
        }

        return view('pages.hr.salary-components.form', ['row' => $row, 'id' => $id, 'isEdit' => true] + $this->options());
    }

    public function update(SalaryComponentRequest $request, int $id, SalaryComponentService $svc): RedirectResponse
    {
        try {
            $svc->update($id, $request->validated(), $request->user());
        } catch (HrException $e) {
            return $this->fail($e);
        }

        return redirect()->route('web.hr.salary-components.index')->with('success', 'Komponen diperbarui.');
    }

    public function destroy(Request $request, int $id, SalaryComponentService $svc): RedirectResponse
    {
        try {
            $svc->delete($id, $request->user());
        } catch (HrException $e) {
            return $this->failToList($e, 'web.hr.salary-components.index');
        }

        return redirect()->route('web.hr.salary-components.index')->with('success', 'Komponen dihapus.');
    }

    /** @return array{tipeOptions:array, accountOptions:array<int,string>} Akun yang bisa dipakai transaksi (aktif, bukan induk). */
    private function options(): array
    {
        $tipe = ['asset' => 'Aset', 'liability' => 'Kewajiban', 'expense' => 'Beban', 'cogs' => 'HPP'];

        return [
            'tipeOptions' => self::TIPE,
            'accountOptions' => Account::query()->where('is_header', false)->where('is_aktif', true)->orderBy('kode')->get()
                ->mapWithKeys(fn (Account $a) => [$a->id => "{$a->kode} - {$a->nama} (" . ($tipe[$a->tipe] ?? $a->tipe) . ')'])->all(),
        ];
    }
}
