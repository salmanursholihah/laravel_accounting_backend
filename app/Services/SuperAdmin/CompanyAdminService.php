<?php

namespace App\Services\SuperAdmin;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\PlatformAuditLog;
use App\Models\Role;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Aksi Super Admin atas perusahaan. Hanya menyentuh status/keanggotaan, tidak pernah data keuangan. */
class CompanyAdminService
{
    public function suspend(User $actor, Company $c, string $reason): void
    {
        $this->transition($actor, $c, 'company.suspend', ['active'], 'suspended', $reason);
    }

    public function activate(User $actor, Company $c, string $reason): void
    {
        $this->transition($actor, $c, 'company.activate', ['suspended'], 'active', $reason);
    }

    public function close(User $actor, Company $c, string $reason): void
    {
        $this->transition($actor, $c, 'company.close', ['active', 'suspended'], 'closed', $reason);
    }

    public function changeOwner(User $actor, Company $c, User $newOwner, string $reason): void
    {
        DB::transaction(function () use ($actor, $c, $newOwner, $reason) {
            $owner = Role::query()->whereNull('company_id')->where('nama', 'Owner')->where('is_sistem', true)->firstOrFail();
            $admin = Role::query()->whereNull('company_id')->where('nama', 'Admin')->where('is_sistem', true)->firstOrFail();

            $members = CompanyUser::query()->where('company_id', $c->getKey())->lockForUpdate()->get();
            $target = $members->first(fn ($m) => (int) $m->user_id === (int) $newOwner->getKey() && $m->status === 'active');
            if (! $target) {
                throw new DomainException('Pemilik baru harus anggota aktif perusahaan ini.');
            }
            if ((int) $target->role_id === (int) $owner->getKey()) {
                throw new DomainException('Pengguna ini sudah menjadi pemilik.');
            }
            $old = $members->where('role_id', $owner->getKey())->where('status', 'active');
            $oldIds = $old->pluck('user_id')->all();
            if ($old->isNotEmpty()) {
                CompanyUser::query()->whereIn('id', $old->pluck('id'))->update(['role_id' => $admin->getKey(), 'updated_at' => now()]);
            }
            CompanyUser::query()->whereKey($target->getKey())->update(['role_id' => $owner->getKey(), 'updated_at' => now()]);

            PlatformAuditLog::record($actor, 'company.change_owner', 'company', (int) $c->getKey(), $c->nama, $reason,
                ['pemilik_lama_user_id' => $oldIds, 'pemilik_baru_user_id' => (int) $newOwner->getKey()]);
        });
    }

    public function addNote(User $actor, Company $c, string $note): void
    {
        DB::table('platform_company_notes')->insert(['company_id' => $c->getKey(), 'author_id' => $actor->getKey(), 'catatan' => $note, 'created_at' => now()]);
        PlatformAuditLog::record($actor, 'company.note', 'company', (int) $c->getKey(), $c->nama, null);
    }

    private function transition(User $actor, Company $c, string $aksi, array $from, string $to, string $reason): void
    {
        DB::transaction(function () use ($actor, $c, $aksi, $from, $to, $reason) {
            $fresh = Company::query()->whereKey($c->getKey())->lockForUpdate()->firstOrFail();
            if (! in_array($fresh->status, $from, true)) {
                throw new DomainException("Status perusahaan saat ini ({$fresh->status}) tidak bisa diubah ke {$to}.");
            }
            $before = $fresh->status;
            $fresh->forceFill(['status' => $to, 'status_reason' => $reason, 'status_changed_at' => now(), 'status_changed_by' => $actor->getKey()])->save();
            PlatformAuditLog::record($actor, $aksi, 'company', (int) $fresh->getKey(), $fresh->nama, $reason, ['dari' => $before, 'ke' => $to]);
        });
    }
}
