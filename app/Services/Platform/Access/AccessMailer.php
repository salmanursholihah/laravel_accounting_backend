<?php

namespace App\Services\Platform\Access;

use App\Mail\PlatformBulkMail;
use App\Models\User;
use App\Services\Platform\Comms\EmailTemplateService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * SA-13: email sistem untuk tenant (undangan pengguna dan reset kata sandi). Isi diambil dari templat yang diedit Super Admin
 * (Komunikasi > templat), dengan cadangan config/comms.php. Kepala email memakai nama, warna, dan logo platform (SA-10).
 * Kegagalan kirim tidak pernah menggagalkan alur utama.
 */
class AccessMailer
{
    public function __construct(private EmailTemplateService $tpl)
    {
    }

    /** @return bool true bila email diserahkan ke pengirim tanpa galat */
    public function invitation(string $email, string $perusahaan, string $pengundang, string $role, string $token, Carbon $berlakuSampai): bool
    {
        try {
            $r = $this->tpl->render('undangan_pengguna', [
                'nama_perusahaan' => $perusahaan, 'nama_pengundang' => $pengundang, 'nama_role' => $role,
                'tautan_undangan' => route('web.invitation.show', ['token' => $token]), 'berlaku_sampai' => $berlakuSampai->format('d/m/Y H:i'),
            ]);
            Mail::to($email)->send(new PlatformBulkMail($r['subjek'], $r['isi'], null, null, 'Jika Anda tidak merasa diundang, abaikan email ini.'));

            return true;
        } catch (Throwable $e) {
            Log::warning('Email undangan gagal dikirim: ' . $e::class);

            return false;
        }
    }

    /** Dipakai sebagai ResetPassword::toMailUsing; penerima sudah diisi. */
    public function resetMail(User $user, string $url): PlatformBulkMail
    {
        $r = $this->tpl->render('reset_sandi', [
            'nama_pengguna' => $user->name, 'tautan_reset' => $url,
            'masa_berlaku_menit' => (int) config('auth.passwords.' . config('auth.defaults.passwords') . '.expire', 60),
        ]);

        return (new PlatformBulkMail($r['subjek'], $r['isi'], null, null, 'Jika Anda tidak memintanya, abaikan email ini.'))->to($user->email, $user->name);
    }
}
