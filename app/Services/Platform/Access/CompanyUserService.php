<?php

namespace App\Services\Platform\Access;

use App\Exceptions\AccessException;

use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Models\CompanyUser;
use App\Models\Role;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * UC-04 (Pengguna): daftar anggota, undangan, ubah role, aktif/nonaktif.
 * Aturan: tidak bisa mengubah diri sendiri; role Owner hanya diberikan/diubah oleh Owner.
 */
class CompanyUserService
{
    public function __construct(
        private CurrentCompany $current,
        private AccessGroupService $groups,
        private AuditLogger $audit,
    ) {
    }

    public function list(User $actor): array
    {
        $cid = $this->current->id();

        $members = DB::table('company_users as cu')
            ->join('users as u', 'u.id', '=', 'cu.user_id')
            ->join('roles as r', 'r.id', '=', 'cu.role_id')
            ->where('cu.company_id', $cid)
            // Registrasi: pendaftar yang belum disetujui/ditolak tampil di halaman Persetujuan pengguna, bukan di sini.
            ->when(\App\Services\Registrasi\RegistrasiSchema::siap(), fn ($q) => $q->where('cu.persetujuan', 'disetujui'))
            ->orderBy('u.name')
            ->get(['cu.id', 'cu.user_id', 'u.name', 'u.email', 'cu.role_id', 'r.nama as role', 'cu.status', 'u.last_login'])
            ->map(fn ($m) => [
                'id' => $m->id, 'user_id' => $m->user_id, 'name' => $m->name, 'email' => $m->email, 'role_id' => $m->role_id,
                'role' => $m->role, 'status' => $m->status, 'last_login' => $m->last_login,
                'is_me' => (int) $m->user_id === (int) $actor->getKey(),
            ])->all();

        $invitations = DB::table('user_invitations as i')
            ->join('roles as r', 'r.id', '=', 'i.role_id')
            ->where('i.company_id', $cid)->where('i.status', 'pending')->where('i.kedaluwarsa_pada', '>', now())
            ->orderByDesc('i.id')
            ->get(['i.id', 'i.email', 'r.nama as role', 'i.kedaluwarsa_pada'])->all();

        return ['members' => $members, 'invitations' => $invitations];
    }

    /** Token asli hanya dikembalikan di sini (yang disimpan hanya hash-nya). */
    public function invite(string $email, int $roleId, User $actor): array
    {
        $cid = $this->current->id();
        $email = mb_strtolower(trim($email));
        $role = $this->groups->find($roleId);
        $this->assertAssignable($role);

        $already = DB::table('company_users as cu')->join('users as u', 'u.id', '=', 'cu.user_id')
            ->where('cu.company_id', $cid)->where('u.email', $email)->exists();
        if ($already) {
            throw new AccessException('Pengguna sudah menjadi anggota perusahaan ini.');
        }

        app(\App\Services\Platform\Plans\QuotaService::class)->assertCanAddUser($cid); // SA-2: kuota pengguna paket

        $token = Str::random(48);
        $expires = now()->addDays(max(1, (int) config('registrasi.undangan_hari', 3)));

        $id = DB::transaction(function () use ($cid, $email, $role, $token, $expires, $actor) {
            DB::table('user_invitations')->where('company_id', $cid)->where('email', $email)
                ->where('status', 'pending')->update(['status' => 'revoked']);

            $id = DB::table('user_invitations')->insertGetId([
                'company_id' => $cid, 'email' => $email, 'role_id' => $role->getKey(),
                'token_hash' => hash('sha256', $token), 'status' => 'pending',
                'kedaluwarsa_pada' => $expires, 'diundang_oleh' => $actor->getKey(), 'created_at' => now(),
            ]);
            $this->audit->log('user_invitation', $id, 'invite', null, ['email' => $email, 'role' => $role->nama]);

            return $id;
        });

        // SA-13: kirim email undangan (templat dari Super Admin). Gagal kirim tidak menggagalkan undangan; token tetap bisa dibagikan manual.
        $terkirim = app(AccessMailer::class)->invitation(
            $email, (string) DB::table('companies')->where('id', $cid)->value('nama'), (string) $actor->name, (string) $role->nama, $token, $expires,
        );

        return ['id' => $id, 'email' => $email, 'role' => $role->nama, 'token' => $token, 'kedaluwarsa_pada' => $expires->toDateTimeString(), 'email_terkirim' => $terkirim];
    }

    public function revokeInvitation(int $id): void
    {
        $n = DB::table('user_invitations')->where('id', $id)->where('company_id', $this->current->id())
            ->where('status', 'pending')->update(['status' => 'revoked']);
        if ($n === 0) {
            throw new AccessException('Undangan tidak ditemukan.', 404);
        }
        $this->audit->log('user_invitation', $id, 'revoke');
    }

    public function changeRole(int $membershipId, int $roleId, User $actor): void
    {
        $m = $this->membership($membershipId, $actor);
        $new = $this->groups->find($roleId);
        $this->assertAssignable($new);
        $this->assertMayTouch($m);

        DB::transaction(function () use ($m, $new) {
            $oldId = $m->role_id;
            $m->update(['role_id' => $new->getKey()]);
            $this->audit->log('company_user', (int) $m->getKey(), 'update', ['role_id' => $oldId], ['role_id' => $new->getKey()]);
        });
    }

