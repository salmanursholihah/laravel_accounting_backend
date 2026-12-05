<?php

namespace App\Services\Platform\Plans;

use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Feature flag per paket atau per perusahaan. Urutan: (1) kode tidak terdaftar sebagai flag => aktif (tidak dikelola);
 * (2) perusahaan legacy (tanpa langganan) => aktif; (3) override perusahaan; (4) termasuk di fitur paket efektif.
 */
class FeatureFlags
{
    public function __construct(private PlanResolver $plans, private CurrentCompany $current)
    {
    }

    public function enabled(int $companyId, string $kode): bool
    {
        if (! DB::table('platform_feature_flags')->where('kode', $kode)->exists()) {
            return true;
        }
        $o = DB::table('platform_company_feature_overrides')->where('company_id', $companyId)->where('flag_kode', $kode)->value('enabled');
        if ($o !== null) {
            return (bool) $o;
        }
        $r = $this->plans->for($companyId);
        if ($r['mode'] === 'legacy') {
            return true;
        }

        return in_array($kode, $r['features'], true);
    }

    /** Untuk middleware: perusahaan aktif sekarang. Tanpa konteks perusahaan => tidak dibatasi (pemeriksaan hak yang menolak). */
    public function enabledForCurrent(string $kode): bool
    {
        $id = $this->current->idOrNull();

        return $id === null || $this->enabled($id, $kode);
    }

    /** Label tampilan bila nonaktif: "Segera" untuk fitur yang belum dirilis, selain itu "Tidak termasuk paket". */
    public function disabledLabel(string $kode): string
    {
        $rilis = DB::table('platform_feature_flags')->where('kode', $kode)->value('status_rilis');

        return $rilis === 'segera' ? 'Segera' : 'Tidak termasuk paket';
    }
}
