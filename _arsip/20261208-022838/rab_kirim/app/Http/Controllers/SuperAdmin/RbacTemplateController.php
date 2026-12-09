<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\Platform\Templates\RbacTemplate;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** SA-8: hak akses role bawaan (data) dan peta akun sistem (baca saja). Perubahan role berlaku LANGSUNG untuk semua perusahaan. */
class RbacTemplateController extends SaController
{
    public function index(RbacTemplate $t): View
    {
        $rows = [];
        foreach (array_keys((array) config('rbac.matrix')) as $role) {
            $lv = $t->levels($role);
            $rows[] = ['nama' => $role, 'edit' => in_array($role, $t->editableRoles(), true), 'kustom' => $t->isCustom($role), 'fitur' => count(array_filter($lv)), 'khusus' => $role === 'Owner' ? count((array) config('rbac.khusus')) : count($t->khusus($role)), 'impact' => $t->impact($role)];
        }

        return view('superadmin.rbac.index', ['rows' => $rows, 'versi' => (int) DB::table('platform_templates')->where('kunci', RbacTemplate::KEY)->value('versi')]);
    }

    public function edit(string $role, RbacTemplate $t): View
    {
        abort_unless(in_array($role, $t->editableRoles(), true), 404);

        return view('superadmin.rbac.edit', [
            'role' => $role, 'levels' => $t->levels($role), 'khusus' => $t->khusus($role), 'own' => $t->ownOnly($role), 'kustom' => $t->isCustom($role),
            'modules' => config('rbac.modules'), 'katalogKhusus' => config('rbac.khusus'), 'impact' => $t->impact($role),
            'revisi' => DB::table('platform_template_revisions')->where('kunci', RbacTemplate::KEY)->orderByDesc('id')->limit(15)->get(),
        ]);
    }

    public function update(Request $r, string $role, RbacTemplate $t): RedirectResponse
    {
        abort_unless(in_array($role, $t->editableRoles(), true), 404);
        $r->validate(['levels' => ['nullable', 'array'], 'levels.*' => ['nullable', 'string', 'max:1'], 'khusus' => ['nullable', 'array'], 'batas' => ['nullable', 'array']]);
        $reason = $this->reason($r);
        $khusus = [];
        foreach (array_keys(array_filter((array) $r->input('khusus', []))) as $aksi) {
            $khusus[$aksi] = $r->input("batas.$aksi");
        }

        try {
            $res = $t->save($r->user(), $role, (array) $r->input('levels', []), $khusus, $r->boolean('own'), $reason);
        } catch (DomainException $e) {
            return back()->withErrors(['form' => $e->getMessage()])->withInput();
        }

        return back()->with('success', "Hak role {$role} disimpan (versi {$res['versi']}): +{$res['ditambah']} / -{$res['dicabut']} izin. Berlaku langsung untuk semua perusahaan.");
    }

    public function reset(Request $r, string $role, RbacTemplate $t): RedirectResponse
    {
        abort_unless(in_array($role, $t->editableRoles(), true), 404);
        $reason = $this->reason($r);

        return $this->act(fn () => $t->reset($r->user(), $role, $reason), "Role {$role} dikembalikan ke bawaan config. Berlaku langsung untuk semua perusahaan.");
    }

    /** Peta akun sistem: baca saja. Kuncinya dipakai aturan posting jurnal di kode, jadi bukan data yang aman diubah dari sini. */
    public function systemAccounts(): View
    {
        $dipetakan = DB::table('system_accounts')->selectRaw('kunci_akun, COUNT(DISTINCT company_id) as n')->groupBy('kunci_akun')->pluck('n', 'kunci_akun');

        return view('superadmin.rbac.system-accounts', ['akun' => (array) config('system_accounts'), 'dipetakan' => $dipetakan, 'perusahaan' => (int) DB::table('companies')->where('status', 'active')->count()]);
    }
}
