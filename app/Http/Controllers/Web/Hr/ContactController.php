<?php

namespace App\Http\Controllers\Web\Hr;

use App\Exceptions\HrException;
use App\Http\Requests\Web\Hr\ContactRequest;
use App\Services\Hr\Contacts\ContactService;
use App\Services\Platform\Access\PermissionChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Kontak (UC-10), halaman Web. Memakai ContactService yang sama dengan API. Kontak tidak dihapus, hanya dinonaktifkan; penanda peran read-only. */
class ContactController extends HrWebController
{
    public function index(Request $request, ContactService $svc, PermissionChecker $checker): View
    {
        $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:50'], 'peran' => ['sometimes', 'nullable', 'in:pelanggan,pemasok,karyawan'], 'aktif' => ['sometimes', 'nullable', 'boolean'], 'after_id' => ['sometimes', 'nullable', 'integer', 'min:1']]);
        $page = $svc->list(array_filter([
            'q' => $request->input('q'), 'peran' => $request->input('peran'), 'aktif' => $request->input('aktif'), 'after_id' => $request->input('after_id'), 'limit' => 25,
        ], fn ($v) => $v !== null && $v !== ''));
        $user = $request->user();

        return view('pages.hr.contacts.index', [
            'rows' => $page['data'],
            'next' => $page['next_after_id'],
            'filters' => ['q' => $request->input('q'), 'peran' => $request->input('peran'), 'aktif' => $request->input('aktif')],
            'can' => ['create' => $checker->can($user, 'kontak', 'create'), 'update' => $checker->can($user, 'kontak', 'update')],
        ]);
    }

    public function create(): View
    {
        return view('pages.hr.contacts.form', ['row' => ['is_aktif' => true], 'isEdit' => false]);
    }

    public function store(ContactRequest $request, ContactService $svc): RedirectResponse
    {
        try {
            $svc->create($request->safe()->except('is_aktif'), $request->user());
        } catch (HrException $e) {
            return $this->fail($e);
        }

        return redirect()->route('web.hr.contacts.index')->with('success', 'Kontak disimpan.');
    }

    public function edit(int $id, ContactService $svc): View
    {
        try {
            $row = $svc->find($id);
        } catch (HrException $e) {
            $this->notFound($e);
        }

        return view('pages.hr.contacts.form', ['row' => $row, 'id' => $id, 'isEdit' => true]);
    }

    public function update(ContactRequest $request, int $id, ContactService $svc): RedirectResponse
    {
        try {
            $svc->update($id, $request->validated(), $request->user());
        } catch (HrException $e) {
            return $this->fail($e);
        }

        return redirect()->route('web.hr.contacts.index')->with('success', 'Kontak diperbarui.');
    }
}
