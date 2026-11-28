<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\PriceAdjustment;
use App\Models\SupplierPrice;
use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Purchasing\Suppliers\SupplierService;
use App\Services\Sales\Customers\CustomerService;
use App\Services\Stock\Masters\StockMasterService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel Web batch master 4: Harga Pemasok, Penyesuaian Harga/Diskon, Barang Stok Minimum.
 * Jalankan: php artisan test --filter=PriceMastersWebTest
 */
class PriceMastersWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private int $supplier;
    private int $item;
    private int $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Harga ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
        $this->in(function () {
            $this->supplier = (int) app(SupplierService::class)->create(['kode' => 'S-0001', 'nama' => 'PT Pemasok Jaya'], $this->owner)['contact_id'];
            $svc = app(StockMasterService::class);
            $unit = (int) $svc->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner)->id;
            $this->item = (int) $svc->create('items', ['kode' => 'BRG-1', 'nama' => 'Barang Satu', 'tipe' => 'barang', 'unit_id' => $unit], $this->owner)->id;
            $this->gudang = (int) $svc->create('warehouses', ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => true], $this->owner)->id;
        });
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentCompany::class)->runAs($this->co, $fn);
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/pembelian/harga-pemasok')->assertRedirect(route('web.login'));
    }

    public function test_semua_halaman_tampil(): void
    {
        foreach (['pembelian/harga-pemasok', 'pembelian/harga-pemasok/baru', 'penjualan/penyesuaian-harga', 'penjualan/penyesuaian-harga/baru', 'persediaan/stok-minimum'] as $p) {
            $this->web()->get("/panel/{$p}")->assertOk();
        }
    }

    public function test_harga_pemasok_tambah_ubah_duplikat_dan_hapus(): void
    {
        $payload = ['contact_id' => $this->supplier, 'item_id' => $this->item, 'harga_beli' => '12500.50', 'berlaku_dari' => '2026-11-01', 'berlaku_sampai' => ''];
        $this->web()->post('/panel/pembelian/harga-pemasok', $payload)->assertSessionHasNoErrors();
        $row = $this->in(fn () => SupplierPrice::query()->firstOrFail());
        $this->assertSame('12500.5000', (string) $row->harga_beli);

        $this->web()->post('/panel/pembelian/harga-pemasok', $payload)->assertSessionHasErrors('form');
        $this->assertSame(1, $this->in(fn () => SupplierPrice::query()->count()));

        $this->web()->put("/panel/pembelian/harga-pemasok/{$row->id}", ['harga_beli' => '13000', 'berlaku_dari' => '2026-11-01', 'berlaku_sampai' => '2026-12-31'])->assertSessionHasNoErrors();
        $this->assertSame('13000.0000', (string) $this->in(fn () => SupplierPrice::query()->findOrFail($row->id))->harga_beli);
        $this->web()->get('/panel/pembelian/harga-pemasok')->assertOk()->assertSee('Barang Satu');

        $this->web()->delete("/panel/pembelian/harga-pemasok/{$row->id}")->assertRedirect();
        $this->assertSame(0, $this->in(fn () => SupplierPrice::query()->count()));
    }

    public function test_penyesuaian_harga_semua_pelanggan_ubah_dan_hapus(): void
    {
        $this->web()->post('/panel/penjualan/penyesuaian-harga', [
            'nama' => 'Promo Akhir Tahun', 'berlaku_untuk' => 'semua', 'tanggal_mulai' => '2026-12-01', 'tanggal_selesai' => '2026-12-31', 'is_aktif' => '1',
            'lines' => [
                ['item_id' => $this->item, 'customer_category_id' => '', 'harga' => '', 'diskon_persen' => '10', 'qty_minimum' => ''],
                ['item_id' => '', 'customer_category_id' => '', 'harga' => '', 'diskon_persen' => '', 'qty_minimum' => ''],
            ],
        ])->assertSessionHasNoErrors();
        $pa = $this->in(fn () => PriceAdjustment::query()->with('lines')->firstOrFail());
        $this->assertCount(1, $pa->lines);
        $this->assertSame('10.0000', (string) $pa->lines[0]->diskon_persen);

        $this->web()->put("/panel/penjualan/penyesuaian-harga/{$pa->id}", [
            'nama' => 'Promo Revisi', 'berlaku_untuk' => 'semua', 'is_aktif' => '1',
            'lines' => [['item_id' => $this->item, 'harga' => '9000', 'diskon_persen' => '', 'qty_minimum' => '5']],
        ])->assertSessionHasNoErrors();
        $pa = $this->in(fn () => PriceAdjustment::query()->with('lines')->findOrFail($pa->id));
        $this->assertSame('Promo Revisi', $pa->nama);
        $this->assertSame('9000.0000', (string) $pa->lines[0]->harga);

        $this->web()->delete("/panel/penjualan/penyesuaian-harga/{$pa->id}")->assertRedirect();
        $this->assertSame(0, $this->in(fn () => PriceAdjustment::query()->count()));
    }

    public function test_penyesuaian_harga_baris_tanpa_harga_dan_diskon_ditolak(): void
    {
        $this->web()->post('/panel/penjualan/penyesuaian-harga', [
            'nama' => 'Kosong', 'berlaku_untuk' => 'semua', 'is_aktif' => '1',
            'lines' => [['item_id' => $this->item, 'harga' => '', 'diskon_persen' => '0']],
        ])->assertSessionHasErrors('form');
        $this->assertSame(0, $this->in(fn () => PriceAdjustment::query()->count()));
    }

    public function test_stok_minimum_atur_dan_tampil_menipis(): void
    {
        $this->web()->post('/panel/persediaan/stok-minimum', ['item_id' => $this->item, 'warehouse_id' => $this->gudang, 'stok_minimum' => '10'])->assertSessionHasNoErrors();
        $this->assertSame('10.0000', (string) DB::table('stock_balances')->where('item_id', $this->item)->where('warehouse_id', $this->gudang)->value('stok_minimum'));
        $this->web()->get('/panel/persediaan/stok-minimum?di_bawah=1')->assertOk()->assertSee('Menipis');
    }
}
