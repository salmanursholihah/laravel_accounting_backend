<?php

namespace App\Listeners;

use App\Services\Accounting\ChartOfAccounts\ApplyChartTemplate;
use App\Services\Platform\Events\CompanyCreated;

class ApplyChartTemplateForCompany
{
    public function __construct(private ApplyChartTemplate $template)
    {
    }

    public function handle(CompanyCreated $event): void
    {
        $this->template->handle($event->company, $event->template, (int) $event->owner->getKey());
    }
}
