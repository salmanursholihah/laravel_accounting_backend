<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Beranda bergaya prototipe terpadu: KPI per role, grafik, umur piutang, perlu perhatian, dan batas hak per role.
 * Memerlukan MySQL asli. Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=DashboardWebTest
 */
class DashboardWebTest extends TestCase
{
    use PanelTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    /** Faktur penjualan posted yang sudah lewat jatuh tempo 40 hari, sisa tagihan 5.000.000. */
    private function fakturLewat(Company $c): void
    {
        $now = now();
        DB::table('sales_invoices')->insert([
            'public_id' => (string) Str::ulid(), 'company_id' => $c->id, 'tanggal' => Carbon::now()->subDays(70)->toDateString(),
            'status' => 'posted', 'dpp' => 5000000, 'total' => 5000000, 'sisa_tagihan' => 5000000,
            'jatuh_tempo' => Carbon::now()->subDays(40)->toDateString(), 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function test_owner_melihat_ringkasan_lengkap(): void
    {
        $c = $this->company();
        $this->fakturLewat($c);

        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertOk()
            ->assertSee('Ringkasan')
            ->assertSee('Kas dan bank')->assertSee('Piutang')->assertSee('Utang')->assertSee('Laba bulan ini')
            ->assertSee('Penjualan dan pembelian, 12 bulan terakhir')
            ->assertSee('Perlu perhatian')->assertSee('1 faktur penjualan jatuh tempo')
            ->assertSee('Umur piutang')->assertSee('Rp 5,0 jt')
            ->assertSee('Barang terlaris bulan ini')
            ->assertSee($c->nama);
    }

    public function test_tab_role_mengganti_kartu_ringkasan(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.dashboard', ['role' => 'Kasir']))->assertOk()
            ->assertSee('Penjualan hari ini')->assertSee('Draft tersimpan')->assertDontSee('Laba bulan ini');
        $this->as($this->owner, $c)->get(route('web.dashboard', ['role' => 'Gudang']))->assertOk()
            ->assertSee('Stok menipis')->assertSee('Opname berjalan');
        $this->as($this->owner, $c)->get(route('web.dashboard', ['role' => 'Bukan Role']))->assertOk()->assertSee('Laba bulan ini');
    }

    public function test_kasir_tidak_melihat_angka_keuangan_pemilik(): void
    {
        $c = $this->company();
        $this->fakturLewat($c);
        $kasir = $this->anggota($c, 'Kasir');

        $this->as($kasir, $c)->get(route('web.dashboard', ['role' => 'Owner']))->assertOk()
            ->assertSee('Penjualan hari ini')
            ->assertDontSee('Laba bulan ini')->assertDontSee('Kas dan bank');
    }

    public function test_gudang_tidak_melihat_grafik_penjualan(): void
    {
        $c = $this->company();
        $gudang = $this->anggota($c, 'Gudang');

        $this->as($gudang, $c)->get(route('web.dashboard'))->assertOk()
            ->assertSee('Stok menipis')
            ->assertDontSee('Penjualan dan pembelian, 12 bulan terakhir')->assertDontSee('Umur piutang');
    }

    public function test_beranda_tanpa_data_tetap_tampil(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertOk()
            ->assertSee('Tidak ada piutang berjalan')->assertSee('Belum ada penjualan barang');
    }
}
