<?php

namespace Tests\Feature\Web;

use App\Models\Budget;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Panel Web Monitor Anggaran (/panel/buku-besar/monitor-anggaran). Memerlukan MySQL asli. Jalankan: php artisan test --filter=BudgetMonitorWebTest */
class BudgetMonitorWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function budget($c, int $akun, string $nama, string $nominal, int $aktif = 1): void
    {
        $this->in($c, fn () => Budget::create([
            'nama' => $nama, 'tahun' => 2026, 'account_id' => $akun, 'periode' => 1, 'nominal' => $nominal, 'is_aktif' => $aktif,
            'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]));
    }

    private function jurnal($c, int $debit, int $kredit, string $nominal): void
    {
        $this->as($this->owner, $c)->post(route('web.ledger.journals.store'), [
            'tanggal' => '2026-01-15', 'memo' => 'Uji monitor',
            'lines' => [
                ['account_id' => $debit, 'debit' => $nominal, 'kredit' => '', 'memo' => '', 'contact_id' => ''],
                ['account_id' => $kredit, 'debit' => '', 'kredit' => $nominal, 'memo' => '', 'contact_id' => ''],
            ],
        ])->assertSessionHasNoErrors();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/buku-besar/monitor-anggaran')->assertRedirect(route('web.login'));
    }

    public function test_realisasi_dibandingkan_dengan_anggaran(): void
    {
        $c = $this->company();
        $beban = $this->akun($c, '6-100', 'expense');
        $kas = $this->akun($c, '1-100', 'asset');
        $this->budget($c, $beban, 'Anggaran 2026', '500000');
        $this->jurnal($c, $beban, $kas, '300000');

        $this->as($this->owner, $c)->get(route('web.ledger.budget-monitor', ['tahun' => 2026]))->assertOk()
            ->assertSee('Akun 6-100')->assertSee('500.000,00')->assertSee('300.000,00')->assertSee('200.000,00')->assertSee('60,00%');
    }

    public function test_anggaran_nonaktif_dan_filter_nama_tidak_dihitung(): void
    {
        $c = $this->company();
        $beban = $this->akun($c, '6-100', 'expense');
        $this->budget($c, $beban, 'Nonaktif', '900000', 0);

        $this->as($this->owner, $c)->get(route('web.ledger.budget-monitor', ['tahun' => 2026]))->assertOk()->assertSee('Belum ada anggaran aktif');
        $this->budget($c, $beban, 'Aktif', '100000');
        $this->as($this->owner, $c)->get(route('web.ledger.budget-monitor', ['tahun' => 2026, 'nama' => 'Tidak Ada']))->assertOk()->assertSee('Belum ada anggaran aktif');
    }

    public function test_rentang_bulan_tidak_valid_ditolak(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.ledger.budget-monitor', ['dari' => 6, 'sampai' => 2]))->assertSessionHasErrors('sampai');
    }
}
