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
}
