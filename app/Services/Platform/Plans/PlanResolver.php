<?php

namespace App\Services\Platform\Plans;

use Illuminate\Support\Facades\DB;

/**
 * Paket efektif sebuah perusahaan (hanya membaca metadata paket, tidak menyentuh data keuangan).
 * - Tanpa baris langganan sama sekali  => legacy: tanpa batas, semua fitur aktif (perusahaan lama tidak berubah).
 * - Langganan berjalan dan masih berlaku => paket itu.
 * - Langganan berjalan tetapi sudah lewat berakhir_pada, atau dibatalkan => jatuh ke paket bawaan (is_default).
 * Tidak ada cache lintas request: tes dan perubahan Super Admin langsung terbaca.
 */
class PlanResolver
{
    /** @return array{mode:string, plan:?object, subscription:?object, features:list<string>} mode: legacy|plan|fallback */
    public function for(int $companyId): array
    {
        $sub = DB::table('company_subscriptions')->where('company_id', $companyId)->where('is_current', true)->first();
        if (! $sub) {
            $everHad = DB::table('company_subscriptions')->where('company_id', $companyId)->exists();
            if (! $everHad) {
                return ['mode' => 'legacy', 'plan' => null, 'subscription' => null, 'features' => []];
            }

            return $this->fallback(null);
        }

        $expired = $sub->berakhir_pada !== null && $sub->berakhir_pada < now()->toDateString();
        if ($expired || $sub->status === 'cancelled') {
            return $this->fallback($sub);
        }

        $plan = DB::table('platform_plans')->where('id', $sub->plan_id)->first();

        return ['mode' => 'plan', 'plan' => $plan, 'subscription' => $sub, 'features' => $this->features($plan)];
    }

    /** @return list<string> */
    public function features(?object $plan): array
    {
        return $plan && $plan->features_json ? (array) json_decode($plan->features_json, true) : [];
    }

    public function defaultPlan(): ?object
    {
        return DB::table('platform_plans')->where('is_default', true)->first();
    }

    private function fallback(?object $sub): array
    {
        $plan = $this->defaultPlan();

        return ['mode' => 'fallback', 'plan' => $plan, 'subscription' => $sub, 'features' => $this->features($plan)];
    }

    /** Batas satu jenis: null = tanpa batas. */
    public function limit(int $companyId, string $kolom): ?int
    {
        $r = $this->for($companyId);

        return $r['plan'] && $r['plan']->{$kolom} !== null ? (int) $r['plan']->{$kolom} : null;
    }
}
