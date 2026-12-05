<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use App\Services\Platform\Plans\PlanResolver;
use App\Services\Platform\Plans\QuotaService;
use App\Services\SuperAdmin\CompanyAdminService;
use App\Services\SuperAdmin\DashboardMetrics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CompanyController extends SaController
{
    public function index(Request $request): View
    {
        $q = Company::query()->orderByDesc('id');
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('nama', 'like', "%{$s}%")->orWhere('npwp', 'like', "%{$s}%"));
        }
        if (in_array($st = $request->query('status'), ['active', 'suspended', 'closed'], true)) {
            $q->where('status', $st);
        }
        if (($pkp = $request->query('pkp')) !== null && $pkp !== '') {
            $q->where('is_pkp', (bool) $pkp);
        }

        return view('superadmin.companies.index', ['rows' => $q->paginate(25)->withQueryString()]);
    }

    public function show(string $publicId, DashboardMetrics $metrics, PlanResolver $plans, QuotaService $quota): View
    {
        $c = Company::query()->where('public_id', $publicId)->firstOrFail();
        $members = CompanyUser::query()->where('company_id', $c->getKey())->with(['user:id,public_id,name,email,status', 'role:id,nama'])->get();

        return view('superadmin.companies.show', [
            'c' => $c, 'members' => $members, 'agg' => $metrics->companyAggregate($c),
            'owners' => $members->filter(fn ($m) => $m->role?->nama === 'Owner' && $m->status === 'active'),
            'sub' => $plans->for((int) $c->getKey()),
            'usage' => ['pengguna' => $quota->usersUsed((int) $c->getKey()), 'transaksi' => $quota->txUsed((int) $c->getKey())],
            'history' => DB::table('company_subscriptions as s')->join('platform_plans as p', 'p.id', '=', 's.plan_id')->where('s.company_id', $c->getKey())->orderByDesc('s.id')->limit(30)->get(['s.*', 'p.nama as plan_nama']),
            'plansAll' => DB::table('platform_plans')->orderBy('urutan')->get(),
            'flagsAll' => DB::table('platform_feature_flags')->orderBy('id')->get(),
            'overrides' => DB::table('platform_company_feature_overrides')->where('company_id', $c->getKey())->get()->keyBy('flag_kode'),
            'notes' => DB::table('platform_company_notes')->where('company_id', $c->getKey())->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function suspend(Request $r, string $publicId, CompanyAdminService $s): RedirectResponse
    {
        return $this->act(fn () => $s->suspend($r->user(), $this->find($publicId), $this->reason($r)), 'Perusahaan ditangguhkan.');
    }

    public function activate(Request $r, string $publicId, CompanyAdminService $s): RedirectResponse
    {
        return $this->act(fn () => $s->activate($r->user(), $this->find($publicId), $this->reason($r)), 'Perusahaan diaktifkan kembali.');
    }

    public function close(Request $r, string $publicId, CompanyAdminService $s): RedirectResponse
    {
        return $this->act(fn () => $s->close($r->user(), $this->find($publicId), $this->reason($r)), 'Perusahaan ditutup.');
    }

    public function changeOwner(Request $r, string $publicId, CompanyAdminService $s): RedirectResponse
    {
        $reason = $this->reason($r);
        $uid = (string) $r->validate(['pemilik_baru' => ['required', 'string']])['pemilik_baru'];

        return $this->act(fn () => $s->changeOwner($r->user(), $this->find($publicId), User::query()->where('public_id', $uid)->firstOrFail(), $reason), 'Pemilik diganti.');
    }

    public function note(Request $r, string $publicId, CompanyAdminService $s): RedirectResponse
    {
        $d = $r->validate(['catatan' => ['required', 'string', 'max:2000']]);

        return $this->act(fn () => $s->addNote($r->user(), $this->find($publicId), $d['catatan']), 'Catatan disimpan.');
    }

    private function find(string $publicId): Company
    {
        return Company::query()->where('public_id', $publicId)->firstOrFail();
    }
}
