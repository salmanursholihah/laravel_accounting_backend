<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Auth\SelectCompanyRequest;
use App\Support\Web\ActiveMemberships;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pilih perusahaan aktif (UC-03) untuk sesi Web. Kunci sesi sama dengan SPA ('active_company'). */
class CompanyChooserController extends Controller
{
    public function index(Request $request, ActiveMemberships $memberships): View|RedirectResponse
    {
        $rows = $memberships->forUser($request->user());

        // Satu perusahaan saja: langsung dipakai.
        if ($rows->count() === 1) {
            $request->session()->put(ActiveMemberships::SESSION_KEY, $rows->first()->company->public_id);

            return redirect()->route('web.dashboard');
        }

        return view('pages.auth.choose-company', [
            'companies' => $rows->map(fn ($m) => [
                'public_id' => $m->company->public_id,
                'nama' => $m->company->nama,
                'role' => $m->role?->nama,
            ])->values(),
        ]);
    }

    public function select(SelectCompanyRequest $request, ActiveMemberships $memberships): RedirectResponse
    {
        $membership = $memberships->find($request->user(), $request->validated()['company_id']);

        if (! $membership) {
            return back()->withErrors(['company_id' => 'Anda bukan anggota perusahaan ini.']);
        }

        $request->session()->put(ActiveMemberships::SESSION_KEY, $membership->company->public_id);

        return redirect()->route('web.dashboard');
    }
}
