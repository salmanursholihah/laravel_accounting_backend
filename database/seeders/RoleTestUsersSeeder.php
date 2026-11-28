<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\Role;
use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use Illuminate\Database\Seeder;

/**
 * Pengguna uji untuk SEMUA role bawaan (Owner, Admin, Akuntan, Kasir, Gudang, Purchasing),
 * semuanya anggota satu perusahaan demo, ditambah satu perusahaan kedua untuk mencoba isolasi data.
 *
 * Jalankan : php artisan db:seed --class=RoleTestUsersSeeder
 * Aman diulang (idempoten). Ditolak di production. Kata sandi semua akun: rahasia123
 *
 *   owner@kasira.test       Owner       (PT Maju Jaya)
 *   admin@kasira.test       Admin       (PT Maju Jaya)
 *   akuntan@kasira.test     Akuntan     (PT Maju Jaya)
 *   kasir@kasira.test       Kasir       (PT Maju Jaya)
 *   gudang@kasira.test      Gudang      (PT Maju Jaya)
 *   purchasing@kasira.test  Purchasing  (PT Maju Jaya)
 *   isolasi@kasira.test     Owner       (PT Uji Isolasi, perusahaan lain)
 *   multi@kasira.test       Kasir di PT Maju Jaya + Akuntan di PT Uji Isolasi (menguji layar pilih perusahaan)
 *
 * Tidak menyentuh data lain dan tidak mengubah RbacSeeder. Daftar role dibaca dari config('rbac.matrix').
 */
class RoleTestUsersSeeder extends Seeder
{
    private const PASSWORD = 'rahasia123';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('RoleTestUsersSeeder tidak boleh dijalankan di production.');

            return;
        }

        $this->call(RbacSeeder::class);  // role bawaan + hak
        $this->call(DemoSeeder::class);  // PT Maju Jaya + budi@contoh.id (Owner)

        $utama = $this->perusahaan('PT Maju Jaya');
        if (! $utama) {
            $this->command?->error('PT Maju Jaya tidak ditemukan. Jalankan DemoSeeder dulu.');

            return;
        }

        // Satu pengguna per role bawaan di perusahaan utama.
        $dibuat = [];
        foreach (array_keys(config('rbac.matrix')) as $role) {
            $user = $this->pengguna(strtolower($role) . '@kasira.test', 'Uji ' . $role);
            $this->anggota($utama, $user, $role);
            $dibuat[] = [$user->email, $role, $utama->nama];
        }

        // Perusahaan kedua (isolasi data) dengan pemiliknya sendiri.
        $pemilik = $this->pengguna('isolasi@kasira.test', 'Uji Isolasi');
        $kedua = $this->perusahaan('PT Uji Isolasi');
        if (! $kedua) {
            $kedua = app(CreateCompany::class)->handle($pemilik, [
                'nama' => 'PT Uji Isolasi',
                'is_pkp' => false,
                'tanggal_mulai_pembukuan' => now()->startOfYear()->toDateString(),
                'template' => 'dagang',
            ]);
        }
        $this->anggota($kedua, $pemilik, 'Owner');
        $dibuat[] = [$pemilik->email, 'Owner', $kedua->nama];

        // Pengguna dengan dua perusahaan dan role berbeda.
        $multi = $this->pengguna('multi@kasira.test', 'Uji Multi Perusahaan');
        $this->anggota($utama, $multi, 'Kasir');
        $this->anggota($kedua, $multi, 'Akuntan');
        $dibuat[] = [$multi->email, 'Kasir', $utama->nama];
        $dibuat[] = [$multi->email, 'Akuntan', $kedua->nama];

        $this->command?->info('Pengguna uji siap. Kata sandi semua akun: ' . self::PASSWORD);
        $this->command?->table(['Email', 'Role', 'Perusahaan'], $dibuat);
    }

    private function pengguna(string $email, string $nama): User
    {
        return User::firstOrCreate(
            ['email' => $email],
            ['name' => $nama, 'password' => self::PASSWORD, 'status' => 'active'],
        );
    }

    private function perusahaan(string $nama): ?Company
    {
        return Company::query()->where('nama', $nama)->first();
    }

    /** Idempoten: bila sudah anggota, role dan status disamakan dengan yang diminta. */
    private function anggota(Company $company, User $user, string $namaRole): void
    {
        $role = Role::query()->whereNull('company_id')->where('nama', $namaRole)->where('is_sistem', true)->firstOrFail();

        $baris = CompanyUser::query()->where('company_id', $company->getKey())->where('user_id', $user->getKey())->first();
        if ($baris) {
            $baris->update(['role_id' => $role->getKey(), 'status' => 'active']);

            return;
        }

        CompanyUser::create([
            'company_id' => $company->getKey(),
            'user_id' => $user->getKey(),
            'role_id' => $role->getKey(),
            'branch_id' => null,
            'status' => 'active',
        ]);
    }
}
