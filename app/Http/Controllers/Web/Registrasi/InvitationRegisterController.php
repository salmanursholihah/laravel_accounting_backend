<?php

namespace App\Http\Controllers\Web\Registrasi;

use App\Exceptions\AccessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Registrasi\InvitationRegisterRequest;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Registrasi\RegistrasiService;
use App\Support\Web\ActiveMemberships;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Jalur C: buat akun lewat tautan undangan (/panel/undangan/{token}/daftar). Nonaktif (404) bila registrasi.undangan_aktif = false. */
class InvitationRegisterController extends Controller
{
    public function create(string $token, RegistrasiService $svc): View|RedirectResponse
    {
        abort_unless(config('registrasi.undangan_aktif'), 404);
        if (Auth::guard('web')->check()) {
            return redirect()->route('web.invitation.show', ['token' => $token]);
        }
        [$inv, $masalah] = $svc->cekUndangan($token);

        return view('pages.auth.register-invitation', ['inv' => $inv, 'masalah' => $masalah, 'token' => $token]);
    }

    public function store(InvitationRegisterRequest $request, string $token, RegistrasiService $svc, AuditLogger $audit): RedirectResponse
    {
        abort_unless(config('registrasi.undangan_aktif'), 404);
        if (Auth::guard('web')->check()) {
            return redirect()->route('web.invitation.show', ['token' => $token]);
        }

        try {
            $hasil = $svc->daftarLewatUndangan($token, $request->validated());
        } catch (AccessException $e) { // termasuk RegistrasiException & QuotaException
            return back()->withErrors(['form' => $e->getMessage()])->withInput($request->except('password', 'password_confirmation'));
        }

        $user = $hasil['user'];
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put(ActiveMemberships::SESSION_KEY, $hasil['company']['public_id']);
        $user->forceFill(['last_login' => now()])->save();
        $audit->log('user', $user->getKey(), 'login', userId: $user->getKey());

        return redirect()->route('web.dashboard')->with('success', 'Selamat datang di ' . $hasil['company']['nama'] . '.');
    }
}
