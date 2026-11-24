<?php

namespace Database\Seeders;

use App\Models\Platform\Company;
use App\Models\Stock\Brand;
use App\Models\Stock\Item;
use App\Models\Stock\Unit;
use App\Models\Stock\Warehouse;
use App\Models\Sales\Customer;
use App\Models\Purchasing\Supplier;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TestDataSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach (['PT Alpha Test', 'PT Beta Test'] as $i => $nama) {
                $company = $this->makeCompany($nama, "owner{$i}@test.local");
                $this->seedMasters($company);
            }
        });
    }

private function makeCompany(string $nama, string $email): Company
{
    // CEK: kolom tabel users (name/nama, email, password)
    $owner = \App\Models\User::forceCreate([
        'name'     => 'Owner ' . $nama,
        'email'    => $email,
        'password' => Hash::make('password'),
    ]);

    // CEK: key lain di $data yang diwajibkan CreateCompany (npwp, pkp, tax mode, dst.)
    return app(CreateCompany::class)->handle($owner, [
        'nama' => $nama,
    ]);
}
    private function seedMasters(Company $company): void
    {
        // Set konteks tenant supaya CompanyScope / BelongsToCompany terisi otomatis
        app(CurrentCompany::class)->set($company); // CEK: nama method

        $unit = Unit::forceCreate(['company_id' => $company->id, 'name' => 'Pcs']);          // CEK kolom
        $brand = Brand::forceCreate(['company_id' => $company->id, 'name' => 'Generic']);    // CEK kolom

        $gudang = [];
        foreach (['Gudang Utama', 'Gudang Cabang'] as $g) {
            $gudang[] = Warehouse::forceCreate(['company_id' => $company->id, 'name' => $g]); // CEK kolom
        }

        foreach (range(1, 5) as $n) {
            Item::forceCreate([
                'company_id' => $company->id,
                'name'       => "Barang {$n}",
                'unit_id'    => $unit->id,
                'brand_id'   => $brand->id,
                // CEK: kode/sku, harga_jual, harga_beli, tipe (barang/jasa), akun persediaan
            ]);
        }

        Customer::forceCreate(['company_id' => $company->id, 'name' => 'Pelanggan Uji']); // CEK kolom
        Supplier::forceCreate(['company_id' => $company->id, 'name' => 'Pemasok Uji']);   // CEK kolom
    }
}
