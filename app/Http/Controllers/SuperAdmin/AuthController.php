<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Platform\Auth\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Login Super Admin (/platform/masuk): kata sandi lalu kode 2FA. Akun tanpa 2FA diarahkan mengaktifkannya sebelum bisa memakai menu apa pun. */
class AuthController extends Controller
{
    public const PENDING = 'sa_pending';

    public function create(): View|RedirectResponse
    {
        $u = Auth::guard('web')->user();

        return $u && $u->is_admin_platform ? redirect()->route('sa.dashboard') : view('superadmin.auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190'], 'password' => ['required', 'string', 'max:200']]);
        $provider = Auth::guard('web')->getProvider();
        $user = $provider->retrieveByCredentials(['email' => $data['email'], 'status' => 'active']);

        if (! $user || ! $user->is_admin_platform || ! $provider->validateCredentials($user, $data)) {
            LoginHistory::record($user?->getKey(), $data['email'], false, 'platform');
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }

        /** @var User $user */
        $request->session()->regenerate();
        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put(self::PENDING, ['user_id' => (int) $user->getKey(), 'at' => now()->timestamp]);

            return redirect()->route('sa.2fa.challenge');
        }

        Auth::guard('web')->login($user);
        $request->session()->put('sa_2fa_ok', false);
        $user->forceFill(['last_login' => now()])->save();
        PlatformAuditLog::record($user, 'admin.login', 'user', (int) $user->getKey(), $user->email, null, ['tanpa_2fa' => true]);

        return redirect()->route('sa.2fa.setup');
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('superadmin.auth.challenge') : redirect()->route('sa.login');
    }

    public function verify(Request $request, TotpService $totp): RedirectResponse
    {
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('sa.login')->withErrors(['email' => 'Sesi verifikasi habis. Masuk lagi.']);
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:64']], ['code.required' => 'Kode wajib diisi.']);

        $key = 'sa2fa:' . $user->getKey();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $request->session()->forget(self::PENDING);

            return redirect()->route('sa.login')->withErrors(['email' => 'Terlalu banyak percobaan kode. Masuk lagi nanti.']);
        }

        $secret = $totp->secretOf($user);
        $last = $user->getAttribute('two_factor_last_step');
        $step = $secret ? $totp->verify($secret, $data['code'], $last === null ? null : (int) $last) : null;
        $recovery = false;
        if ($step === null) {
            $recovery = $totp->consumeRecoveryCode($user, $data['code']);
            if (! $recovery) {
                RateLimiter::hit($key, 60);
                LoginHistory::record($user->getKey(), $user->email, false, 'platform');
                throw ValidationException::withMessages(['code' => 'Kode tidak valid atau sudah dipakai.']);
            }
        } else {
            $user->forceFill(['two_factor_last_step' => $step])->save();
        }

        RateLimiter::clear($key);
        $request->session()->forget(self::PENDING);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('sa_2fa_ok', true);
        $user->forceFill(['last_login' => now()])->save();
        PlatformAuditLog::record($user, 'admin.login', 'user', (int) $user->getKey(), $user->email, null, $recovery ? ['kode_pemulihan' => true] : []);

        return redirect()->intended(route('sa.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $u = $request->user();
        if ($u) {
            PlatformAuditLog::record($u, 'admin.logout', 'user', (int) $u->getKey(), $u->email);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('sa.login');
    }

    private function pending(Request $request): ?User
    {
        $p = $request->session()->get(self::PENDING);
        if (! is_array($p) || empty($p['user_id']) || now()->timestamp - (int) ($p['at'] ?? 0) > 600) {
            $request->session()->forget(self::PENDING);

            return null;
        }
        $u = User::query()->whereKey((int) $p['user_id'])->where('status', 'active')->where('is_admin_platform', true)->first();

        return $u && $u->hasTwoFactorEnabled() ? $u : null;
    }
}
