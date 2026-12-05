<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Http\Requests\Platform\LoginRequest;
use App\Models\CompanyUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** UC-01: login, logout, dan profil sesi. Pemilihan perusahaan tetap di CompanyController::select. */
class AuthController extends Controller
{
    public function login(LoginRequest $request, AuditLogger $audit): JsonResponse
    {
        $cred = $request->only('email', 'password') + ['status' => 'active'];
        $guard = Auth::guard('web');
        $provider = $guard->getProvider();

        // Pesan sama untuk email salah, sandi salah, dan akun ditangguhkan (tidak membocorkan keberadaan akun)
        $found = $provider->retrieveByCredentials($cred);
        if (! $found || ! $provider->validateCredentials($found, $cred)) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }

        // SA-1: Super Admin hanya lewat /platform; perusahaan ditangguhkan/ditutup ditolak
        /** @var User $found */
        if ($found->is_admin_platform) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }
        if ($blocked = \App\Services\SuperAdmin\LoginGate::companyBlockMessage($found)) {
            throw ValidationException::withMessages(['email' => $blocked]);
        }

        // Batch 6: login API belum punya langkah kode 2FA, jadi akun ber-2FA tidak boleh lolos hanya dengan kata sandi.
        // Mereka masuk lewat panel web (/panel/masuk), atau matikan 2FA di /panel/keamanan.
        /** @var User $found */
        if ($found->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Akun ini memakai verifikasi dua langkah. Masuk lewat panel web.',
                'code' => 'two_factor_required',
            ], 403);
        }

        $guard->login($found);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();
        $user->forceFill(['last_login' => now()])->save();
        $audit->log('user', $user->getKey(), 'login', userId: $user->getKey());

        return response()->json(['data' => $this->payload($user)]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($request->user())]);
    }

    public function logout(Request $request, AuditLogger $audit): JsonResponse
    {
        $id = $request->user()?->getKey();
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        if ($id) {
            $audit->log('user', $id, 'logout', userId: $id);
        }

        return response()->json(['message' => 'Anda sudah keluar.']);
    }

    private function payload(User $user): array
    {
        $companies = CompanyUser::query()
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->with(['company', 'role'])
            ->get()
            ->filter(fn ($m) => $m->company->status === 'active')
            ->map(fn ($m) => [
                'public_id' => $m->company->public_id,
                'nama' => $m->company->nama,
                'role' => $m->role->nama,
            ])
            ->values();

        return [
            'public_id' => $user->public_id,
            'name' => $user->name,
            'email' => $user->email,
            'is_admin_platform' => (bool) $user->is_admin_platform,
            'companies' => $companies,
        ];
    }
}
