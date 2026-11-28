<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Panel Web Preferensi (/panel/pengaturan/preferensi). Memerlukan MySQL asli. Jalankan: php artisan test --filter=PreferencesWebTest */
class PreferencesWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'mode_pajak' => 'pkp', 'metode_persediaan' => 'average', 'toleransi_kirim_persen' => '0', 'aturan_awal_penyusutan' => 'acquisition_month',
            'tanggal_void_periode_terkunci' => 'today', 'kebijakan_draft_akhir_bulan' => 'warn', 'izinkan_stok_minus' => 0,
        ];
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/pengaturan/preferensi')->assertRedirect(route('web.login'));
    }

    public function test_halaman_tampil(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.settings.preferences.edit'))->assertOk()->assertSee('Preferensi perusahaan');
    }

    public function test_simpan_mengubah_preferensi_dan_mode_pajak(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->put(route('web.settings.preferences.update'), $this->payload([
            'mode_pajak' => 'non_pkp', 'metode_persediaan' => 'fifo', 'toleransi_kirim_persen' => '5.5', 'izinkan_stok_minus' => 1, 'kebijakan_draft_akhir_bulan' => 'block',
        ]))->assertRedirect(route('web.settings.preferences.edit'))->assertSessionHas('success');

        $this->assertDatabaseHas('company_settings', ['company_id' => $c->id, 'mode_pajak' => 'non_pkp', 'metode_persediaan' => 'fifo', 'izinkan_stok_minus' => 1, 'kebijakan_draft_akhir_bulan' => 'block']);
        $this->assertDatabaseHas('companies', ['id' => $c->id, 'is_pkp' => 0]);
    }

    public function test_nilai_tidak_valid_ditolak(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->put(route('web.settings.preferences.update'), $this->payload(['mode_pajak' => 'x', 'toleransi_kirim_persen' => '101']))
            ->assertSessionHasErrors(['mode_pajak', 'toleransi_kirim_persen']);
    }

    public function test_peran_tanpa_hak_ubah_ditolak_403(): void
    {
        $c = $this->company();
        $kasir = $this->anggota($c, 'Kasir');

        $this->as($kasir, $c)->put(route('web.settings.preferences.update'), $this->payload())->assertForbidden();
    }
}
