<?php

namespace Tests\Feature\Web;

use App\Models\SalesTarget;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Panel Web Target Penjualan (/panel/penjualan/target). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=SalesTargetWebTest
 */
class SalesTargetWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function target($c, string $nama = 'Target Q1', ?User $by = null): int
    {
        return (int) $this->in($c, fn () => SalesTarget::create([
            'nama' => $nama, 'periode_awal' => '2026-01-01', 'periode_akhir' => '2026-03-31', 'dasar' => 'dpp', 'nilai_target' => '5000000', 'is_aktif' => true,
            'created_by' => ($by ?? $this->owner)->id, 'updated_by' => ($by ?? $this->owner)->id,
        ]))->id;
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/penjualan/target')->assertRedirect(route('web.login'));
    }

    public function test_tambah_target_lalu_tampil_dengan_capaian(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.sales.sales-targets.store'), [
            'nama' => 'Target Semester', 'periode_awal' => '2026-01-01', 'periode_akhir' => '2026-06-30', 'dasar' => 'dpp', 'nilai_target' => '10000000.50',
        ])->assertRedirect(route('web.sales.sales-targets.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('sales_targets', ['company_id' => $c->id, 'nama' => 'Target Semester', 'is_aktif' => 1]);
        $this->as($this->owner, $c)->get(route('web.sales.sales-targets.index'))->assertOk()->assertSee('Target Semester')->assertSee('Berjalan');
    }

    public function test_validasi_periode_dan_nilai_target(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.sales.sales-targets.store'), ['dasar' => 'xx', 'nilai_target' => 'abc'])
            ->assertSessionHasErrors(['nama', 'periode_awal', 'periode_akhir', 'dasar', 'nilai_target']);
        $this->as($this->owner, $c)->post(route('web.sales.sales-targets.store'), ['nama' => 'X', 'periode_awal' => '2026-03-01', 'periode_akhir' => '2026-02-01', 'dasar' => 'dpp', 'nilai_target' => '100'])
            ->assertSessionHasErrors('periode_akhir');
    }

    public function test_ubah_dan_nonaktifkan(): void
    {
        $c = $this->company();
        $id = $this->target($c);

        $this->as($this->owner, $c)->put(route('web.sales.sales-targets.update', $id), [
            'nama' => 'Target Baru', 'periode_awal' => '2026-01-01', 'periode_akhir' => '2026-04-30', 'dasar' => 'total', 'nilai_target' => '7500000', 'is_aktif' => 0,
        ])->assertRedirect(route('web.sales.sales-targets.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('sales_targets', ['id' => $id, 'nama' => 'Target Baru', 'dasar' => 'total', 'is_aktif' => 0]);
    }

    public function test_tanggal_formulir_ubah_tidak_bergeser(): void
    {
        $c = $this->company();
        $id = $this->target($c);

        $this->as($this->owner, $c)->get(route('web.sales.sales-targets.edit', $id))->assertOk()
            ->assertSee('value="2026-01-01"', false)->assertSee('value="2026-03-31"', false);
    }

    public function test_hapus_hanya_menonaktifkan(): void
    {
        $c = $this->company();
        $id = $this->target($c);

        $this->as($this->owner, $c)->delete(route('web.sales.sales-targets.destroy', $id))->assertSessionHas('success');
        $this->assertDatabaseHas('sales_targets', ['id' => $id, 'is_aktif' => 0]);
    }

    public function test_target_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $idb = $this->target($b, 'RHS-B', $other);

        $this->as($this->owner, $a)->get(route('web.sales.sales-targets.index'))->assertDontSee('RHS-B');
        $this->as($this->owner, $a)->get(route('web.sales.sales-targets.edit', $idb))->assertNotFound();
        $this->as($this->owner, $a)->delete(route('web.sales.sales-targets.destroy', $idb))->assertNotFound();
        $this->assertDatabaseHas('sales_targets', ['id' => $idb, 'is_aktif' => 1]);
    }

    public function test_menu_menampilkan_target_penjualan(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.sales.sales-targets.index'))->assertOk()->assertSee('Target Penjualan');
    }
}
