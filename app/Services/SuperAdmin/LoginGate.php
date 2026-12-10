<?php

namespace App\Services\SuperAdmin;

use App\Models\CompanyUser;
use App\Models\User;

/** Pengecekan tambahan login tenant (web dan API). */
final class LoginGate
{
    /**
     * Pesan penolakan bila SEMUA perusahaan aktif milik user ditangguhkan/ditutup (pengguna tanpa keanggotaan tetap boleh
     * masuk untuk membuat perusahaan). Null = boleh masuk.
     */
    public static function companyBlockMessage(User $user): ?string
    {
        if ($pesan = self::registrationBlockMessage($user)) {
            return $pesan;
        }

        $status = CompanyUser::query()
            ->where('company_users.user_id', $user->getKey())->where('company_users.status', 'active')
            ->join('companies', 'companies.id', '=', 'company_users.company_id')
            ->pluck('companies.status')->all();

        if ($status === [] || in_array('active', $status, true)) {
            return null;
        }

        return in_array('suspended', $status, true)
            ? 'Perusahaan Anda sedang ditangguhkan. Hubungi pengelola platform.'
            : 'Perusahaan Anda sudah ditutup. Hubungi pengelola platform.';
    }

    /**
     * Registrasi (Jalur B): user yang TIDAK punya keanggotaan aktif dan punya keanggotaan menunggu/ditolak tidak boleh masuk
     * (mencegah pendaftar mandiri memakai fitur tanpa perusahaan, mis. membuat perusahaan sendiri lewat API).
     * User lama tanpa keanggotaan, atau yang hanya dinonaktifkan, tidak terpengaruh. Null = boleh masuk.
     */
    public static function registrationBlockMessage(User $user): ?string
    {
        if (! \App\Services\Registrasi\RegistrasiSchema::siap()) {
            return null;
        }

        $rows = CompanyUser::query()->where('user_id', $user->getKey())->get(['status', 'persetujuan']);
        if ($rows->isEmpty() || $rows->contains('status', 'active')) {
            return null;
        }

        if ($rows->contains('persetujuan', 'menunggu')) {
            return $user->email_verified_at === null
                ? 'Email Anda belum diverifikasi. Buka tautan verifikasi yang kami kirim ke email Anda, atau minta kirim ulang.'
                : 'Pendaftaran Anda sedang menunggu persetujuan pengelola perusahaan. Anda akan menerima email setelah disetujui.';
        }
        if ($rows->contains('persetujuan', 'ditolak') && ! $rows->contains('persetujuan', 'disetujui')) {
            return 'Pendaftaran Anda tidak disetujui oleh pengelola perusahaan. Hubungi pengelola perusahaan Anda.';
        }

        return null;
    }
}
