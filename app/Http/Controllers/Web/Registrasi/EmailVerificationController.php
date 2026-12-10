<?php

namespace App\Http\Controllers\Web\Registrasi;

use App\Http\Controllers\Controller;
use App\Services\Registrasi\RegistrasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Verifikasi email khusus pendaftar Jalur B (tautan bertanda tangan, tanpa login). Bukan MustVerifyEmail global. */
class EmailVerificationController extends Controller
{
    public function verify(Request $request, int $id, string $hash, RegistrasiService $svc): View
    {
        $ok = $svc->verifikasi($id, $hash);

        return view('pages.auth.registrasi-info', $ok ? [
            'judul' => 'Email terverifikasi',
            'pesan' => 'Terima kasih. Pendaftaran Anda sekarang menunggu persetujuan pengelola perusahaan. Kami akan mengirim email setelah disetujui.',
            'tampilKirimUlang' => false,
        ] : [
            'judul' => 'Tautan tidak valid',
            'pesan' => 'Tautan verifikasi tidak valid atau sudah kedaluwarsa. Minta tautan baru di bawah.',
            'tampilKirimUlang' => true,
        ]);
    }

    public function resendForm(): View
    {
        abort_unless(config('registrasi.mandiri_aktif'), 404);

        return view('pages.auth.registrasi-resend');
    }

    public function resend(Request $request, RegistrasiService $svc): RedirectResponse
    {
        abort_unless(config('registrasi.mandiri_aktif'), 404);
        $d = $request->validate(['email' => ['required', 'email', 'max:190']], ['email.required' => 'Email wajib diisi.', 'email.email' => 'Format email tidak valid.']);

        $svc->kirimUlangVerifikasi($d['email']);

        return back()->with('success', 'Jika email tersebut terdaftar dan belum terverifikasi, tautan verifikasi baru sudah dikirim.');
    }
}