    public function setStatus(int $membershipId, string $status, User $actor): void
    {
        $m = $this->membership($membershipId, $actor);
        $this->assertMayTouch($m);

        // Registrasi: anggota yang menunggu/ditolak hanya bisa diaktifkan lewat halaman Persetujuan pengguna
        // (agar verifikasi email, aturan role, dan audit persetujuan tidak dilewati).
        if ($status === 'active' && \App\Services\Registrasi\RegistrasiSchema::siap()
            && ($m->persetujuan ?? 'disetujui') !== 'disetujui') {
            throw new AccessException('Pengguna ini belum disetujui. Gunakan halaman Persetujuan pengguna.');
        }

        if ($status === 'active' && $m->status !== 'active') {
            app(\App\Services\Platform\Plans\QuotaService::class)->assertCanAddUser((int) $m->company_id); // SA-2
        }

        DB::transaction(function () use ($m, $status) {
            $old = $m->status;
            $m->update(['status' => $status]);
            $this->audit->log('company_user', (int) $m->getKey(), 'update', ['status' => $old], ['status' => $status]);
        });
    }

    /** Dipanggil user yang sudah login (tanpa konteks perusahaan). Email harus sama dengan email undangan. */
    public function accept(string $token, User $user): array
    {
        return DB::transaction(function () use ($token, $user) {
            $inv = DB::table('user_invitations')->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();

            if (! $inv || $inv->status !== 'pending') {
                throw new AccessException('Undangan tidak valid.', 404);
            }
            if (now()->gt($inv->kedaluwarsa_pada)) {
                throw new AccessException('Undangan sudah kedaluwarsa. Minta undangan baru.');
            }
            if ($user->is_admin_platform) { // SA-1
                throw new AccessException('Akun Super Admin tidak boleh menjadi anggota perusahaan.', 403);
            }
            if (mb_strtolower($user->email) !== mb_strtolower($inv->email)) {
                throw new AccessException('Undangan ini ditujukan untuk email lain.', 403);
            }
            // Owner tunggal: undangan lama ber-role Owner tidak bisa dipakai lagi.
            if ($this->isOwnerRole(Role::find($inv->role_id))) {
                throw new AccessException('Undangan ini tidak berlaku lagi. Minta undangan baru kepada pengelola perusahaan.', 403);
            }

            $company = DB::table('companies')->where('id', $inv->company_id)->where('status', 'active')->first(['public_id', 'nama']);
            if (! $company) {
                throw new AccessException('Perusahaan tidak aktif.', 404);
            }
            // SA-2: undangan ini sendiri sudah terhitung sebagai slot, jadi cek tanpanya
            app(\App\Services\Platform\Plans\QuotaService::class)->assertCanAddUser((int) $inv->company_id, 1);
            if (CompanyUser::query()->where('company_id', $inv->company_id)->where('user_id', $user->getKey())->exists()) {
                throw new AccessException('Anda sudah menjadi anggota perusahaan ini.');
            }

            $m = CompanyUser::create([
                'company_id' => $inv->company_id, 'user_id' => $user->getKey(),
                'role_id' => $inv->role_id, 'branch_id' => null, 'status' => 'active',
            ]);
            DB::table('user_invitations')->where('id', $inv->id)->update(['status' => 'accepted']);
            $this->audit->log('company_user', (int) $m->getKey(), 'accept_invitation', null,
                ['role_id' => $inv->role_id], null, (int) $inv->company_id, (int) $user->getKey());

            return ['public_id' => $company->public_id, 'nama' => $company->nama];
        });
    }

    private function membership(int $id, User $actor): CompanyUser
    {
        $m = CompanyUser::query()->where('company_id', $this->current->id())->where('id', $id)->firstOrFail();
        if ((int) $m->user_id === (int) $actor->getKey()) {
            throw new AccessException('Anda tidak bisa mengubah akun Anda sendiri.');
        }

        return $m;
    }

    private function isOwnerRole(?Role $r): bool
    {
        return $r !== null && $r->is_sistem && $r->nama === 'Owner';
    }

    private function actorIsOwner(): bool
    {
        return $this->isOwnerRole($this->current->membership()?->role);
    }

    /** Role sistem yang hanya boleh diberikan/diubah oleh Owner (config registrasi.role_khusus_owner, mis. Admin). */
    private function isOwnerOnlyRole(?Role $r): bool
    {
        return $r !== null && $r->is_sistem && in_array($r->nama, (array) config('registrasi.role_khusus_owner', ['Admin']), true);
    }

    /**
     * Owner tunggal: role Owner tidak pernah bisa diberikan lewat undangan, ubah role, maupun persetujuan;
     * Owner hanya terbentuk saat perusahaan dibuat. Role khusus (Admin) hanya boleh diberikan oleh Owner.
     * Publik agar alur persetujuan registrasi memakai aturan yang sama.
     */
    public function assertAssignable(Role $role): void
    {
        if ($this->isOwnerRole($role)) {
            throw new AccessException('Role Owner tidak bisa diberikan. Owner hanya satu dan dibuat saat perusahaan didaftarkan.', 403);
        }
        if ($this->isOwnerOnlyRole($role) && ! $this->actorIsOwner()) {
            throw new AccessException('Hanya Owner yang dapat memberikan role ' . $role->nama . '.', 403);
        }
    }

    private function assertMayTouch(CompanyUser $m): void
    {
        $role = Role::find($m->role_id);
        if ($this->isOwnerRole($role) && ! $this->actorIsOwner()) {
            throw new AccessException('Hanya Owner yang dapat mengubah akun Owner.', 403);
        }
        if ($this->isOwnerOnlyRole($role) && ! $this->actorIsOwner()) {
            throw new AccessException('Hanya Owner yang dapat mengubah akun ' . $role->nama . '.', 403);
        }
    }
}
