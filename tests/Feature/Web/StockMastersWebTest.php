<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\Item;
use App\Models\Unit;
use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Stock\Masters\StockMasterService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel Web master stok: /panel/persediaan/{satuan,merek,kategori-barang,gudang,barang}.
 * Memerlukan MySQL asli. Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=StockMastersWebTest
 */
class StockMastersWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function company(?User $owner = null): Company
    {
        return app(CreateCompany::class)->handle($owner ?? $this->owner, [
            'nama' => 'PT Stok ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01',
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

    public function test_tamu_diarahkan_ke_login(): void
    {
        foreach (['satuan', 'merek', 'kategori-barang', 'gudang', 'barang'] as $slug) {
            $this->get("/panel/persediaan/{$slug}")->assertRedirect(route('web.login'));
        }
    }

    public function test_tambah_satuan_lalu_tampil_dan_kode_ganda_ditolak(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.stock.units.store'), ['kode' => 'PCS', 'nama' => 'Pieces'])
            ->assertRedirect(route('web.stock.units.index'));
        $this->as($this->owner, $c)->get(route('web.stock.units.index'))->assertOk()->assertSee('Pieces');

        $this->as($this->owner, $c)->post(route('web.stock.units.store'), ['kode' => 'PCS', 'nama' => 'Lagi'])
            ->assertSessionHasErrors('form');
        $this->assertSame(1, $this->in($c, fn () => Unit::query()->count()));
    }

    public function test_validasi_kode_dan_nama_wajib(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.stock.brands.store'), ['kode' => 'bad code!'])
            ->assertSessionHasErrors(['kode', 'nama']);
    }

    public function test_tambah_gudang_utama_dan_ubah(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->post(route('web.stock.warehouses.store'), ['kode' => 'G1', 'nama' => 'Gudang 1', 'is_default' => 1])
            ->assertRedirect(route('web.stock.warehouses.index'));

        $w = $this->in($c, fn () => app(StockMasterService::class)->list('warehouses', [])['rows']->first());
        $this->as($this->owner, $c)->put(route('web.stock.warehouses.update', $w->id), ['kode' => 'G1', 'nama' => 'Gudang Pusat', 'is_aktif' => 1, 'is_default' => 1])
            ->assertRedirect(route('web.stock.warehouses.index'));

        $this->as($this->owner, $c)->get(route('web.stock.warehouses.index'))->assertSee('Gudang Pusat');
    }

    public function test_barang_dibuat_dengan_satuan_dan_ubah_mempertahankan_konversi(): void
    {
        $c = $this->company();
        $u = $this->in($c, fn () => app(StockMasterService::class)->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner));
        $dus = $this->in($c, fn () => app(StockMasterService::class)->create('units', ['kode' => 'DUS', 'nama' => 'Dus'], $this->owner));
        $item = $this->in($c, fn () => app(StockMasterService::class)->create('items', [
            'kode' => 'B1', 'nama' => 'Barang 1', 'tipe' => 'barang', 'unit_id' => $u->id,
            'conversions' => [['unit_id' => $dus->id, 'rasio_ke_dasar' => '12']],
        ], $this->owner));

        $this->as($this->owner, $c)->put(route('web.stock.items.update', $item->id), [
            'kode' => 'B1', 'nama' => 'Barang Satu', 'tipe' => 'barang', 'unit_id' => $u->id, 'harga_jual' => '15000', 'is_aktif' => 1,
        ])->assertRedirect(route('web.stock.items.index'));

        $fresh = $this->in($c, fn () => Item::query()->with('conversions')->find($item->id));
        $this->assertSame('Barang Satu', $fresh->nama);
        $this->assertCount(1, $fresh->conversions);
    }

    public function test_hapus_master_dipakai_ditolak_dan_yang_bebas_terhapus(): void
    {
        $c = $this->company();
        $u = $this->in($c, fn () => app(StockMasterService::class)->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner));
        $this->in($c, fn () => app(StockMasterService::class)->create('items', ['kode' => 'B1', 'nama' => 'B', 'tipe' => 'barang', 'unit_id' => $u->id], $this->owner));
        $bebas = $this->in($c, fn () => app(StockMasterService::class)->create('brands', ['kode' => 'M1', 'nama' => 'Merek'], $this->owner));

        $this->as($this->owner, $c)->delete(route('web.stock.units.destroy', $u->id))->assertSessionHas('error');
        $this->as($this->owner, $c)->delete(route('web.stock.brands.destroy', $bebas->id))->assertSessionHas('success');
    }

    public function test_data_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $unitB = $this->in($b, fn () => app(StockMasterService::class)->create('units', ['kode' => 'XB', 'nama' => 'Rahasia B'], $other));

        $this->as($this->owner, $a)->get(route('web.stock.units.index'))->assertDontSee('Rahasia B');
        $this->as($this->owner, $a)->get(route('web.stock.units.edit', $unitB->id))->assertNotFound();
    }

    public function test_menu_menampilkan_master_stok(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Barang &amp; Jasa', false)->assertSee('Gudang');
    }
}
