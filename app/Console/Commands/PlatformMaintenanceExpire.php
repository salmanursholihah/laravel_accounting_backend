<?php

namespace App\Console\Commands;

use App\Services\Platform\Maintenance\MaintenanceService;
use Illuminate\Console\Command;

/** SA-6d: matikan mode pemeliharaan yang diatur berakhir otomatis bila perkiraan selesai sudah lewat. */
class PlatformMaintenanceExpire extends Command
{
    protected $signature = 'platform:maintenance-expire';

    protected $description = 'Matikan mode pemeliharaan otomatis bila sudah melewati perkiraan selesai';

    public function handle(MaintenanceService $m): int
    {
        $this->line($m->expireIfDue() ? 'Mode pemeliharaan dimatikan.' : 'Tidak ada yang perlu dimatikan.');

        return self::SUCCESS;
    }
}
