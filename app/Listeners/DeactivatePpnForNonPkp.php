<?php

namespace App\Listeners;

use App\Services\Accounting\Tax\TaxCodeService;
use App\Services\Platform\Events\TaxModeChanged;
use App\Services\Platform\Tenancy\CurrentCompany;

/** Perusahaan non-PKP: semua kode PPN dinonaktifkan otomatis (Tahap 4 bagian 4). */
class DeactivatePpnForNonPkp
{
    public function __construct(private CurrentCompany $current, private TaxCodeService $taxes)
    {
    }

    public function handle(TaxModeChanged $event): void
    {
        if ($event->isPkp) {
            return;
        }

        $this->current->runAs($event->company, fn () => $this->taxes->deactivatePpn());
    }
}
