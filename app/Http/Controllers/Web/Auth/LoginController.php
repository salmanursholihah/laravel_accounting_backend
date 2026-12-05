<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Auth\LoginRequest;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\SuperAdmin\LoginGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Login/logout Web berbasis sesi. Aturan dan efek samping sama dengan Api\Platform\AuthController (UC-01).
 * Batch 5b: bila 2FA aktif, kata sandi yang benar BELUM membuat sesi login; pengguna dialihkan ke tantangan kode
 * (TwoFactorChallengeController) dan baru masuk setelah kode TOTP atau kode pemulihan benar.
 */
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
        $guard = Auth::guard('web');
        $provider = $guard->getProvider();

        // Pesan sama untuk email salah, sandi salah, dan akun ditangguhkan (tidak membocorkan keberadaan akun)
        $user = $provider->retrieveByCredentials($cred);
        if (! $user || ! $provider->validateCredentials($user, $cred)) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }

        /** @var User $user */
        // SA-1: akun Super Admin hanya untuk /platform (pesan sama agar tidak membocorkan jenis akun)
        if ($user->is_admin_platform) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }
        // SA-1: semua perusahaan pengguna ditangguhkan/ditutup -> tolak dengan pesan jelas
        if ($blocked = LoginGate::companyBlockMessage($user)) {
            throw ValidationException::withMessages(['email' => $blocked]);
        }

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->regenerate();
            $request->session()->put(TwoFactorChallengeController::SESSION_KEY, [
                'user_id' => (int) $user->getKey(),
                'at' => now()->timestamp,
            ]);

            return redirect()->route('web.two-factor.challenge');
        }

        $guard->login($user);
        $request->session()->regenerate();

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
