<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Panel Web Penomoran (/panel/akuntansi/penomoran). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=NumberingWebTest
 */
class NumberingWebTest extends TestCase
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
        $this->get('/panel/akuntansi/penomoran')->assertRedirect(route('web.login'));
    }

    public function test_daftar_menampilkan_semua_jenis_dokumen_bawaan(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.accounting.numbering.index'))->assertOk()->assertSee('Faktur Penjualan')->assertSee('Jurnal')->assertSee('INV');
    }

    public function test_ubah_prefix_format_dan_reset(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->put(route('web.accounting.numbering.update', 'sales_invoice'), ['prefix' => 'FJ', 'format' => '{PREFIX}/{YYYY}/{SEQ:4}', 'reset' => 'yearly'])
            ->assertRedirect(route('web.accounting.numbering.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('number_sequences', ['company_id' => $c->id, 'doc_type' => 'sales_invoice', 'prefix' => 'FJ', 'format' => '{PREFIX}/{YYYY}/{SEQ:4}', 'reset' => 'yearly']);
        $this->as($this->owner, $c)->get(route('web.accounting.numbering.index'))->assertSee('FJ');
    }

    public function test_format_tanpa_seq_atau_token_asing_ditolak(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->put(route('web.accounting.numbering.update', 'sales_invoice'), ['prefix' => 'FJ', 'format' => '{PREFIX}/{YYYY}', 'reset' => 'none'])
            ->assertSessionHasErrors('format');
        $this->as($this->owner, $c)->put(route('web.accounting.numbering.update', 'sales_invoice'), ['prefix' => 'FJ', 'format' => '{PREFIX}/{ASING}/{SEQ:4}', 'reset' => 'none'])
            ->assertSessionHasErrors('format');
        $this->assertDatabaseMissing('number_sequences', ['company_id' => $c->id, 'doc_type' => 'sales_invoice', 'prefix' => 'FJ']);
    }

    public function test_reset_bulanan_wajib_memuat_tahun_dan_bulan(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->put(route('web.accounting.numbering.update', 'sales_invoice'), ['prefix' => 'FJ', 'format' => '{PREFIX}/{SEQ:4}', 'reset' => 'monthly'])
            ->assertSessionHasErrors('format');
    }

    public function test_prefix_dan_reset_tidak_valid_ditolak(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->put(route('web.accounting.numbering.update', 'sales_invoice'), ['prefix' => 'a b!', 'format' => '{PREFIX}/{SEQ:4}', 'reset' => 'mingguan'])
            ->assertSessionHasErrors(['prefix', 'reset']);
    }

    public function test_jenis_dokumen_tidak_dikenal_404(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get('/panel/akuntansi/penomoran/ngawur/ubah')->assertNotFound();
        $this->as($this->owner, $c)->put(route('web.accounting.numbering.update', 'ngawur'), ['prefix' => 'X', 'format' => '{SEQ:4}', 'reset' => 'none'])->assertNotFound();
    }

    public function test_halaman_ubah_tampil(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.accounting.numbering.edit', 'journal'))->assertOk()->assertSee('Jurnal');
    }

    public function test_peran_tanpa_hak_ditolak_403(): void
    {
        $c = $this->company();
        $gudang = $this->anggota($c, 'Gudang');

        $this->as($gudang, $c)->get(route('web.accounting.numbering.index'))->assertForbidden();
    }
}
