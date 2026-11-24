<?php

namespace App\Listeners;

use App\Services\Platform\Approval\DefaultApprovalRules;
use App\Services\Platform\Events\CompanyCreated;
use App\Services\Platform\Tenancy\CurrentCompany;

/** 6A.5: aturan approval bawaan untuk perusahaan baru (Owner dapat mengubahnya). Butuh role bawaan dari RbacSeeder. */
class SeedApprovalRulesForCompany
{
    public function __construct(private CurrentCompany $current, private DefaultApprovalRules $rules)
    {
    }

    public function handle(CompanyCreated $event): void
    {
        $this->current->runAs($event->company, fn () => $this->rules->seed());
    }
}
