<?php

namespace App\Services\Platform\Tenancy;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use Closure;

/**
 * Konteks perusahaan aktif untuk satu request / satu job.
 * Dipasang oleh middleware SetCurrentCompany (dari keanggotaan, bukan dari input mentah klien)
 * atau lewat runAs() untuk job dan proses sistem.
 */
final class CurrentCompany
{
    private ?Company $company = null;
    private ?CompanyUser $membership = null;

    public function set(Company $company, ?CompanyUser $membership = null): void
    {
        $this->company = $company;
        $this->membership = $membership;
    }

    public function clear(): void
    {
        $this->company = null;
        $this->membership = null;
    }

    public function has(): bool
    {
        return $this->company !== null;
    }

    public function company(): Company
    {
        return $this->company ?? throw new NoCompanyContext();
    }

    public function id(): int
    {
        return (int) $this->company()->getKey();
    }

    public function idOrNull(): ?int
    {
        return $this->company?->getKey();
    }

    public function membership(): ?CompanyUser
    {
        return $this->membership;
    }

    /**
     * Jalankan callback dalam konteks perusahaan tertentu, lalu kembalikan konteks sebelumnya.
     *
     * Tanpa $actingAs konteks berjalan TANPA keanggotaan: pengecekan hak (PermissionChecker) menolak semuanya, itu disengaja
     * untuk job/seeder yang tidak boleh memposting dokumen. Proses sistem yang bertindak atas nama seorang pengguna
     * (mis. webhook pembayaran atas nama pembuat link) mengirim $actingAs: keanggotaan AKTIF pengguna itu di perusahaan
     * ini dipasang, sehingga hak dan "hanya miliknya" tetap berlaku sebagaimana role pengguna tersebut. Bila pengguna
     * tidak punya keanggotaan aktif, konteks tetap tanpa keanggotaan (posting ditolak, tidak diam-diam diizinkan).
     */
    public function runAs(Company $company, Closure $callback, ?User $actingAs = null): mixed
    {
        $previousCompany = $this->company;
        $previousMembership = $this->membership;

        $membership = $actingAs
            ? CompanyUser::query()
                ->where('company_id', $company->getKey())
                ->where('user_id', $actingAs->getKey())
                ->where('status', 'active')
                ->first()
            : null;
        $this->set($company, $membership);

        try {
            return $callback();
        } finally {
            $this->company = $previousCompany;
            $this->membership = $previousMembership;
        }
    }
}
