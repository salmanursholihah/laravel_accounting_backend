<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\TaxCode;
use App\Models\User;
use App\Services\Accounting\Tax\TaxCodeService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel Web Kode Pajak (/panel/pajak/kode-pajak). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=TaxCodeWebTest
 */
class TaxCodeWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function company(?User $owner = null, bool $pkp = true): Company
    {
        return app(CreateCompany::class)->handle($owner ?? $this->owner, [
            'nama' => 'PT Pajak ' . uniqid(), 'is_pkp' => $pkp, 'tanggal_mulai_pembukuan' => '2026-01-01',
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

    private function payload(array $o = []): array
    {
        return $o + ['kode' => 'PPN-X', 'jenis' => 'ppn', 'nama' => 'PPN Uji', 'tarif_persen' => '11', 'berlaku_dari' => '2026-01-01'];
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/pajak/kode-pajak')->assertRedirect(route('web.login'));
    }

    public function test_tambah_kode_pajak_menyimpan_tarif_sebagai_pecahan(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.tax.codes.store'), $this->payload(['kode' => 'PPH-23', 'jenis' => 'pph', 'tarif_persen' => '2']))
            ->assertRedirect(route('web.tax.codes.index'))->assertSessionHas('success');

        $t = $this->in($c, fn () => TaxCode::query()->where('kode', 'PPH-23')->first());
        $this->assertSame(0, bccomp((string) $t->tarif, '0.02', 6));
        $this->as($this->owner, $c)->get(route('web.tax.codes.index'))->assertOk()->assertSee('PPH-23');
    }

    public function test_validasi_wajib_isi_dan_tarif_maksimal_100(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.tax.codes.store'), ['tarif_persen' => '150'])
            ->assertSessionHasErrors(['kode', 'nama', 'jenis', 'tarif_persen', 'berlaku_dari']);
    }

    public function test_versi_baru_menutup_versi_lama_dan_versi_ganda_ditolak(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->post(route('web.tax.codes.store'), $this->payload());
        $this->as($this->owner, $c)->post(route('web.tax.codes.store'), $this->payload(['tarif_persen' => '12', 'berlaku_dari' => '2026-07-01']))
            ->assertRedirect(route('web.tax.codes.index'));

        $lama = $this->in($c, fn () => TaxCode::query()->where('kode', 'PPN-X')->orderBy('berlaku_dari')->first());
        $this->assertSame('2026-06-30', $lama->berlaku_sampai?->toDateString());

        $this->as($this->owner, $c)->post(route('web.tax.codes.store'), $this->payload(['tarif_persen' => '13', 'berlaku_dari' => '2026-07-01']))
            ->assertSessionHasErrors('form');
    }

    public function test_ubah_nama_dan_nonaktifkan(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->post(route('web.tax.codes.store'), $this->payload(['kode' => 'PPH-21', 'jenis' => 'pph', 'tarif_persen' => '5']));
        $t = $this->in($c, fn () => TaxCode::query()->where('kode', 'PPH-21')->first());

        $this->as($this->owner, $c)->put(route('web.tax.codes.update', $t->id), [
            'nama' => 'PPh 21 Baru', 'tarif_persen' => '5', 'berlaku_dari' => '2026-01-01', 'is_aktif' => 0,
        ])->assertRedirect(route('web.tax.codes.index'));

        $this->assertDatabaseHas('tax_codes', ['id' => $t->id, 'nama' => 'PPh 21 Baru', 'is_aktif' => 0]);
    }

    public function test_hapus_versi_belum_dipakai_berhasil(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->post(route('web.tax.codes.store'), $this->payload());
        $t = $this->in($c, fn () => TaxCode::query()->first());

        $this->as($this->owner, $c)->delete(route('web.tax.codes.destroy', $t->id))->assertSessionHas('success');
        $this->assertDatabaseMissing('tax_codes', ['id' => $t->id]);
    }

    public function test_pajak_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $tb = $this->in($b, fn () => app(TaxCodeService::class)->create(['kode' => 'RHS-B', 'nama' => 'Rahasia B', 'jenis' => 'pph', 'tarif' => '0.01', 'berlaku_dari' => '2026-01-01'], $other));

        $this->as($this->owner, $a)->get(route('web.tax.codes.index'))->assertDontSee('RHS-B');
        $this->as($this->owner, $a)->get(route('web.tax.codes.edit', $tb->id))->assertNotFound();
    }

    public function test_menu_menampilkan_kode_pajak(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Kode Pajak');
    }
}
