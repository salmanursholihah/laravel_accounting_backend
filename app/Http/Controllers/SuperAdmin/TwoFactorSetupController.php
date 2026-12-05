<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use App\Services\Platform\Auth\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Pengaktifan 2FA wajib bagi Super Admin. Setelah dikonfirmasi, sesi ini otomatis dianggap terverifikasi. */
class TwoFactorSetupController extends Controller
{
    public function show(Request $request, TotpService $totp): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->hasTwoFactorEnabled() && ! session('recovery_codes')) {
            return redirect()->route('sa.dashboard');
        }
        $secret = $user->hasTwoFactorEnabled() ? null : $totp->secretOf($user);

        return view('superadmin.auth.setup-2fa', [
            'secret' => $secret,
            'secretGrouped' => $secret ? trim(chunk_split($secret, 4, ' ')) : null,
            'uri' => $secret ? $totp->otpauthUri($secret, $user->email, 'Kasira Platform') : null,
            'recoveryCodes' => session('recovery_codes'),
        ]);
    }

    public function start(Request $request, TotpService $totp): RedirectResponse
    {
        if (! $request->user()->hasTwoFactorEnabled()) {
            $totp->storeSecret($request->user(), $totp->generateSecret());
        }

        return redirect()->route('sa.2fa.setup');
    }

    public function confirm(Request $request, TotpService $totp): RedirectResponse
    {
        $user = $request->user();
        $secret = $totp->secretOf($user);
        if ($secret === null || $user->hasTwoFactorEnabled()) {
            return redirect()->route('sa.2fa.setup');
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Kode wajib diisi.']);
        $step = $totp->verify($secret, $data['code']);
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'Kode tidak cocok. Periksa jam ponsel dan coba kode terbaru.']);
        }

        $codes = $totp->regenerateRecoveryCodes($user);
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step])->save();
        $request->session()->put('sa_2fa_ok', true);
        PlatformAuditLog::record($user, 'admin.2fa_enabled', 'user', (int) $user->getKey(), $user->email);

        return redirect()->route('sa.2fa.setup')->with('recovery_codes', $codes)->with('success', 'Verifikasi dua langkah aktif. Simpan kode pemulihan.');
    }
}
