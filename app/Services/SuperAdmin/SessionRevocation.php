<?php

namespace App\Services\SuperAdmin;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Carbon;

/** Sesi web yang dibuat sebelum users.session_revoked_at dianggap dicabut. login_at diisi listener saat login. */
final class SessionRevocation
{
    public static function revoked(User $user, Session $session): bool
    {
        $rev = $user->getAttribute('session_revoked_at');
        if ($rev === null) {
            return false;
        }
        $at = $session->get('login_at');

        return $at === null || (int) $at < Carbon::parse($rev)->timestamp;
    }
}
