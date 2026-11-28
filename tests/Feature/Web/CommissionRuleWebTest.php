<?php

namespace Tests\Feature\Web;

use App\Models\CommissionRule;
use App\Models\User;
use App\Services\Hr\Contacts\ContactService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Panel Web Komisi Penjual (/panel/penjualan/komisi). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=CommissionRuleWebTest
 */
class CommissionRuleWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function aturan($c, string $nama = 'Komisi A', ?User $by = null): int
    {
        return (int) $this->in($c, fn () => CommissionRule::create([
            'nama' => $nama, 'dasar' => 'dpp', 'saat' => 'posted', 'persen' => '2.5', 'is_aktif' => true,
            'created_by' => ($by ?? $this->owner)->id, 'updated_by' => ($by ?? $this->owner)->id,
        ]))->id;
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/penjualan/komisi')->assertRedirect(route('web.login'));
    }

    public function test_tambah_aturan_lalu_tampil_di_daftar(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.sales.commission-rules.store'), ['nama' => 'Komisi Reguler', 'dasar' => 'dpp', 'saat' => 'lunas', 'persen' => '2.5'])
            ->assertRedirect(route('web.sales.commission-rules.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('commission_rules', ['company_id' => $c->id, 'nama' => 'Komisi Reguler', 'saat' => 'lunas', 'is_aktif' => 1]);
        $this->as($this->owner, $c)->get(route('web.sales.commission-rules.index'))->assertOk()->assertSee('Komisi Reguler');
    }

    public function test_validasi_dasar_saat_persen_dan_rentang_tanggal(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.sales.commission-rules.store'), ['dasar' => 'ngawur', 'saat' => 'kapan', 'persen' => 150])
            ->assertSessionHasErrors(['nama', 'dasar', 'saat', 'persen']);
        $this->as($this->owner, $c)->post(route('web.sales.commission-rules.store'), ['nama' => 'X', 'dasar' => 'dpp', 'saat' => 'posted', 'persen' => 1, 'berlaku_dari' => '2026-05-01', 'berlaku_sampai' => '2026-04-01'])
            ->assertSessionHasErrors('berlaku_sampai');
    }

    public function test_penjual_harus_ada_di_perusahaan_ini(): void
    {
        $c = $this->company();
        $kontak = $this->in($c, fn () => app(ContactService::class)->create(['kode' => 'SLS-1', 'nama' => 'Sales Satu'], $this->owner));

        $this->as($this->owner, $c)->post(route('web.sales.commission-rules.store'), ['nama' => 'Tak ada', 'dasar' => 'dpp', 'saat' => 'posted', 'persen' => 1, 'salesperson_id' => 999999])
            ->assertSessionHasErrors('salesperson_id');
        $this->as($this->owner, $c)->post(route('web.sales.commission-rules.store'), ['nama' => 'Ada', 'dasar' => 'dpp', 'saat' => 'posted', 'persen' => 1, 'salesperson_id' => $kontak['id']])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('commission_rules', ['company_id' => $c->id, 'nama' => 'Ada', 'salesperson_id' => $kontak['id']]);
    }

    public function test_ubah_dan_nonaktifkan(): void
    {
        $c = $this->company();
        $id = $this->aturan($c);

        $this->as($this->owner, $c)->put(route('web.sales.commission-rules.update', $id), ['nama' => 'Komisi B', 'dasar' => 'total', 'saat' => 'posted', 'persen' => '3', 'is_aktif' => 0])
            ->assertRedirect(route('web.sales.commission-rules.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('commission_rules', ['id' => $id, 'nama' => 'Komisi B', 'dasar' => 'total', 'is_aktif' => 0]);
    }

    public function test_hapus_hanya_menonaktifkan(): void
    {
        $c = $this->company();
        $id = $this->aturan($c);

        $this->as($this->owner, $c)->delete(route('web.sales.commission-rules.destroy', $id))->assertSessionHas('success');
        $this->assertDatabaseHas('commission_rules', ['id' => $id, 'is_aktif' => 0]);
    }

    public function test_aturan_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $idb = $this->aturan($b, 'RHS-B', $other);

        $this->as($this->owner, $a)->get(route('web.sales.commission-rules.index'))->assertDontSee('RHS-B');
        $this->as($this->owner, $a)->get(route('web.sales.commission-rules.edit', $idb))->assertNotFound();
        $this->as($this->owner, $a)->delete(route('web.sales.commission-rules.destroy', $idb))->assertNotFound();
        $this->assertDatabaseHas('commission_rules', ['id' => $idb, 'is_aktif' => 1]);
    }

    public function test_menu_menampilkan_komisi_penjual(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.sales.commission-rules.index'))->assertOk()->assertSee('Komisi Penjual');
    }
}
