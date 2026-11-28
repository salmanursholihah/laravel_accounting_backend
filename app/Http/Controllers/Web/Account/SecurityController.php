<?php

namespace App\Http\Controllers\Web\Account;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Auth\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Batch 5b: halaman Keamanan Akun (/panel/keamanan). Pengguna mengaktifkan, mengonfirmasi, dan mematikan 2FA sendiri.
 * Tersedia untuk semua pengguna yang login (Owner/Admin paling dianjurkan). Aksi sensitif meminta kata sandi saat ini.
 */
class SecurityController extends Controller
{
    public function index(Request $request, TotpService $totp): View
    {
        /** @var User $user */
        $user = $request->user();
        $secret = $totp->secretOf($user);
        $pending = $secret !== null && ! $user->hasTwoFactorEnabled();

        return view('pages.account.security', [
            'enabled' => $user->hasTwoFactorEnabled(),
            'pending' => $pending,
            'secret' => $pending ? $secret : null,
            'secretGrouped' => $pending ? trim(chunk_split($secret, 4, ' ')) : null,
            'uri' => $pending ? $totp->otpauthUri($secret, $user->email) : null,
            'codesLeft' => $user->hasTwoFactorEnabled() ? $totp->recoveryCodesLeft($user) : 0,
            'recoveryCodes' => session('recovery_codes'),
        ]);
    }

    public function start(Request $request, TotpService $totp): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('web.security.index')->with('error', 'Verifikasi dua langkah sudah aktif.');
        }

        $totp->storeSecret($user, $totp->generateSecret());

        return redirect()->route('web.security.index');
    }

    public function confirm(Request $request, TotpService $totp, AuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $secret = $totp->secretOf($user);
        if ($secret === null || $user->hasTwoFactorEnabled()) {
            return redirect()->route('web.security.index')->with('error', 'Mulai pengaktifan dulu.');
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Kode wajib diisi.']);

        $step = $totp->verify($secret, $data['code']);
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'Kode tidak cocok. Periksa jam ponsel Anda dan coba kode terbaru.']);
        }

        $codes = $totp->regenerateRecoveryCodes($user);
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step])->save();
        $audit->log('user', $user->getKey(), 'two_factor_enabled', userId: $user->getKey());

        return redirect()->route('web.security.index')
            ->with('success', 'Verifikasi dua langkah aktif. Simpan kode pemulihan di bawah.')
            ->with('recovery_codes', $codes);
    }

    public function regenerate(Request $request, TotpService $totp, AuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->assertPassword($request, $user);
        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('web.security.index')->with('error', 'Verifikasi dua langkah belum aktif.');
        }

        $codes = $totp->regenerateRecoveryCodes($user);
        $audit->log('user', $user->getKey(), 'two_factor_recovery_regenerated', userId: $user->getKey());

        return redirect()->route('web.security.index')
            ->with('success', 'Kode pemulihan baru dibuat. Kode lama tidak berlaku lagi.')
            ->with('recovery_codes', $codes);
    }

    public function disable(Request $request, TotpService $totp, AuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->assertPassword($request, $user);

        $wasEnabled = $user->hasTwoFactorEnabled();
        $totp->clear($user);
        if ($wasEnabled) {
            $audit->log('user', $user->getKey(), 'two_factor_disabled', userId: $user->getKey());
        }

        return redirect()->route('web.security.index')->with('success', 'Verifikasi dua langkah dimatikan.');
    }

    private function assertPassword(Request $request, User $user): void
    {
        $request->validate(['password' => ['required', 'string', 'max:200']], ['password.required' => 'Kata sandi wajib diisi.']);

        if (! Hash::check((string) $request->input('password'), (string) $user->password)) {
            throw ValidationException::withMessages(['password' => 'Kata sandi saat ini salah.']);
        }
    }
}
