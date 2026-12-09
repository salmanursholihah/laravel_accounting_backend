<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Auth\RegisterRequest;
use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Actions\GrantSignupTrial;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Landing\LandingContent;
use App\Support\Web\ActiveMemberships;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Pendaftaran mandiri (/panel/daftar). Membuat akun, lalu perusahaan lewat CreateCompany (UC-02) supaya semua
 * pengisian awal (cabang, tahun buku, penomoran, bagan akun, pajak, paket bawaan/trial) sama persis dengan jalur biasa.
 * Satu transaksi: bila pembuatan perusahaan gagal, akun ikut dibatalkan. Dapat ditutup Super Admin lewat Halaman depan > Pengaturan umum.
 */
class RegisterController extends Controller
{
    public function create(): View|RedirectResponse
    {
        // Pengguna perusahaan yang sudah login diarahkan ke dashboard. Super Admin TIDAK dialihkan: panel tenant akan
        // mengeluarkannya dan ia berakhir di halaman login (bukan form daftar), padahal ia hanya sedang melihat pratinjau landing.
        $u = Auth::guard('web')->user();
        if ($u && ! $u->is_admin_platform) {
            return redirect()->route('web.dashboard');
        }

        return view('pages.auth.register', ['terbuka' => LandingContent::registrationOpen(), 'paket' => $this->paketBawaan()]);
    }

    public function store(RegisterRequest $request, CreateCompany $createCompany, AuditLogger $audit): RedirectResponse
    {
        $sudah = Auth::guard('web')->user();
        if ($sudah && ! $sudah->is_admin_platform) {
            return redirect()->route('web.dashboard'); // sudah punya sesi: jangan membuat akun kedua dari tab lama
        }
        if (! LandingContent::registrationOpen()) {
            return redirect()->route('web.register')->withErrors(['form' => 'Pendaftaran sedang ditutup.']);
        }
        $d = $request->validated();

        try {
            [$user, $company] = DB::transaction(function () use ($d, $createCompany) {
                $user = User::create(['name' => trim($d['name']), 'email' => $d['email'], 'password' => $d['password'], 'status' => 'active']);
                $company = $createCompany->handle($user, [
                    'nama' => trim($d['nama_perusahaan']),
                    'is_pkp' => (bool) ($d['is_pkp'] ?? false),
                    'tanggal_mulai_pembukuan' => $d['tanggal_mulai_pembukuan'],
                    'template' => $d['template'],
                ]);

                app(GrantSignupTrial::class)->handle($company); // trial paket untuk pendaftar mandiri

                return [$user, $company];
            });
        } catch (DomainException $e) {
            return back()->withErrors(['form' => $e->getMessage()])->withInput($request->except('password', 'password_confirmation'));
        } catch (ModelNotFoundException $e) {
            // Data dasar belum ada (mis. role Owner: jalankan 'php artisan db:seed --class=RbacSeeder'). Jangan tampil sebagai 404.
            Log::error('Pendaftaran gagal: data dasar tidak ditemukan', ['model' => $e->getModel(), 'ids' => $e->getIds()]);

            return back()->withErrors(['form' => 'Pendaftaran belum bisa diproses: data dasar sistem belum disiapkan. Hubungi admin.'])->withInput($request->except('password', 'password_confirmation'));
        }

        if ($sudah) { // Super Admin yang mencoba pendaftaran: akhiri sesi platformnya dulu agar tidak bercampur dengan sesi tenant
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put(ActiveMemberships::SESSION_KEY, $company->public_id);
        $user->forceFill(['last_login' => now()])->save();
        $audit->log('user', $user->getKey(), 'register', userId: $user->getKey());

        return redirect()->route('web.dashboard')->with('success', 'Selamat datang! Akun dan perusahaan Anda sudah siap.');
    }

    /** Info paket bawaan untuk ditampilkan di formulir (masa percobaan), bila ada. */
    private function paketBawaan(): ?object
    {
        return collect(LandingContent::plans())->firstWhere('is_default', 1) ?? collect(LandingContent::plans())->first(fn ($p) => (bool) $p->is_default);
    }
}
