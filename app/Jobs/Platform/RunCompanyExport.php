<?php

namespace App\Jobs\Platform;

use App\Services\Platform\Export\CompanyExporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** SA-12: ekspor satu perusahaan di antrean. Hasil dan galat dicatat di barisnya, bukan dilempar. */
class RunCompanyExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public int $exportId)
    {
    }

    public function handle(CompanyExporter $x): void
    {
        $x->run($this->exportId);
    }
}
