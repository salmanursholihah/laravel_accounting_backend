<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Toko Aplikasi (/panel/pengaturan/toko-aplikasi) dan pengalihan /app ke panel. Memerlukan MySQL asli. Jalankan: php artisan test --filter=AppStoreWebTest */
class AppStoreWebTest extends TestCase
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
        $this->get('/panel/pengaturan/toko-aplikasi')->assertRedirect(route('web.login'));
    }

    public function test_katalog_menampilkan_layanan_beserta_status(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.settings.app-store'))->assertOk()
            ->assertSee('SmartLink e-Payment')->assertSee('SmartLink Virtual Account')->assertSee('SmartLink e-Commerce')
            ->assertSee('Check In')->assertSee('Email Faktur Pajak')->assertSee('e-Faktur Coretax')->assertSee('Analisa AI')
            ->assertSee('Belum aktif')->assertSee('NPWP belum diisi');
    }

    public function test_status_berubah_setelah_layanan_diatur(): void
    {
        $c = $this->company();
        DB::table('companies')->where('id', $c->id)->update(['npwp' => '1234567890123456']);
        DB::table('ai_configs')->insert(['company_id' => $c->id, 'model' => 'claude-sonnet-5-5', 'status' => 'aktif', 'kirim_nama' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->as($this->owner, $c)->get(route('web.settings.app-store'))->assertOk()->assertSee('Siap')->assertDontSee('NPWP belum diisi');
    }

    public function test_pengguna_tanpa_hak_ditolak(): void
    {
        $c = $this->company();
        $kasir = $this->anggota($c, 'Kasir');

        $this->as($kasir, $c)->get(route('web.settings.app-store'))->assertForbidden();
    }

    public function test_menu_menampilkan_toko_aplikasi(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Toko Aplikasi');
    }

    public function test_app_lama_dialihkan_ke_panel_dan_api_tidak_terpengaruh(): void
    {
        $this->get('/')->assertOk()->assertViewIs('landing');
        $this->get('/app')->assertRedirect('/panel');
        $this->get('/app/faktur_penjualan')->assertRedirect('/panel');
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
