<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Models\Company;
use App\Services\SuperAdmin\FeatureFlagAdminService;
use App\Services\SuperAdmin\SubscriptionAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Langganan manual dan override flag per perusahaan. Semua aksi wajib alasan dan tercatat di log platform. */
class SubscriptionController extends SaController
{
    public function assign(Request $r, string $publicId, SubscriptionAdminService $s): RedirectResponse
    {
        $d = $r->validate(['plan_id' => ['required', 'integer'], 'mode' => ['required', 'in:trial,active'], 'mulai' => ['nullable', 'date'], 'berakhir' => ['nullable', 'date']]);

        return $this->act(fn () => $s->assign($r->user(), $this->find($publicId), (int) $d['plan_id'], $d['mode'], $d['mulai'] ?? null, $d['berakhir'] ?? null, $this->reason($r)), 'Paket perusahaan diperbarui.');
    }

    public function extend(Request $r, string $publicId, SubscriptionAdminService $s): RedirectResponse
    {
        $d = $r->validate(['berakhir' => ['required', 'date']]);

        return $this->act(fn () => $s->extend($r->user(), $this->find($publicId), $d['berakhir'], $this->reason($r)), 'Masa aktif diperpanjang.');
    }

    public function override(Request $r, string $publicId, FeatureFlagAdminService $s): RedirectResponse
    {
        $d = $r->validate(['flag' => ['required', 'string', 'max:60'], 'nilai' => ['required', 'in:aktif,nonaktif,ikuti_paket']]);
        $v = ['aktif' => true, 'nonaktif' => false, 'ikuti_paket' => null][$d['nilai']];

        return $this->act(fn () => $s->setCompanyOverride($r->user(), $this->find($publicId), $d['flag'], $v, $this->reason($r)), 'Flag perusahaan diperbarui.');
    }

    private function find(string $publicId): Company
    {
        return Company::query()->where('public_id', $publicId)->firstOrFail();
    }
}
