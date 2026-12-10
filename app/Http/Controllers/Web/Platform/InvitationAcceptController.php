<?php

namespace App\Http\Controllers\Web\Platform;

use App\Exceptions\AccessException;
use App\Http\Controllers\Controller;
use App\Services\Platform\Access\CompanyUserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * SA-13: halaman terima undangan dari tautan email (/panel/undangan/{token}). Wajib login; email akun harus sama dengan email undangan.
 * Penerimaan memakai CompanyUserService::accept (aturan, kuota, dan audit yang sama dengan jalur API).
 */
class InvitationAcceptController extends Controller
{
    public function show(Request $request, string $token): View|RedirectResponse
    {
        // Tamu: bila registrasi lewat undangan mati, perilaku lama (wajib login dulu).
        $tamu = $request->user() === null;
        if ($tamu && ! config('registrasi.undangan_aktif')) {
            return redirect()->guest(route('web.login'));
        }

        $inv = DB::table('user_invitations as i')
            ->join('companies as c', 'c.id', '=', 'i.company_id')
            ->join('roles as r', 'r.id', '=', 'i.role_id')
            ->where('i.token_hash', hash('sha256', $token))
            ->first(['i.email', 'i.status', 'i.kedaluwarsa_pada', 'c.nama as perusahaan', 'c.status as status_perusahaan', 'r.nama as role']);

        $masalah = null;
        if (! $inv || $inv->status !== 'pending') {
            $masalah = 'Undangan tidak valid atau sudah dipakai.';
        } elseif (now()->gt($inv->kedaluwarsa_pada)) {
            $masalah = 'Undangan sudah kedaluwarsa. Minta undangan baru kepada pengundang.';
        } elseif ($inv->status_perusahaan !== 'active') {
            $masalah = 'Perusahaan ini sedang tidak aktif.';
        } elseif ($inv->role === 'Owner') { // Owner tunggal: undangan lama ber-role Owner tidak berlaku
            $masalah = 'Undangan ini tidak berlaku lagi. Minta undangan baru kepada pengelola perusahaan.';
        } elseif (! $tamu && mb_strtolower((string) $request->user()->email) !== mb_strtolower($inv->email)) {
            $masalah = 'Undangan ini ditujukan untuk ' . $inv->email . ', sedangkan Anda masuk sebagai ' . $request->user()->email . '. Keluar lalu masuk dengan email yang diundang.';
        }

        if ($tamu && ! $masalah) {
            $request->session()->put('url.intended', route('web.invitation.show', ['token' => $token])); // kembali ke sini setelah masuk
        }

        return view('pages.auth.accept-invitation', ['inv' => $masalah ? null : $inv, 'masalah' => $masalah, 'token' => $token, 'tamu' => $tamu]);
    }

    public function accept(Request $request, string $token, CompanyUserService $svc): RedirectResponse
    {
        try {
            $hasil = $svc->accept($token, $request->user());
        } catch (AccessException $e) { // termasuk QuotaException
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.company.choose')->with('success', 'Anda sudah bergabung ke ' . $hasil['nama'] . '. Pilih perusahaan untuk mulai.');
    }
}
