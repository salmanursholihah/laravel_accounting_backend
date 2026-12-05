<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Kalender, Log Aktivitas, e-Banking muncul di menu dan halamannya terbuka. Jalankan: php artisan test --filter=MenuCompletenessWebTest */
class MenuCompletenessWebTest extends TestCase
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
        $this->get(route('web.company.calendar.index'))->assertRedirect();
        $this->get(route('web.cashbank.ebanking'))->assertRedirect();
    }

    public function test_owner_melihat_tiga_menu_dan_halamannya(): void
    {
        $c = $this->company($this->owner);
        $this->as($this->owner, $c)->get(route('web.company.calendar.index'))
            ->assertOk()->assertSee('Kalender')->assertSee('Log Aktivitas')->assertSee('SmartLink e-Banking');
        $this->as($this->owner, $c)->get(route('web.company.calendar.index', ['bulan' => '2026-12']))->assertOk()->assertSee('Desember 2026');
        $this->as($this->owner, $c)->get(route('web.cashbank.ebanking'))->assertOk()->assertSee('Segera');
        $this->as($this->owner, $c)->get(route('web.reports.activity-log'))->assertOk();
    }

    public function test_bulan_tidak_valid_ditolak(): void
    {
        $c = $this->company($this->owner);
        $this->as($this->owner, $c)->get(route('web.company.calendar.index', ['bulan' => 'abc']))->assertSessionHasErrors('bulan');
    }
}
