<?php

namespace App\Services\Platform\Actions;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * Trial untuk pendaftar mandiri: perusahaan baru (yang sudah mendapat paket bawaan) dinaikkan ke paket trial.
 * Paket trial = paket aktif, BUKAN bawaan, dengan trial_days > 0; bila ada beberapa, yang urutannya terkecil.
 * Setelah berakhir, PlanResolver otomatis turun ke paket bawaan. Dipanggil di dalam transaksi pendaftaran.
 */
class GrantSignupTrial
{
    public function handle(Company $company): ?object
    {
        if (! config('plans.assign_default_on_create', true) || ! config('plans.signup_trial', true)) {
            return null;
        }
        if (! DB::table('platform_plans')->where('is_default', true)->where('is_active', true)->exists()) {
            return null;
        }
        $plan = DB::table('platform_plans')
            ->where('is_active', true)->where('is_default', false)->where('trial_days', '>', 0)
            ->orderBy('urutan')->orderBy('id')->first();
        if (! $plan) {
            return null;
        }

        $cur = DB::table('company_subscriptions')->where('company_id', $company->getKey())->where('is_current', true)->lockForUpdate()->first();
        if ($cur) {
            DB::table('company_subscriptions')->where('id', $cur->id)->update(['is_current' => false]);
        }
        DB::table('company_subscriptions')->insert([
            'company_id' => $company->getKey(), 'plan_id' => $plan->id, 'status' => 'trial', 'mulai_pada' => now()->toDateString(),
            'berakhir_pada' => now()->addDays((int) $plan->trial_days)->toDateString(), 'is_current' => true,
            'jenis' => 'naik', 'alasan' => 'Trial pendaftaran mandiri', 'created_by' => null, 'created_at' => now(),
        ]);

        return $plan;
    }
}