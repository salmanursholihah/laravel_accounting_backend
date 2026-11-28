<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Services\Sales\Customers\CustomerService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Check In kunjungan: panel Web (/panel/penjualan/check-in) dan API (/api/v1/check-ins). Memerlukan MySQL asli. Jalankan: php artisan test --filter=CheckInWebTest */
class CheckInWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function kontak($c, string $nama = 'CV Sinar Jaya'): int
    {
        return (int) $this->in($c, fn () => app(CustomerService::class)->create(['kode' => 'C-' . uniqid(), 'nama' => $nama], $this->owner))['contact_id'];
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/penjualan/check-in')->assertRedirect(route('web.login'));
    }

    public function test_catat_dari_panel_lalu_tampil_dengan_ringkasan_dan_tautan_peta(): void
    {
        $c = $this->company();
        $k = $this->kontak($c);

        $this->as($this->owner, $c)->post(route('web.sales.check-ins.store'), [
            'contact_id' => $k, 'latitude' => '-6.2000000', 'longitude' => '106.8166660', 'waktu' => '2026-03-10T09:30', 'aktivitas' => 'Survei lokasi IPAL', 'catatan' => 'Bertemu pemilik',
        ])->assertRedirect(route('web.sales.check-ins.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('check_ins', ['company_id' => $c->id, 'user_id' => $this->owner->id, 'contact_id' => $k, 'aktivitas' => 'Survei lokasi IPAL']);
        $this->as($this->owner, $c)->get(route('web.sales.check-ins.index'))->assertOk()
            ->assertSee('Survei lokasi IPAL')->assertSee('CV Sinar Jaya')->assertSee('Jumlah check-in')->assertSee('google.com/maps?q=-6.2000000,106.8166660', false);
    }

    public function test_validasi_koordinat_dan_kontak_perusahaan_lain(): void
    {
        $c = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $kLain = (int) $this->in($b, fn () => app(CustomerService::class)->create(['kode' => 'C-X', 'nama' => 'Orang Lain'], $other))['contact_id'];

        $this->as($this->owner, $c)->post(route('web.sales.check-ins.store'), ['latitude' => '95', 'longitude' => '10'])->assertSessionHasErrors('latitude');
        $this->as($this->owner, $c)->post(route('web.sales.check-ins.store'), ['latitude' => '10'])->assertSessionHasErrors('longitude');
        $this->as($this->owner, $c)->post(route('web.sales.check-ins.store'), ['contact_id' => $kLain])->assertSessionHasErrors('form');
        $this->assertDatabaseCount('check_ins', 0);
    }

    public function test_waktu_masa_depan_ditolak(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.sales.check-ins.store'), ['waktu' => now()->addDays(3)->format('Y-m-d\TH:i')])->assertSessionHasErrors('form');
        $this->assertDatabaseCount('check_ins', 0);
    }

    public function test_api_mencatat_dan_membaca_riwayat_sendiri(): void
    {
        $c = $this->company();
        $k = $this->kontak($c);
        $h = ['X-Company-Id' => $c->public_id];

        Sanctum::actingAs($this->owner);
        $this->withHeaders($h)->postJson('/api/v1/check-ins', ['contact_id' => $k, 'latitude' => -6.9, 'longitude' => 107.6, 'aktivitas' => 'Instalasi'])
            ->assertCreated()->assertJsonPath('data.aktivitas', 'Instalasi');
        $this->withHeaders($h)->postJson('/api/v1/check-ins', ['latitude' => 999, 'longitude' => 1])->assertStatus(422);

        $this->withHeaders($h)->getJson('/api/v1/check-ins?saya=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.kontak', 'CV Sinar Jaya');
    }

    public function test_api_ditolak_tanpa_hak_check_in(): void
    {
        $c = $this->company();
        $kasir = $this->anggota($c, 'Kasir'); // Kasir tidak punya hak check_in bawaan
        $h = ['X-Company-Id' => $c->public_id];

        Sanctum::actingAs($kasir);
        $this->withHeaders($h)->postJson('/api/v1/check-ins', ['aktivitas' => 'x'])->assertForbidden();
        $this->withHeaders($h)->getJson('/api/v1/check-ins')->assertForbidden();
    }

    public function test_daftar_hanya_milik_perusahaan_sendiri(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $this->as($other, $b)->post(route('web.sales.check-ins.store'), ['aktivitas' => 'RAHASIA-B'])->assertSessionHas('success');
        $this->as($this->owner, $a)->post(route('web.sales.check-ins.store'), ['aktivitas' => 'MILIK-A'])->assertSessionHas('success');

        $this->as($this->owner, $a)->get(route('web.sales.check-ins.index'))->assertOk()->assertSee('MILIK-A')->assertDontSee('RAHASIA-B');
    }

    public function test_menu_menampilkan_check_in(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Check In');
    }
}
