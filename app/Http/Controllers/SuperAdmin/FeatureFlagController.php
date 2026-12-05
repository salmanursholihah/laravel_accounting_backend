<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\SuperAdmin\FeatureFlagAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Menu 5: feature flag. Penentuan per paket dilakukan di Menu 4; per perusahaan di halaman detail perusahaan. */
class FeatureFlagController extends SaController
{
    public function index(): View
    {
        $plans = DB::table('platform_plans')->orderBy('urutan')->get();

        return view('superadmin.flags.index', [
            'flags' => DB::table('platform_feature_flags')->orderBy('id')->get(),
            'plans' => $plans,
            'planFeatures' => $plans->mapWithKeys(fn ($p) => [$p->id => (array) json_decode($p->features_json ?? '[]', true)]),
            'overrides' => DB::table('platform_company_feature_overrides')->selectRaw('flag_kode, SUM(enabled = 1) aktif, SUM(enabled = 0) nonaktif')->groupBy('flag_kode')->get()->keyBy('flag_kode'),
        ]);
    }

    public function update(Request $r, string $kode, FeatureFlagAdminService $s): RedirectResponse
    {
        $d = $r->validate(['nama' => ['required', 'string', 'max:120'], 'deskripsi' => ['nullable', 'string', 'max:500'], 'status_rilis' => ['required', 'in:segera,tersedia']]);

        return $this->act(fn () => $s->updateFlag($r->user(), $kode, $d['nama'], $d['deskripsi'] ?? null, $d['status_rilis'], $this->reason($r)), 'Flag diperbarui.');
    }
}
