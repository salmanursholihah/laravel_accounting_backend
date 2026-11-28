<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Services\FixedAssets\Assets\FixedAssetService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Panel Web Kategori Aset (/panel/aset-tetap/kategori). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=AssetCategoryWebTest
 */
class AssetCategoryWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/aset-tetap/kategori')->assertRedirect(route('web.login'));
    }

    public function test_tambah_kategori_lalu_tampil_di_daftar(): void
    {
        $c = $this->company();
        $a = $this->akun($c, 'K-AST', 'asset');
        $m = $this->akun($c, 'K-AKM', 'asset');
        $b = $this->akun($c, 'K-BEB', 'expense');

        $this->as($this->owner, $c)->post(route('web.fixed-assets.categories.store'), [
            'kode' => 'KEND', 'nama' => 'Kendaraan', 'akun_aset_id' => $a, 'akun_akumulasi_id' => $m, 'akun_beban_id' => $b, 'umur_default_bulan' => 96,
        ])->assertRedirect(route('web.fixed-assets.categories.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('asset_categories', ['company_id' => $c->id, 'kode' => 'KEND', 'akun_aset_id' => $a, 'umur_default_bulan' => 96, 'is_aktif' => 1]);
        $this->as($this->owner, $c)->get(route('web.fixed-assets.categories.index'))->assertOk()->assertSee('Kendaraan');
    }

    public function test_validasi_wajib_isi(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.fixed-assets.categories.store'), ['umur_default_bulan' => 999])
            ->assertSessionHasErrors(['kode', 'nama', 'akun_aset_id', 'akun_akumulasi_id', 'akun_beban_id', 'umur_default_bulan']);
    }

    public function test_akun_beban_harus_bertipe_beban_dan_akun_aset_tidak_boleh_sama_dengan_akumulasi(): void
    {
        $c = $this->company();
        $a = $this->akun($c, 'K-AST', 'asset');
        $m = $this->akun($c, 'K-AKM', 'asset');
        $b = $this->akun($c, 'K-BEB', 'expense');

        $this->as($this->owner, $c)->post(route('web.fixed-assets.categories.store'), ['kode' => 'X1', 'nama' => 'X', 'akun_aset_id' => $a, 'akun_akumulasi_id' => $m, 'akun_beban_id' => $m])
            ->assertSessionHasErrors('form');
        $this->as($this->owner, $c)->post(route('web.fixed-assets.categories.store'), ['kode' => 'X2', 'nama' => 'X', 'akun_aset_id' => $a, 'akun_akumulasi_id' => $a, 'akun_beban_id' => $b])
            ->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('asset_categories', ['company_id' => $c->id, 'kode' => 'X1']);
        $this->assertDatabaseMissing('asset_categories', ['company_id' => $c->id, 'kode' => 'X2']);
    }

    public function test_kode_ganda_ditolak_dengan_pesan_service(): void
    {
        $c = $this->company();
        $k = $this->kategori($c, 'DUP');

        $this->as($this->owner, $c)->post(route('web.fixed-assets.categories.store'), ['kode' => 'DUP', 'nama' => 'Lagi', 'akun_aset_id' => $k['aset'], 'akun_akumulasi_id' => $k['akm'], 'akun_beban_id' => $k['beban']])
            ->assertSessionHasErrors('form');
    }

    public function test_ubah_nama_dan_nonaktifkan(): void
    {
        $c = $this->company();
        $k = $this->kategori($c, 'UBH');

        $this->as($this->owner, $c)->put(route('web.fixed-assets.categories.update', $k['id']), [
            'nama' => 'Nama Baru', 'akun_aset_id' => $k['aset'], 'akun_akumulasi_id' => $k['akm'], 'akun_beban_id' => $k['beban'], 'umur_default_bulan' => 60, 'is_aktif' => 0,
        ])->assertRedirect(route('web.fixed-assets.categories.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('asset_categories', ['id' => $k['id'], 'nama' => 'Nama Baru', 'umur_default_bulan' => 60, 'is_aktif' => 0]);
    }

    public function test_akun_tidak_bisa_diganti_setelah_dipakai_aset(): void
    {
        $c = $this->company();
        $k = $this->kategori($c, 'PKI');
        $lain = $this->akun($c, 'PKI-X', 'asset');
        $this->in($c, fn () => app(FixedAssetService::class)->create([
            'kode' => 'AS-1', 'nama' => 'Aset Uji', 'category_id' => $k['id'], 'tanggal_perolehan' => '2026-03-10', 'harga_perolehan' => '1000000', 'umur_bulan' => 24,
        ], $this->owner));

        $this->as($this->owner, $c)->put(route('web.fixed-assets.categories.update', $k['id']), [
            'nama' => 'PKI', 'akun_aset_id' => $lain, 'akun_akumulasi_id' => $k['akm'], 'akun_beban_id' => $k['beban'],
        ])->assertSessionHasErrors('form');
        $this->assertDatabaseHas('asset_categories', ['id' => $k['id'], 'akun_aset_id' => $k['aset']]);
    }

    public function test_hapus_belum_dipakai_berhasil_dan_yang_terpakai_ditolak(): void
    {
        $c = $this->company();
        $bebas = $this->kategori($c, 'BBS');
        $dipakai = $this->kategori($c, 'DPK');
        $this->in($c, fn () => app(FixedAssetService::class)->create([
            'kode' => 'AS-2', 'nama' => 'Aset Uji', 'category_id' => $dipakai['id'], 'tanggal_perolehan' => '2026-03-10', 'harga_perolehan' => '1000000', 'umur_bulan' => 24,
        ], $this->owner));

        $this->as($this->owner, $c)->delete(route('web.fixed-assets.categories.destroy', $bebas['id']))->assertSessionHas('success');
        $this->assertDatabaseMissing('asset_categories', ['id' => $bebas['id']]);

        $this->as($this->owner, $c)->delete(route('web.fixed-assets.categories.destroy', $dipakai['id']))->assertSessionHas('error');
        $this->assertDatabaseHas('asset_categories', ['id' => $dipakai['id']]);
    }

    public function test_kategori_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $kb = $this->kategori($b, 'RHS-B', 12, $other);

        $this->as($this->owner, $a)->get(route('web.fixed-assets.categories.index'))->assertDontSee('RHS-B');
        $this->as($this->owner, $a)->get(route('web.fixed-assets.categories.edit', $kb['id']))->assertNotFound();
        $this->as($this->owner, $a)->delete(route('web.fixed-assets.categories.destroy', $kb['id']))->assertNotFound();
        $this->assertDatabaseHas('asset_categories', ['id' => $kb['id']]);
    }

    public function test_menu_menampilkan_kategori_aset(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.fixed-assets.categories.index'))->assertOk()->assertSee('Kategori Aset');
    }

    public function test_peran_tanpa_hak_ditolak_403(): void
    {
        $c = $this->company();
        $gudang = $this->anggota($c, 'Gudang');

        $this->as($gudang, $c)->get(route('web.fixed-assets.categories.index'))->assertForbidden();
    }
}
