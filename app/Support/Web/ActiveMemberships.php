<?php

namespace App\Support\Web;

use App\Models\CompanyUser;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Keanggotaan perusahaan aktif milik user untuk antarmuka Web (sesi).
 * Aturan sama dengan Api\Platform\CompanyController::mine/select dan SetCurrentCompany:
 * keanggotaan 'active' DAN perusahaan 'active'. Kunci sesi 'active_company' (public_id) dipakai bersama SPA Kasira.
 */
final class ActiveMemberships
{
    public const SESSION_KEY = 'active_company';

    /** @return Collection<int, CompanyUser> */
    public function forUser(User $user): Collection
    {
        return CompanyUser::query()
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->whereHas('company', fn ($q) => $q->where('status', 'active'))
            ->with(['company', 'role'])
            ->get();
    }

    public function find(User $user, string $publicId): ?CompanyUser
    {
        return CompanyUser::query()
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->whereHas('company', fn ($q) => $q->where('public_id', $publicId)->where('status', 'active'))
            ->with(['company', 'role'])
            ->first();
    }
}
