<?php

namespace Tests\Feature\Web\Concerns;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts\AccountService;
use App\Services\FixedAssets\Categories\AssetCategoryService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;

/** Pembantu bersama tes panel Web batch master 2. Kelas tes wajib memakai RefreshDatabase, menyemai RbacSeeder, dan mengisi $this->owner. */
trait PanelTestHelpers
{
    private User $owner;

    private function company(?User $owner = null): Company
    {
        return app(CreateCompany::class)->handle($owner ?? $this->owner, [
            'nama' => 'PT Uji ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01',
        ]);
    }

    private function as(User $u, Company $c): static
    {
        return $this->actingAs($u, 'web')->withSession(['active_company' => $c->public_id]);
    }

    private function in(Company $c, callable $fn): mixed
    {
        return app(CurrentCompany::class)->runAs($c, $fn);
    }

    private function akun(Company $c, string $kode, string $tipe): int
    {
        return (int) $this->in($c, fn () => app(AccountService::class)->create(['kode' => $kode, 'nama' => "Akun {$kode}", 'tipe' => $tipe], $this->owner))->id;
    }

    /** @return array{id:int, aset:int, akm:int, beban:int} Kategori aset lengkap dengan tiga akunnya. */
    private function kategori(Company $c, string $kode = 'KAT-1', ?int $umur = 48, ?User $by = null): array
    {
        $aset = $this->akun($c, "{$kode}-A", 'asset');
        $akm = $this->akun($c, "{$kode}-M", 'asset');
        $beban = $this->akun($c, "{$kode}-B", 'expense');
        $cat = $this->in($c, fn () => app(AssetCategoryService::class)->create([
            'kode' => $kode, 'nama' => "Kategori {$kode}", 'akun_aset_id' => $aset, 'akun_akumulasi_id' => $akm, 'akun_beban_id' => $beban, 'umur_default_bulan' => $umur,
        ], $by ?? $this->owner));

        return ['id' => (int) $cat->id, 'aset' => $aset, 'akm' => $akm, 'beban' => $beban];
    }

    private function roleId(string $nama): int
    {
        return (int) Role::query()->whereNull('company_id')->where('nama', $nama)->value('id');
    }

    /** Pengguna tambahan sebagai anggota perusahaan dengan role bawaan tertentu. */
    private function anggota(Company $c, string $role): User
    {
        $u = User::factory()->create()->fresh();
        CompanyUser::create(['company_id' => $c->id, 'user_id' => $u->id, 'role_id' => $this->roleId($role), 'status' => 'active']);

        return $u;
    }
}
