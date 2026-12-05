<?php

namespace App\Console\Commands;

use App\Services\SuperAdmin\SubscriptionReminderService;
use Illuminate\Console\Command;

/** SA-6d: pengingat langganan/trial hampir habis ke Owner (harian). */
class PlatformSubscriptionReminders extends Command
{
    protected $signature = 'platform:subscription-reminders';

    protected $description = 'Kirim pengingat trial/langganan hampir habis dan pemberitahuan berakhir ke Owner';

    public function handle(SubscriptionReminderService $s): int
    {
        $r = $s->run();
        $this->line("Email pengingat terkirim {$r['dikirim']}, dilewati (sudah dikirim) {$r['dilewati']}.");

        return self::SUCCESS;
    }
}
