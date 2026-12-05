<?php

namespace App\Jobs\Platform;

use App\Services\Platform\Backup\BackupManager;
use DomainException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** SA-9: uji restore sungguhan di antrean (impor dump bisa lama). Hasil tampil di riwayat backup. */
class RunRestoreTest implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 3900;

    public function __construct(public int $sourceId, public ?int $by = null)
    {
    }

    public function handle(BackupManager $m): void
    {
        try {
            $m->restoreTest($this->sourceId, $this->by, true);
        } catch (DomainException $e) {
            // syarat berubah sejak dijadwalkan (backup dihapus, uji lain berjalan): tidak ada baris yang dibuat
        }
    }
}
