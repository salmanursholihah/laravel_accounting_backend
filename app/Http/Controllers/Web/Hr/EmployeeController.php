<?php

namespace App\Http\Controllers\Web\Hr;

use App\Exceptions\HrException;
use App\Http\Requests\Web\Hr\EmployeeRequest;
use App\Models\SalaryComponent;
use App\Services\Hr\Employees\EmployeeService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Karyawan (UC-11), halaman Web. Karyawan = ekstensi 1:1 dari Kontak. Komponen gaji tetap diisi sebagai satu kolom nominal
 * per komponen aktif (kosong = tidak dipakai). Aturan ada di EmployeeService (sama dengan API).
 */
class EmployeeController extends HrWebController
{
    public function index(Request $request, EmployeeService $svc, PermissionChecker $checker): View
    {
        $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:50'], 'status' => ['sometimes', 'nullable', 'in:aktif,nonaktif'], 'after_id' => ['sometimes', 'nullable', 'integer', 'min:1']]);
        $page = $svc->list(array_filter([
            'q' => $request->input('q'), 'status' => $request->input('status'), 'after_id' => $request->input('after_id'), 'limit' => 25,
        ], fn ($v) => $v !== null && $v !== ''));
        $user = $request->user();

        return view('pages.hr.employees.index', [
            'rows' => $page['data'],
            'next' => $page['next_after_id'],
            'filters' => ['q' => $request->input('q'), 'status' => $request->input('status')],
            'can' => [
                'create' => $checker->can($user, 'karyawan', 'create'),
                'update' => $checker->can($user, 'karyawan', 'update'),
                'delete' => $checker->can($user, 'karyawan', 'delete'),
            ],
        ]);
    }

    public function create(CurrentCompany $current): View
    {
        return view('pages.hr.employees.form', [
            'row' => ['status' => 'aktif', 'gaji_pokok' => '0', 'components' => []],
            'isEdit' => false,
            'contactOptions' => $this->freeContacts($current),
        ] + $this->components([]));
    }

    public function store(EmployeeRequest $request, EmployeeService $svc): RedirectResponse
    {
        try {
            $svc->create($request->validated(), $request->user());
        } catch (HrException $e) {
            return $this->fail($e);
        }

        return redirect()->route('web.hr.employees.index')->with('success', 'Karyawan disimpan.');
    }

    public function edit(int $id, EmployeeService $svc): View
    {
        try {
            $row = $svc->find($id);
        } catch (HrException $e) {
            $this->notFound($e);
        }

        return view('pages.hr.employees.form', ['row' => $row, 'id' => $id, 'isEdit' => true] + $this->components($row['components']));
    }

    public function update(EmployeeRequest $request, int $id, EmployeeService $svc): RedirectResponse
    {
        try {
            $svc->update($id, $request->validated(), $request->user());
        } catch (HrException $e) {
            return $this->fail($e);
        }

        return redirect()->route('web.hr.employees.index')->with('success', 'Karyawan diperbarui.');
    }

    public function destroy(Request $request, int $id, EmployeeService $svc): RedirectResponse
    {
        try {
            $svc->delete($id, $request->user());
        } catch (HrException $e) {
            return $this->failToList($e, 'web.hr.employees.index');
        }

        return redirect()->route('web.hr.employees.index')->with('success', 'Karyawan dihapus.');
    }

    /**
     * Komponen aktif untuk kolom nominal, ditambah komponen nonaktif yang masih menempel di karyawan (ditandai, karena
     * EmployeeService hanya menerima komponen aktif: menyimpan akan melepasnya).
     *
     * @param  list<array{component_id:int, nominal:string}>  $assigned
     * @return array{comps:\Illuminate\Support\Collection, assigned:array<int,string>}
     */
    private function components(array $assigned): array
    {
        $map = collect($assigned)->mapWithKeys(fn ($c) => [(int) $c['component_id'] => (string) $c['nominal']])->all();
        $comps = SalaryComponent::query()->where(fn ($q) => $q->where('is_aktif', true)->orWhereIn('id', array_keys($map)))->orderBy('kode')->get();

        return ['comps' => $comps, 'assigned' => $map];
    }

    /** Kontak aktif yang belum menjadi karyawan, untuk dipromosikan. @return array<int,string> */
    private function freeContacts(CurrentCompany $current): array
    {
        return DB::table('contacts')->where('company_id', $current->id())->where('is_aktif', true)->where('is_karyawan', false)
            ->orderBy('nama')->limit(300)->get(['id', 'kode', 'nama'])->mapWithKeys(fn ($c) => [$c->id => "{$c->kode} - {$c->nama}"])->all();
    }
}
