<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Auth\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Batch 5b: langkah kedua login untuk akun ber-2FA. Tamu (belum login), tetapi hanya bisa dibuka bila kata sandi
 * sudah benar di LoginController::store (id pengguna disimpan di sesi, berlaku 10 menit).
 */
class TwoFactorChallengeController extends Controller
{
    public const SESSION_KEY = 'two_factor_pending';

    private const BERLAKU_DETIK = 600;

    private const MAKS_GAGAL = 5;

    public function create(Request $request): View|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('web.dashboard');
        }
        if ($this->pendingUser($request) === null) {
            return redirect()->route('web.login');
        }

        return view('pages.auth.two-factor-challenge');
    }

    public function store(Request $request, TotpService $totp, AuditLogger $audit): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return redirect()->route('web.login')->withErrors(['email' => 'Sesi verifikasi habis. Masuk lagi.']);
        }

        $data = $request->validate(
            ['code' => ['required', 'string', 'max:64']],
            ['code.required' => 'Kode wajib diisi.'],
        );

        $key = '2fa:' . $user->getKey();
        if (RateLimiter::tooManyAttempts($key, self::MAKS_GAGAL)) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('web.login')->withErrors(['email' => 'Terlalu banyak percobaan kode. Masuk lagi nanti.']);
        }

        $secret = $totp->secretOf($user);
        $lastStep = $user->getAttribute('two_factor_last_step');
        $step = $secret ? $totp->verify($secret, $data['code'], $lastStep === null ? null : (int) $lastStep) : null;
        $pakaiPemulihan = false;

        if ($step === null) {
            $pakaiPemulihan = $totp->consumeRecoveryCode($user, $data['code']);
            if (! $pakaiPemulihan) {
                RateLimiter::hit($key, 60);
                throw ValidationException::withMessages(['code' => 'Kode tidak valid atau sudah dipakai.']);
            }
        } else {
            $user->forceFill(['two_factor_last_step' => $step])->save();
        }

        RateLimiter::clear($key);
        $request->session()->forget(self::SESSION_KEY);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        $user->forceFill(['last_login' => now()])->save();
        $audit->log('user', $user->getKey(), 'login', userId: $user->getKey());
        if ($pakaiPemulihan) {
            $audit->log('user', $user->getKey(), 'two_factor_recovery_used', userId: $user->getKey());
        }

        return redirect()->intended(route('web.dashboard'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('web.login');
    }

    private function pendingUser(Request $request): ?User
    {
        $p = $request->session()->get(self::SESSION_KEY);
        if (! is_array($p) || empty($p['user_id']) || empty($p['at'])) {
            return null;
        }
        if (now()->timestamp - (int) $p['at'] > self::BERLAKU_DETIK) {
            $request->session()->forget(self::SESSION_KEY);

            return null;
        }

        $user = User::query()->whereKey((int) $p['user_id'])->where('status', 'active')->first();

        return $user && $user->hasTwoFactorEnabled() ? $user : null;
    }
}
