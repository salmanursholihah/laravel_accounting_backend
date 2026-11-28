<?php

namespace Tests\Feature\Web;

use App\Models\TaxAssetCategory;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Panel Web Kategori Aset Tetap Pajak (/panel/pajak/kategori-aset-tetap). Memerlukan MySQL asli. Jalankan: php artisan test --filter=TaxAssetCategoryWebTest */
class TaxAssetCategoryWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function kelompok($c, string $nama = 'Kelompok 1'): int
    {
        return (int) $this->in($c, fn () => TaxAssetCategory::create([
            'kelompok' => $nama, 'umur_tahun' => 4, 'tarif_garis_lurus' => '25', 'tarif_saldo_menurun' => '50', 'is_aktif' => true,
            'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]))->id;
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/pajak/kategori-aset-tetap')->assertRedirect(route('web.login'));
    }

    public function test_tambah_tanpa_saldo_menurun_lalu_tampil(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.tax.asset-categories.store'), [
            'kelompok' => 'Bangunan Permanen', 'umur_tahun' => 20, 'tarif_garis_lurus' => '5', 'tarif_saldo_menurun' => '',
        ])->assertRedirect(route('web.tax.asset-categories.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('tax_asset_categories', ['company_id' => $c->id, 'kelompok' => 'Bangunan Permanen', 'tarif_saldo_menurun' => null]);
        $this->as($this->owner, $c)->get(route('web.tax.asset-categories.index'))->assertOk()->assertSee('Bangunan Permanen')->assertSee('5%');
    }

    public function test_validasi_umur_tarif_dan_nama_ganda(): void
    {
        $c = $this->company();
        $this->kelompok($c);

        $this->as($this->owner, $c)->post(route('web.tax.asset-categories.store'), ['umur_tahun' => 0, 'tarif_garis_lurus' => '150'])
            ->assertSessionHasErrors(['kelompok', 'umur_tahun', 'tarif_garis_lurus']);
        $this->as($this->owner, $c)->post(route('web.tax.asset-categories.store'), ['kelompok' => 'Kelompok 1', 'umur_tahun' => 8, 'tarif_garis_lurus' => '12.5'])
            ->assertSessionHasErrors('kelompok');
    }

    public function test_ubah_dan_nonaktifkan(): void
    {
        $c = $this->company();
        $id = $this->kelompok($c);

        $this->as($this->owner, $c)->put(route('web.tax.asset-categories.update', $id), [
            'kelompok' => 'Kelompok 2', 'umur_tahun' => 8, 'tarif_garis_lurus' => '12.5', 'tarif_saldo_menurun' => '25', 'is_aktif' => 1,
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('tax_asset_categories', ['id' => $id, 'kelompok' => 'Kelompok 2', 'umur_tahun' => 8]);

        $this->as($this->owner, $c)->get(route('web.tax.asset-categories.edit', $id))->assertOk()->assertSee('value="12.5"', false);
        $this->as($this->owner, $c)->delete(route('web.tax.asset-categories.destroy', $id))->assertSessionHas('success');
        $this->assertDatabaseHas('tax_asset_categories', ['id' => $id, 'is_aktif' => 0]);
    }
}
