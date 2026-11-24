<?php

namespace App\Services\Platform\Access;

use App\Exceptions\AccessException;

use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Models\Platform\Permission;
use App\Models\Platform\Role;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * UC-05 (Akses Grup). Role bawaan (company_id NULL, is_sistem) hanya bisa diduplikat.
 * Aturan keamanan: hak 'khusus' hanya boleh diberikan oleh yang memilikinya sendiri
 * (Admin tidak bisa membuat role berhak buka_kunci_periode / hapus_perusahaan).
 */
class AccessGroupService
{
    public function __construct(
        private CurrentCompany $current,
        private PermissionChecker $checker,
        private AuditLogger $audit,
    ) {
    }

    private function visible()
    {
        $cid = $this->current->id();

        return Role::query()->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $cid));
    }

    public function find(int $id): Role
    {
        return $this->visible()->where('id', $id)->firstOrFail();
    }

    public function present(Role $r): array
    {
        return ['id' => $r->id, 'nama' => $r->nama, 'is_sistem' => (bool) $r->is_sistem];
    }

    public function list(): array
    {
        $roles = $this->visible()->orderByDesc('is_sistem')->orderBy('id')->get();
        $ids = $roles->pluck('id');
        $grants = DB::table('role_permissions')->whereIn('role_id', $ids)
            ->selectRaw('role_id, COUNT(*) c')->groupBy('role_id')->pluck('c', 'role_id');
        $members = DB::table('company_users')->where('company_id', $this->current->id())
            ->selectRaw('role_id, COUNT(*) c')->groupBy('role_id')->pluck('c', 'role_id');

        return $roles->map(fn (Role $r) => $this->present($r) + [
            'jumlah_hak' => (int) ($grants[$r->id] ?? 0),
            'jumlah_pengguna' => (int) ($members[$r->id] ?? 0),
        ])->all();
    }

    public function detail(Role $role): array
    {
        return [
            'role' => $this->present($role),
            'grants' => $this->grantsOf($role),
            'catalog' => $this->catalog(),
        ];
    }

    /** Katalog untuk matriks Akses Grup: modul -> fitur -> aksi, plus hak khusus. */
    public function catalog(): array
    {
        $byFitur = Permission::query()->orderBy('id')->get()->groupBy('fitur')
            ->map(fn ($rows) => $rows->pluck('aksi')->values()->all())->all();

        $modules = [];
        foreach (config('rbac.modules') as $kode => $fiturs) {
            $modules[] = ['kode' => $kode, 'fitur' => array_map(
                fn ($f) => ['fitur' => $f, 'aksi' => $byFitur[$f] ?? []],
                $fiturs
            )];
        }

        return ['modules' => $modules, 'khusus' => $byFitur['khusus'] ?? []];
    }

    public function grantsOf(Role $role): array
    {
        return DB::table('role_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $role->getKey())
            ->orderBy('p.id')
            ->get(['p.fitur', 'p.aksi', 'rp.hanya_miliknya', 'rp.nilai_batas'])
            ->map(fn ($g) => [
                'fitur' => $g->fitur,
                'aksi' => $g->aksi,
                'hanya_miliknya' => (bool) $g->hanya_miliknya,
                'nilai_batas' => $g->nilai_batas !== null ? (string) $g->nilai_batas : null,
            ])->all();
    }

    public function create(array $data, User $actor): Role
    {
        $nama = trim($data['nama']);
        $this->assertNameFree($nama, null);

        $grants = $data['grants'] ?? $this->grantsOf($this->find((int) $data['copy_from']));
        $sync = $this->resolve($grants, $actor);

        $role = DB::transaction(function () use ($nama, $sync) {
            $role = Role::create(['company_id' => $this->current->id(), 'nama' => $nama, 'is_sistem' => false]);
            $role->permissions()->sync($sync);
            $this->audit->log('role', (int) $role->getKey(), 'create', null, ['nama' => $nama, 'jumlah_hak' => count($sync)]);

            return $role;
        });
        $this->checker->flush();

        return $role;
    }

    public function update(Role $role, array $data, User $actor): Role
    {
        $this->assertCustom($role);
        $before = ['nama' => $role->nama, 'hak' => $this->keysOf($role)];

        $nama = isset($data['nama']) ? trim($data['nama']) : $role->nama;
        if ($nama !== $role->nama) {
            $this->assertNameFree($nama, (int) $role->getKey());
        }
        $sync = array_key_exists('grants', $data) ? $this->resolve($data['grants'], $actor) : null;

        DB::transaction(function () use ($role, $nama, $sync, $before) {
            $role->update(['nama' => $nama]);
            if ($sync !== null) {
                $role->permissions()->sync($sync);
            }
            $this->audit->log('role', (int) $role->getKey(), 'update', $before, ['nama' => $nama, 'hak' => $this->keysOf($role)]);
        });
        $this->checker->flush();

        return $role->fresh();
    }

    public function delete(Role $role): void
    {
        $this->assertCustom($role);

        if (DB::table('company_users')->where('role_id', $role->getKey())->exists()) {
            throw new AccessException('Role masih dipakai pengguna. Pindahkan penggunanya dulu.');
        }
        if (DB::table('user_invitations')->where('role_id', $role->getKey())->exists()) {
            throw new AccessException('Role masih dirujuk undangan pengguna.');
        }

        DB::transaction(function () use ($role) {
            $before = ['nama' => $role->nama, 'hak' => $this->keysOf($role)];
            $role->permissions()->detach();
            $role->delete();
            $this->audit->log('role', (int) $role->getKey(), 'delete', $before, null);
        });
    }

    private function assertCustom(Role $role): void
    {
        if ($role->is_sistem || $role->company_id === null) {
            throw new AccessException('Role bawaan tidak bisa diubah atau dihapus. Gunakan Duplikat.', 403);
        }
    }

    private function assertNameFree(string $nama, ?int $ignoreId): void
    {
        if ($nama === '') {
            throw new AccessException('Nama role wajib diisi.');
        }
        $exists = $this->visible()->where('nama', $nama)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
        if ($exists) {
            throw new AccessException("Nama role '{$nama}' sudah dipakai.");
        }
    }

    /** @return array<int, array{hanya_miliknya: bool, nilai_batas: mixed}> permission_id => pivot */
    private function resolve(array $grants, User $actor): array
    {
        $catalog = Permission::query()->get()->keyBy(fn ($p) => $p->fitur . ':' . $p->aksi);
        $out = [];

        foreach ($grants as $g) {
            $key = $g['fitur'] . ':' . $g['aksi'];
            $perm = $catalog[$key] ?? throw new AccessException("Hak '{$key}' tidak dikenal.");

            if ($g['fitur'] === 'khusus' && ! $this->checker->grant($actor, 'khusus', $g['aksi'])) {
                throw new AccessException("Anda tidak bisa memberikan hak khusus yang tidak Anda miliki: {$g['aksi']}.", 403);
            }

            $out[$perm->id] = [
                'hanya_miliknya' => (bool) ($g['hanya_miliknya'] ?? false),
                'nilai_batas' => $g['nilai_batas'] ?? null,
            ];
        }

        return $out;
    }

    private function keysOf(Role $role): array
    {
        return array_map(fn ($g) => $g['fitur'] . ':' . $g['aksi'], $this->grantsOf($role));
    }
}
