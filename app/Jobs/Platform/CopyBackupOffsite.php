<?php

namespace App\Jobs\Platform;

use App\Services\Platform\Backup\OffsiteCopier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** SA-9: salin satu backup ke luar server. Hasil dicatat di baris backup; tidak ada percobaan ulang otomatis (ada perintah terjadwal harian). */
class CopyBackupOffsite implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public int $runId)
    {
    }

    public function handle(OffsiteCopier $copier): void
    {
        $copier->copy($this->runId);
    }
}
