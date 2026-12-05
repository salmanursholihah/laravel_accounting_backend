<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Unit;
use App\Models\Brand;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\ChartOfAccounts\SystemAccountService;
use App\Services\Accounting\Ledger\OpeningBalanceService;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Purchasing\Suppliers\SupplierService;
use App\Services\Sales\Customers\CustomerService;
use App\Services\Stock\Masters\StockMasterService;
use App\Services\Stock\OpeningStock\OpeningStockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data demo manufaktur untuk PT Maju Jaya: satuan, merek, kategori, gudang, bahan baku, barang jadi,
 * pelanggan, pemasok, dan saldo awal stok (diposting) sehingga Pekerjaan Pesanan bernilai > 0 saat diposting.
 *
 * Jalankan: php artisan db:seed --class=ManufacturingDemoSeeder
 * Idempoten (cek per kode). Ditolak di production. Perusahaan lain: ubah NAMA_PERUSAHAAN.
 */
class ManufacturingDemoSeeder extends Seeder
{
    private const NAMA_PERUSAHAAN = 'PT Maju Jaya';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('ManufacturingDemoSeeder tidak boleh dijalankan di production.');

            return;
        }

        $this->call(BackfillSystemAccountsSeeder::class); // pastikan akun default (WIP, barang jadi, dst.) ada

        $company = Company::query()->where('nama', self::NAMA_PERUSAHAAN)->first();
        if (! $company) {
            $this->command?->error(self::NAMA_PERUSAHAAN . ' tidak ditemukan. Jalankan DemoSeeder dulu.');

            return;
        }

        $userId = CompanyUser::query()->where('company_id', $company->getKey())->orderBy('id')->value('user_id');
        $user = User::query()->findOrFail($userId);

        app(CurrentCompany::class)->runAs($company, fn () => $this->isi($company, $user));
    }

    private function isi(Company $company, User $user): void
    {
        $m = app(StockMasterService::class);
        $sys = app(SystemAccountService::class);

        $ada = fn (string $model, string $kode) => $model::query()->where('kode', $kode)->first();
        $buat = function (string $res, string $model, array $d) use ($m, $ada, $user) {
            return $ada($model, $d['kode']) ?? $m->create($res, $d, $user);
        };

        $pcs = $buat('units', Unit::class, ['kode' => 'PCS', 'nama' => 'Pcs']);
        $kg = $buat('units', Unit::class, ['kode' => 'KG', 'nama' => 'Kilogram']);
        $brand = $buat('brands', Brand::class, ['kode' => 'GEN', 'nama' => 'Generik']);

        $bb = $buat('item-categories', ItemCategory::class, [
            'kode' => 'BB', 'nama' => 'Bahan Baku', 'akun_persediaan_id' => (int) $sys->resolve('persediaan')->getKey(),
        ]);
        $bj = $buat('item-categories', ItemCategory::class, [
            'kode' => 'BJ', 'nama' => 'Barang Jadi', 'akun_persediaan_id' => (int) $sys->resolve('persediaan_barang_jadi')->getKey(),
        ]);

        $adaDefault = Warehouse::query()->where('is_default', true)->exists();
        $gudang = $buat('warehouses', Warehouse::class, ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => ! $adaDefault]);

        $tepung = $buat('items', Item::class, ['kode' => 'BB-001', 'nama' => 'Tepung Terigu', 'tipe' => 'barang', 'unit_id' => $kg->id, 'category_id' => $bb->id, 'brand_id' => $brand->id, 'harga_beli_standar' => '12000']);
        $gula = $buat('items', Item::class, ['kode' => 'BB-002', 'nama' => 'Gula Pasir', 'tipe' => 'barang', 'unit_id' => $kg->id, 'category_id' => $bb->id, 'brand_id' => $brand->id, 'harga_beli_standar' => '14000']);
        $buat('items', Item::class, ['kode' => 'BJ-001', 'nama' => 'Roti Manis', 'tipe' => 'barang', 'unit_id' => $pcs->id, 'category_id' => $bj->id, 'brand_id' => $brand->id, 'harga_jual' => '8000']);

        // Pelanggan & pemasok (kontak dibuat otomatis; dilewati bila kodenya sudah ada).
        if (! DB::table('contacts')->where('company_id', $company->getKey())->where('kode', 'CUST-001')->exists()) {
            app(CustomerService::class)->create(['kode' => 'CUST-001', 'nama' => 'Toko Sumber Rejeki', 'kota' => 'Yogyakarta'], $user);
        }
        if (! DB::table('contacts')->where('company_id', $company->getKey())->where('kode', 'SUP-001')->exists()) {
            app(SupplierService::class)->create(['kode' => 'SUP-001', 'nama' => 'CV Bahan Pangan Sejahtera', 'kota' => 'Sleman'], $user);
        }

        // Saldo awal stok + modal penyeimbang, lalu posting. Dilewati bila saldo awal sudah pernah diposting.
        $opening = app(OpeningBalanceService::class);
        if ($opening->activeJournal() || app(OpeningStockService::class)->isPosted()) {
            $this->command?->info('Saldo awal sudah diposting di perusahaan ini, dilewati.');

            return;
        }

        $modalId = (int) Account::query()->where('kode', '3-1000')->value('id');
        if (! $modalId) {
            $this->command?->warn('Akun 3-1000 (Modal Disetor) tidak ada, saldo awal stok dilewati.');

            return;
        }

        $baris = [
            ['item_id' => (int) $tepung->id, 'warehouse_id' => (int) $gudang->id, 'qty' => '100', 'harga_satuan' => '12000'],
            ['item_id' => (int) $gula->id, 'warehouse_id' => (int) $gudang->id, 'qty' => '50', 'harga_satuan' => '14000'],
        ];
        $total = array_reduce($baris, fn ($c, $r) => $c + (float) $r['qty'] * (float) $r['harga_satuan'], 0.0); // 1.900.000

        app(OpeningStockService::class)->save($baris, $user);
        $opening->save([['account_id' => $modalId, 'jumlah' => (string) $total]], $user);
        $opening->post($user);

        $this->command?->info('Saldo awal stok diposting (nilai ' . number_format($total, 0, ',', '.') . ').');
    }
}
