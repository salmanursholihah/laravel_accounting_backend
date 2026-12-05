<?php

namespace App\Listeners;

use App\Models\LoginHistory;
use Illuminate\Auth\Events\Login;

/** Setiap login guard web: tandai waktu login di sesi (untuk pencabutan sesi) dan catat riwayat login (IP, waktu). */
class RecordWebLogin
{
    public function handle(Login $event): void
    {
        if ($event->guard !== 'web') {
            return;
        }
        $r = request();
        if ($r && $r->hasSession()) {
            $r->session()->put('login_at', now()->timestamp);
        }
        try {
            LoginHistory::record((int) $event->user->getAuthIdentifier(), $event->user->email ?? null, true, $r && $r->is('platform*') ? 'platform' : 'panel');
        } catch (\Throwable $e) {
            report($e); // riwayat login tidak boleh menggagalkan login
        }
    }
}
