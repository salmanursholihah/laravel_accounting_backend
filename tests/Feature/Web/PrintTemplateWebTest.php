<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\PrintTemplate;
use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Sales\Masters\PrintTemplateService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel Web Desain Cetakan (/panel/pengaturan/desain-cetakan). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=PrintTemplateWebTest
 */
class PrintTemplateWebTest extends TestCase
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
            'nama' => 'PT Cetak ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01',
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

    private function make(Company $c, array $o = [], ?User $by = null): PrintTemplate
    {
        return $this->in($c, fn () => app(PrintTemplateService::class)->create($o + [
            'doc_type' => 'sales_invoice', 'nama' => 'Desain ' . uniqid(), 'ukuran_kertas' => 'A4', 'orientasi' => 'portrait',
        ], $by ?? $this->owner));
    }

    private function payload(array $o = []): array
    {
        return $o + [
            'doc_type' => 'sales_invoice', 'nama' => 'Faktur A4', 'ukuran_kertas' => 'A4', 'orientasi' => 'portrait',
            'header_teks' => 'PT Contoh', 'tampil_logo' => 1, 'tampil_alamat' => 0,
            'kolom' => [['key' => 'nama_barang', 'label' => 'Nama Barang', 'lebar' => 40], ['key' => '', 'label' => '', 'lebar' => '']],
            'footer_teks' => 'Terima kasih', 'tanda_tangan' => ['Hormat kami', ''], 'is_default' => 0,
        ];
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/pengaturan/desain-cetakan')->assertRedirect(route('web.login'));
    }

    public function test_tambah_desain_menyusun_layout_dan_tampil_di_daftar(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.settings.print-templates.store'), $this->payload())
            ->assertRedirect(route('web.settings.print-templates.index'))->assertSessionHas('success');

        $t = $this->in($c, fn () => PrintTemplate::query()->where('nama', 'Faktur A4')->first());
        $this->assertSame('PT Contoh', $t->layout_json['header']['teks']);
        $this->assertTrue($t->layout_json['header']['tampil_logo']);
        $this->assertCount(1, $t->layout_json['kolom']);       // baris kosong diabaikan
        $this->assertSame('Nama Barang', $t->layout_json['kolom'][0]['label']);
        $this->assertSame(['Hormat kami'], $t->layout_json['footer']['tanda_tangan']);
        $this->as($this->owner, $c)->get(route('web.settings.print-templates.index'))->assertOk()->assertSee('Faktur A4');
    }

    public function test_validasi_wajib_isi_ukuran_valid_dan_kolom_tanpa_kunci(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.settings.print-templates.store'), ['ukuran_kertas' => 'B7'])
            ->assertSessionHasErrors(['doc_type', 'nama', 'ukuran_kertas', 'orientasi']);
        $this->as($this->owner, $c)->post(route('web.settings.print-templates.store'), $this->payload(['kolom' => [['key' => '', 'label' => 'Judul saja', 'lebar' => '']]]))
            ->assertSessionHasErrors('layout_json.kolom.0.key');
    }

    public function test_nama_ganda_untuk_jenis_dokumen_sama_ditolak(): void
    {
        $c = $this->company();
        $this->make($c, ['nama' => 'Kembar']);

        $this->as($this->owner, $c)->post(route('web.settings.print-templates.store'), $this->payload(['nama' => 'Kembar']))->assertSessionHasErrors('form');
        // jenis dokumen lain boleh memakai nama yang sama
        $this->as($this->owner, $c)->post(route('web.settings.print-templates.store'), $this->payload(['nama' => 'Kembar', 'doc_type' => 'sales_order']))
            ->assertRedirect(route('web.settings.print-templates.index'));
    }

    public function test_hanya_satu_desain_bawaan_per_jenis_dokumen(): void
    {
        $c = $this->company();
        $a = $this->make($c, ['nama' => 'A', 'is_default' => true]);

        $this->as($this->owner, $c)->post(route('web.settings.print-templates.store'), $this->payload(['nama' => 'B', 'is_default' => 1]))->assertSessionHas('success');

        $this->assertDatabaseHas('print_templates', ['id' => $a->id, 'is_default' => 0]);
        $this->assertDatabaseHas('print_templates', ['company_id' => $c->id, 'nama' => 'B', 'is_default' => 1]);
    }

    public function test_desain_nonaktif_tidak_boleh_jadi_bawaan(): void
    {
        $c = $this->company();
        $t = $this->make($c, ['nama' => 'X']);

        $this->as($this->owner, $c)->put(route('web.settings.print-templates.update', $t->id), $this->payload(['nama' => 'X', 'is_default' => 1, 'is_aktif' => 0]))
            ->assertSessionHasErrors('form');
        $this->assertDatabaseHas('print_templates', ['id' => $t->id, 'is_default' => 0, 'is_aktif' => 1]);
    }

    public function test_ubah_mempertahankan_kunci_layout_yang_tidak_ada_di_formulir(): void
    {
        $c = $this->company();
        $t = $this->make($c, ['nama' => 'Lama', 'layout_json' => ['catatan_spa' => 'jangan hilang', 'header' => ['font' => 'serif']]]);

        $this->as($this->owner, $c)->put(route('web.settings.print-templates.update', $t->id), $this->payload(['nama' => 'Baru', 'is_aktif' => 1]))
            ->assertRedirect(route('web.settings.print-templates.index'));

        $fresh = $this->in($c, fn () => PrintTemplate::query()->find($t->id));
        $this->assertSame('Baru', $fresh->nama);
        $this->assertSame('jangan hilang', $fresh->layout_json['catatan_spa']);
        $this->assertSame('serif', $fresh->layout_json['header']['font']);
        $this->assertSame('PT Contoh', $fresh->layout_json['header']['teks']);
    }

    public function test_nonaktifkan_juga_melepas_status_bawaan(): void
    {
        $c = $this->company();
        $t = $this->make($c, ['nama' => 'Bawaan', 'is_default' => true]);

        $this->as($this->owner, $c)->delete(route('web.settings.print-templates.destroy', $t->id))->assertSessionHas('success');

        $this->assertDatabaseHas('print_templates', ['id' => $t->id, 'is_aktif' => 0, 'is_default' => 0]);
    }

    public function test_desain_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $tb = $this->make($b, ['nama' => 'Rahasia B'], $other);

        $this->as($this->owner, $a)->get(route('web.settings.print-templates.index'))->assertDontSee('Rahasia B');
        $this->as($this->owner, $a)->get(route('web.settings.print-templates.edit', $tb->id))->assertNotFound();
        $this->as($this->owner, $a)->delete(route('web.settings.print-templates.destroy', $tb->id))->assertNotFound();
        $this->assertDatabaseHas('print_templates', ['id' => $tb->id, 'is_aktif' => 1]);
    }

    public function test_menu_menampilkan_desain_cetakan(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Desain Cetakan');
    }
}
