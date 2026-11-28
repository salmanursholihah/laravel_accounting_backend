<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Services\FixedAssets\Assets\FixedAssetService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Panel Web Aset Tetap (/panel/aset-tetap/aset). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=FixedAssetWebTest
 * Penguncian setelah ada jadwal penyusutan belum dites (perlu proses penyusutan periode).
 */
class FixedAssetWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function aset($c, int $cat, string $kode = 'AS-1', ?User $by = null): int
    {
        return (int) $this->in($c, fn () => app(FixedAssetService::class)->create([
            'kode' => $kode, 'nama' => "Aset {$kode}", 'category_id' => $cat, 'tanggal_perolehan' => '2026-03-10', 'harga_perolehan' => '12000000', 'nilai_residu' => '0', 'umur_bulan' => 24,
        ], $by ?? $this->owner))->id;
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/aset-tetap/aset')->assertRedirect(route('web.login'));
    }

    public function test_tambah_aset_lalu_tampil_di_daftar(): void
    {
        $c = $this->company();
        $k = $this->kategori($c);

        $this->as($this->owner, $c)->post(route('web.fixed-assets.assets.store'), [
            'kode' => 'LPT-01', 'nama' => 'Laptop Kantor', 'category_id' => $k['id'], 'tanggal_perolehan' => '2026-03-10', 'harga_perolehan' => '12000000', 'nilai_residu' => '0', 'umur_bulan' => 24,
        ])->assertRedirect(route('web.fixed-assets.assets.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('fixed_assets', ['company_id' => $c->id, 'kode' => 'LPT-01', 'category_id' => $k['id'], 'umur_bulan' => 24, 'status' => 'aktif']);
        $this->as($this->owner, $c)->get(route('web.fixed-assets.assets.index'))->assertOk()->assertSee('Laptop Kantor');
    }

    public function test_validasi_wajib_isi(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.fixed-assets.assets.store'), ['umur_bulan' => 0])
            ->assertSessionHasErrors(['kode', 'nama', 'category_id', 'tanggal_perolehan', 'harga_perolehan', 'umur_bulan']);
    }

    public function test_umur_kosong_memakai_umur_default_kategori(): void
    {
        $c = $this->company();
        $k = $this->kategori($c, 'DEF', 36);

        $this->as($this->owner, $c)->post(route('web.fixed-assets.assets.store'), [
            'kode' => 'DEF-1', 'nama' => 'Mesin', 'category_id' => $k['id'], 'tanggal_perolehan' => '2026-03-10', 'harga_perolehan' => '5000000', 'umur_bulan' => '',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('fixed_assets', ['company_id' => $c->id, 'kode' => 'DEF-1', 'umur_bulan' => 36]);
    }

    public function test_kode_ganda_dan_residu_tidak_kurang_dari_harga_ditolak(): void
    {
        $c = $this->company();
        $k = $this->kategori($c);
        $this->aset($c, $k['id'], 'AS-DUP');

        $this->as($this->owner, $c)->post(route('web.fixed-assets.assets.store'), [
            'kode' => 'AS-DUP', 'nama' => 'Lagi', 'category_id' => $k['id'], 'tanggal_perolehan' => '2026-03-10', 'harga_perolehan' => '1000000', 'umur_bulan' => 12,
        ])->assertSessionHasErrors('form');

        $this->as($this->owner, $c)->post(route('web.fixed-assets.assets.store'), [
            'kode' => 'AS-RES', 'nama' => 'Residu', 'category_id' => $k['id'], 'tanggal_perolehan' => '2026-03-10', 'harga_perolehan' => '1000000', 'nilai_residu' => '1000000', 'umur_bulan' => 12,
        ])->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('fixed_assets', ['company_id' => $c->id, 'kode' => 'AS-RES']);
    }

    public function test_tanggal_sebelum_pembukuan_ditolak_dengan_pesan_service(): void
    {
        $c = $this->company();
        $k = $this->kategori($c);

        $this->as($this->owner, $c)->post(route('web.fixed-assets.assets.store'), [
            'kode' => 'AS-LAMA', 'nama' => 'Lama', 'category_id' => $k['id'], 'tanggal_perolehan' => '2025-06-01', 'harga_perolehan' => '1000000', 'umur_bulan' => 12,
        ])->assertSessionHasErrors('form');
    }

    public function test_ubah_nama_dan_keterangan(): void
    {
        $c = $this->company();
        $k = $this->kategori($c);
        $id = $this->aset($c, $k['id']);

        $this->as($this->owner, $c)->put(route('web.fixed-assets.assets.update', $id), [
            'nama' => 'Nama Baru', 'category_id' => $k['id'], 'tanggal_perolehan' => '2026-03-10', 'harga_perolehan' => '12000000', 'nilai_residu' => '0', 'umur_bulan' => 24, 'keterangan' => 'Lantai 2',
        ])->assertRedirect(route('web.fixed-assets.assets.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('fixed_assets', ['id' => $id, 'nama' => 'Nama Baru', 'keterangan' => 'Lantai 2']);
        $this->as($this->owner, $c)->get(route('web.fixed-assets.assets.edit', $id))->assertOk()->assertSee('Nama Baru');
    }

    public function test_hapus_aset_belum_berjadwal_berhasil(): void
    {
        $c = $this->company();
        $k = $this->kategori($c);
        $id = $this->aset($c, $k['id']);

        $this->as($this->owner, $c)->delete(route('web.fixed-assets.assets.destroy', $id))->assertSessionHas('success');
        $this->assertDatabaseMissing('fixed_assets', ['id' => $id]);
    }

    public function test_aset_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $kb = $this->kategori($b, 'KB', 12, $other);
        $idb = $this->aset($b, $kb['id'], 'RHS-B', $other);

        $this->as($this->owner, $a)->get(route('web.fixed-assets.assets.index'))->assertDontSee('RHS-B');
        $this->as($this->owner, $a)->get(route('web.fixed-assets.assets.edit', $idb))->assertNotFound();
        $this->as($this->owner, $a)->delete(route('web.fixed-assets.assets.destroy', $idb))->assertNotFound();
        $this->assertDatabaseHas('fixed_assets', ['id' => $idb]);
    }

    public function test_menu_menampilkan_aset_tetap(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.fixed-assets.assets.index'))->assertOk()->assertSee('Aset Tetap');
    }
}
