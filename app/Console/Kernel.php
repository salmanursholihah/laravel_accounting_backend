<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Step 7A: hitung ulang HPP transaksi mundur; satu proses sekaligus, tidak menumpuk bila lambat
        $schedule->command('stock:recalc')->everyFiveMinutes()->withoutOverlapping();
        // B7: terbitkan draf Transaksi Berulang yang jatuh tempo (idempoten)
        $schedule->command('recurring:run')->dailyAt('01:00')->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
