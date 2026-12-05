<?php

namespace App\Listeners;

use App\Services\Platform\Events\CompanyCreated;
use Illuminate\Support\Facades\DB;

/** SA-2: perusahaan baru mendapat paket bawaan (trial bila paket punya trial_days). Ikut transaksi pembuatan perusahaan. */
class AssignDefaultPlanForCompany
{
    public function handle(CompanyCreated $event): void
    {
        if (! config('plans.assign_default_on_create', true)) {
            return;
        }
        $plan = DB::table('platform_plans')->where('is_default', true)->where('is_active', true)->first();
        if (! $plan) {
            return;
        }
        $trial = (int) $plan->trial_days > 0;
        $akhir = $trial ? now()->addDays((int) $plan->trial_days) : ($plan->masa_aktif_hari ? now()->addDays((int) $plan->masa_aktif_hari) : null);

        DB::table('company_subscriptions')->insert([
            'company_id' => $event->company->getKey(), 'plan_id' => $plan->id, 'status' => $trial ? 'trial' : 'active',
            'mulai_pada' => now()->toDateString(), 'berakhir_pada' => $akhir?->toDateString(), 'is_current' => true,
            'jenis' => 'awal', 'alasan' => 'Paket bawaan perusahaan baru', 'created_by' => null, 'created_at' => now(),
        ]);
    }
}
