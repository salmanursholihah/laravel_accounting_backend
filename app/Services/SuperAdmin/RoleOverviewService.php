<?php

namespace App\Services\SuperAdmin;

use App\Services\Platform\Templates\RbacTemplate;
use Illuminate\Support\Facades\DB;

/**
 * SA-6: gambaran role tenant untuk Super Admin. HANYA metadata (nama role, izin, jumlah). Tidak ada nama atau email pengguna,
 * tidak ada data keuangan. Sumber: config('rbac') dan tabel roles / role_permissions / company_users.
 */
class RoleOverviewService
{
    public const LEVEL = ['F' => 'Penuh', 'C' => 'Kelola', 'V' => 'Lihat'];

    /** @return list<string> nama role bawaan sesuai config rbac. */
    public function roleNames(): array
    {
        return array_keys((array) config('rbac.matrix', []));
    }

    public function isSystemRole(string $nama): bool
    {
        return in_array($nama, $this->roleNames(), true);
    }

    public static function label(string $kode): string
    {
        return ucfirst(str_replace('_', ' ', $kode));
    }

    /** Level akses role pada satu fitur: F | C | V | null. */
    public function levelFor(string $role, string $module, string $fitur): ?string
    {
        $m = app(RbacTemplate::class)->effectiveConfig()['matrix'][$role] ?? []; // SA-8: config + override Super Admin
        $spec = $m[$module] ?? ($m['*'] ?? null);
        if ($spec === null) {
            return null;
        }

        return is_array($spec) ? ($spec[$fitur] ?? null) : $spec;
    }

    /** Jumlah keanggotaan aktif per nama role bawaan, plus 'kustom' (role buatan perusahaan). Pengguna Super Admin tidak dihitung. */
    public function usersPerRole(): array
    {
        $rows = DB::table('company_users as cu')
            ->join('roles as r', 'r.id', '=', 'cu.role_id')
            ->join('users as u', 'u.id', '=', 'cu.user_id')
            ->where('cu.status', 'active')->where('u.is_admin_platform', false)
            ->selectRaw('r.nama as nama, r.is_sistem as is_sistem, COUNT(*) as c')
            ->groupBy('r.nama', 'r.is_sistem')->get();

        $out = array_fill_keys($this->roleNames(), 0);
        $out['kustom'] = 0;
        foreach ($rows as $r) {
            if ($r->is_sistem && array_key_exists($r->nama, $out)) {
                $out[$r->nama] += (int) $r->c;
            } else {
                $out['kustom'] += (int) $r->c;
            }
        }

        return $out;
    }

    /** Jumlah perusahaan yang punya role kustom (angka saja). */
    public function companiesWithCustomRole(): int
    {
        return (int) DB::table('roles')->whereNotNull('company_id')->distinct()->count('company_id');
    }

    /** @return list<array{nama:string, izin:int, pengguna:int}> */
    public function roles(): array
    {
        $users = $this->usersPerRole();
        $ids = DB::table('roles')->whereNull('company_id')->pluck('id', 'nama');
        $counts = DB::table('role_permissions')->selectRaw('role_id, COUNT(*) c')->groupBy('role_id')->pluck('c', 'role_id');

        return array_map(fn (string $n) => [
            'nama' => $n,
            'izin' => (int) ($counts[$ids[$n] ?? 0] ?? 0),
            'pengguna' => $users[$n] ?? 0,
        ], $this->roleNames());
    }

    /** Matriks ringkas: modul => [role => ['n' => fitur yang boleh, 'total' => jumlah fitur modul]]. */
    public function matrix(): array
    {
        $out = [];
        foreach ((array) config('rbac.modules') as $module => $fiturs) {
            foreach ($this->roleNames() as $role) {
                $n = 0;
                foreach ($fiturs as $f) {
                    $n += $this->levelFor($role, $module, $f) !== null ? 1 : 0;
                }
                $out[$module][$role] = ['n' => $n, 'total' => count($fiturs)];
            }
        }

        return $out;
    }

    /** Rincian izin satu role bawaan, atau null bila bukan role bawaan. */
    public function detail(string $nama): ?array
    {
        if (! $this->isSystemRole($nama)) {
            return null;
        }
        $modules = [];
        foreach ((array) config('rbac.modules') as $module => $fiturs) {
            foreach ($fiturs as $f) {
                if ($lv = $this->levelFor($nama, $module, $f)) {
                    $modules[$module][] = ['fitur' => $f, 'level' => $lv];
                }
            }
        }
        $eff = app(RbacTemplate::class)->effectiveConfig();
        $khusus = $eff['khusus_role'][$nama] ?? [];
        $hak = $khusus === '*'
            ? array_map(fn ($k) => ['kode' => $k, 'batas' => null], (array) config('rbac.khusus'))
            : array_map(fn ($k, $v) => ['kode' => $k, 'batas' => $v], array_keys((array) $khusus), array_values((array) $khusus));

        return [
            'nama' => $nama, 'modules' => $modules, 'khusus' => $hak,
            'hanya_miliknya' => in_array($nama, (array) $eff['post_hanya_miliknya'], true),
            'pengguna' => $this->usersPerRole()[$nama] ?? 0,
        ];
    }

    /** Komposisi untuk dashboard: paket, 2FA, perusahaan tanpa Owner aktif. Semua angka agregat. */
    public function composition(): array
    {
        $aktif = (int) DB::table('companies')->where('status', 'active')->count();
        $paket = DB::table('company_subscriptions as cs')
            ->join('platform_plans as p', 'p.id', '=', 'cs.plan_id')
            ->join('companies as c', 'c.id', '=', 'cs.company_id')
            ->where('cs.is_current', true)->where('c.status', 'active')
            ->selectRaw('p.nama as nama, COUNT(*) as c')->groupBy('p.id', 'p.nama')->orderBy('p.id')->get()
            ->map(fn ($r) => ['nama' => $r->nama, 'jumlah' => (int) $r->c])->all();
        $tanpaPaket = max(0, $aktif - array_sum(array_column($paket, 'jumlah')));

        $pengguna = DB::table('users')->where('is_admin_platform', false);
        $total = (int) (clone $pengguna)->count();
        $dua = (int) (clone $pengguna)->whereNotNull('two_factor_confirmed_at')->count();

        $tanpaOwnerQ = DB::table('companies as c')->where('c.status', 'active')->whereNotExists(function ($q) {
            $q->select(DB::raw(1))->from('company_users as cu')->join('roles as r', 'r.id', '=', 'cu.role_id')
                ->whereColumn('cu.company_id', 'c.id')->where('cu.status', 'active')->where('r.nama', 'Owner');
        });

        return [
            'per_role' => $this->usersPerRole(),
            'per_paket' => $paket, 'tanpa_paket' => $tanpaPaket,
            'dua_fa' => ['aktif' => $dua, 'total' => $total, 'persen' => $total > 0 ? (int) round($dua * 100 / $total) : null],
            'tanpa_owner' => (int) (clone $tanpaOwnerQ)->count(),
            'tanpa_owner_contoh' => (clone $tanpaOwnerQ)->orderBy('c.id')->limit(5)->get(['c.public_id', 'c.nama']),
        ];
    }
}
