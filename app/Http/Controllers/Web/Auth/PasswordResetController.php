<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Platform\Access\AccessMailer;
use App\Services\Platform\Audit\AuditLogger;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Batch 5: lupa dan reset kata sandi panel Web (UC-01).
 * Pesan untuk email tidak dikenal, akun ditangguhkan, dan email terkirim sengaja sama (tidak membocorkan keberadaan akun).
 * Hanya akun berstatus active yang dapat tautan. Setelah reset, token Sanctum (API/SPA) dicabut.
 */
class PasswordResetController extends Controller
{
    private const PESAN_KIRIM = 'Jika email terdaftar dan akunnya aktif, tautan reset kata sandi sudah dikirim. Periksa kotak masuk Anda.';

    private const PESAN_TOKEN = 'Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.';

    public function forgot(): View|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('web.dashboard');
        }

        return view('pages.auth.forgot-password');
    }

    public function sendLink(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        // Tautan di email harus menuju halaman panel, bukan route 'password.reset' bawaan Laravel.
        ResetPassword::createUrlUsing(fn ($user, string $token) => route('web.password.reset', [
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));

        // SA-13: isi email reset memakai templat Super Admin (bukan teks bawaan Laravel). Notifikasi ResetPassword tetap yang dikirim.
        ResetPassword::toMailUsing(fn ($user, string $token) => app(AccessMailer::class)->resetMail($user, route('web.password.reset', [
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ])));

        try {
            $status = Password::broker()->sendResetLink(['email' => $data['email'], 'status' => 'active']);
        } catch (Throwable $e) {
            // Gagal kirim email (SMTP belum diatur dsb.) dicatat, tetapi pesan ke pengguna tetap sama.
            report($e);
            $status = 'error';
        }

        if ($status === Password::RESET_LINK_SENT) {
            $id = User::query()->where('email', $data['email'])->value('id');
            if ($id) {
                $audit->log('user', (int) $id, 'reset_link', userId: (int) $id);
            }
        }

        return redirect()->route('web.password.request')->with('success', self::PESAN_KIRIM);
    }

    public function resetForm(Request $request, string $token): View
    {
        return view('pages.auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200', 'confirmed', PasswordRule::min(8)],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        $userId = null;
        $status = Password::broker()->reset(
            $data + ['status' => 'active'],
            function (User $user, string $password) use (&$userId) {
                // Cast 'hashed' pada model User yang meng-hash kata sandi.
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $user->tokens()->delete();
                $userId = (int) $user->getKey();
                $this->cutOtherSessions($userId);
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => self::PESAN_TOKEN]);
        }

        if ($userId) {
            $audit->log('user', $userId, 'password_reset', userId: $userId);
        }

        return redirect()->route('web.login')->with('success', 'Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.');
    }

    /**
     * Batch 5b: putuskan sesi panel di semua perangkat setelah kata sandi diganti.
     * Hanya bisa bila SESSION_DRIVER=database (tabel sessions punya user_id). Driver file/cookie tidak bisa dicari per pengguna.
     */
    private function cutOtherSessions(int $userId): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        try {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $userId)->delete();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
