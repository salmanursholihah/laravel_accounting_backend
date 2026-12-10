<?php

namespace App\Http\Controllers\Web\Registrasi;

use App\Exceptions\RegistrasiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Registrasi\JoinRegisterRequest;
use App\Services\Platform\Landing\LandingContent;
use App\Services\Registrasi\RegistrasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/** Jalur B: /panel/daftar/bergabung. Nonaktif (404) bila config registrasi.mandiri_aktif = false. */
class JoinRegisterController extends Controller
{
    public function create(RegistrasiService $svc): View|RedirectResponse
    {
        abort_unless(config('registrasi.mandiri_aktif'), 404);
        $u = Auth::guard('web')->user();
        if ($u && ! $u->is_admin_platform) {
            return redirect()->route('web.dashboard');
        }

        return view('pages.auth.register-join', [
            'terbuka' => LandingContent::registrationOpen(),
            'roles' => $svc->roleMandiriOptions(),
        ]);
    }

    public function store(JoinRegisterRequest $request, RegistrasiService $svc): RedirectResponse
    {
        abort_unless(config('registrasi.mandiri_aktif'), 404);
        $u = Auth::guard('web')->user();
        if ($u && ! $u->is_admin_platform) {
            return redirect()->route('web.dashboard');
        }
        if (! LandingContent::registrationOpen()) {
            return redirect()->route('web.register.join')->withErrors(['form' => 'Pendaftaran sedang ditutup.']);
        }

        // Anti brute force kode: kode salah dihitung per IP, terpisah dari throttle request.
        $kunci = 'registrasi-kode-gagal:' . $request->ip();
        $batas = (int) config('registrasi.throttle.kode_per_jam', 20);
        $kembali = fn (string $pesan) => back()->withErrors(['kode_perusahaan' => $pesan])
            ->withInput($request->except('password', 'password_confirmation'));

        if (RateLimiter::tooManyAttempts($kunci, $batas)) {
            return $kembali('Terlalu banyak percobaan. Coba lagi dalam ' . ceil(RateLimiter::availableIn($kunci) / 60) . ' menit.');
        }

        try {
            $svc->daftarMandiri($request->validated());
        } catch (RegistrasiException $e) {
            if ($e->getMessage() === RegistrasiService::PESAN_KODE_GENERIK) {
                RateLimiter::hit($kunci, 3600);
            }

            return $kembali($e->getMessage());
        }

        // Respons sama untuk akun baru maupun email yang sudah terdaftar.
        return redirect()->route('web.registrasi.done')->with('registrasi_email', $request->validated('email'));
    }

    public function done(): View
    {
        return view('pages.auth.registrasi-info', [
            'judul' => 'Periksa email Anda',
            'pesan' => 'Jika data Anda valid, kami sudah mengirim tautan verifikasi ke ' . (session('registrasi_email') ?: 'email Anda')
                . '. Setelah email terverifikasi, pengelola perusahaan akan meninjau pendaftaran Anda. Anda bisa masuk setelah disetujui.',
            'tampilKirimUlang' => true,
        ]);
    }
}
