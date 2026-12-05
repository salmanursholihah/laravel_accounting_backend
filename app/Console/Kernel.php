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
        // SA-4: integritas malam, retensi mingguan, backup (hanya bila driver bukan 'fake'; backup sungguhan dijalankan di luar aplikasi)
        $schedule->command('platform:integrity-check')->dailyAt('02:30')->withoutOverlapping();
        $schedule->command('platform:retention')->weeklyOn(0, '03:30')->withoutOverlapping();
        $schedule->command('platform:export-prune')->dailyAt('03:45')->withoutOverlapping();
        // SA-6c: peringatan otomatis ke Super Admin
        // SA-6d: pengingat langganan harian dan pemeliharaan berakhir otomatis
        $schedule->command('platform:subscription-reminders')->dailyAt('08:00')->withoutOverlapping();
        $schedule->command('platform:maintenance-expire')->everyMinute()->withoutOverlapping();
        $schedule->command('platform:alerts')->everyThirtyMinutes()->withoutOverlapping();
        if (config('platform_ops.backup_driver') !== 'fake') {
            $schedule->command('platform:backup full')->dailyAt('01:30')->withoutOverlapping();
            // SA-9: ulangi salinan luar yang gagal; uji restore sungguhan sebulan sekali (hanya bila diaktifkan di .env)
            if ((string) config('platform_ops.offsite.disk') !== '') {
                $schedule->command('platform:backup-offsite')->dailyAt('06:00')->withoutOverlapping();
            }
            if (config('platform_ops.restore_test.real')) {
                $schedule->command('platform:restore-test')->monthlyOn(1, '04:30')->withoutOverlapping();
            }
        }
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
