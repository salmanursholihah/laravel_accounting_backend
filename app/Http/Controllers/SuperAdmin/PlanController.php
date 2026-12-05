<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\SuperAdmin\PlanAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Menu 4: Paket dan langganan (master paket). Riwayat langganan per perusahaan ada di halaman detail perusahaan. */
class PlanController extends SaController
{
    public function index(): View
    {
        return view('superadmin.plans.index', [
            'plans' => DB::table('platform_plans')->orderBy('urutan')->orderBy('id')->get(),
            'flags' => DB::table('platform_feature_flags')->orderBy('id')->get(),
            'pakai' => DB::table('company_subscriptions')->where('is_current', true)->groupBy('plan_id')->selectRaw('plan_id, COUNT(*) n')->pluck('n', 'plan_id'),
        ]);
    }

    public function store(Request $r, PlanAdminService $s): RedirectResponse
    {
        $d = $this->data($r, true);

        return $this->act(fn () => $s->save($r->user(), null, $d, $this->reason($r)), 'Paket dibuat.');
    }

    public function update(Request $r, int $id, PlanAdminService $s): RedirectResponse
    {
        $d = $this->data($r, false);

        return $this->act(fn () => $s->save($r->user(), $id, $d, $this->reason($r)), 'Paket diperbarui. Berlaku untuk semua perusahaan di paket ini.');
    }

    public function makeDefault(Request $r, int $id, PlanAdminService $s): RedirectResponse
    {
        return $this->act(fn () => $s->setDefault($r->user(), $id, $this->reason($r)), 'Paket bawaan diganti.');
    }

    public function toggle(Request $r, int $id, PlanAdminService $s): RedirectResponse
    {
        $active = (bool) $r->validate(['aktif' => ['required', 'boolean']])['aktif'];

        return $this->act(fn () => $s->setActive($r->user(), $id, $active, $this->reason($r)), $active ? 'Paket diaktifkan.' : 'Paket dinonaktifkan.');
    }

    private function data(Request $r, bool $create): array
    {
        $int = ['nullable', 'integer', 'min:0', 'max:100000000'];

        return $r->validate([
            'kode' => $create ? ['required', 'string', 'max:30', 'regex:/^[a-z0-9_-]+$/'] : ['sometimes'],
            'nama' => ['required', 'string', 'max:80'], 'deskripsi' => ['nullable', 'string', 'max:500'],
            'harga_bulanan' => ['nullable', 'numeric', 'min:0'],
            'max_users' => $int, 'max_companies' => $int, 'max_tx_month' => $int, 'max_file_mb' => $int, 'masa_aktif_hari' => $int,
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:365'], 'urutan' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'features' => ['nullable', 'array'], 'features.*' => ['string', 'max:60'],
        ], ['kode.regex' => 'Kode paket: huruf kecil, angka, - dan _.']);
    }
}
