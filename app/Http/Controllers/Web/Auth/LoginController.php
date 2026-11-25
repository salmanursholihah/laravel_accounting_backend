<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Auth\LoginRequest;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Login/logout Web berbasis sesi. Aturan dan efek samping sama dengan Api\Platform\AuthController (UC-01). */
class LoginController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('web.dashboard');
        }

        return view('pages.auth.login');
    }

    public function store(LoginRequest $request, AuditLogger $audit): RedirectResponse
    {
        $cred = $request->only('email', 'password') + ['status' => 'active'];

        // Pesan sama untuk email salah, sandi salah, dan akun ditangguhkan (tidak membocorkan keberadaan akun)
        if (! Auth::guard('web')->attempt($cred)) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }

        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::guard('web')->user();
        $user->forceFill(['last_login' => now()])->save();
        $audit->log('user', $user->getKey(), 'login', userId: $user->getKey());

        return redirect()->intended(route('web.dashboard'));
    }

    public function destroy(Request $request, AuditLogger $audit): RedirectResponse
    {
        $id = $request->user()?->getKey();
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($id) {
            $audit->log('user', $id, 'logout', userId: $id);
        }

        return redirect()->route('web.login');
    }
}
