<?php

namespace Tests\Feature\Web;

use App\Models\Budget;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Panel Web Anggaran (/panel/buku-besar/anggaran). Memerlukan MySQL asli. Jalankan: php artisan test --filter=BudgetWebTest */
class BudgetWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function budget($c, int $akun, string $nama = 'Anggaran 2026', int $bulan = 1, string $nominal = '1000000'): int
    {
        return (int) $this->in($c, fn () => Budget::create([
            'nama' => $nama, 'tahun' => 2026, 'account_id' => $akun, 'periode' => $bulan, 'nominal' => $nominal, 'is_aktif' => true,
            'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]))->id;
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/buku-besar/anggaran')->assertRedirect(route('web.login'));
    }

    public function test_tambah_anggaran_lalu_tampil(): void
    {
        $c = $this->company();
        $beban = $this->akun($c, '6-100', 'expense');

        $this->as($this->owner, $c)->post(route('web.ledger.budgets.store'), [
            'nama' => 'Anggaran Operasional', 'tahun' => 2026, 'account_id' => $beban, 'periode' => 3, 'nominal' => '1500000.50',
        ])->assertRedirect(route('web.ledger.budgets.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('budgets', ['company_id' => $c->id, 'nama' => 'Anggaran Operasional', 'periode' => 3, 'is_aktif' => 1]);
        $this->as($this->owner, $c)->get(route('web.ledger.budgets.index'))->assertOk()->assertSee('Anggaran Operasional')->assertSee('1.500.000,50')->assertSee('Maret');
    }

    public function test_validasi_dan_akun_harus_laba_rugi(): void
    {
        $c = $this->company();
        $kas = $this->akun($c, '1-100', 'asset');

        $this->as($this->owner, $c)->post(route('web.ledger.budgets.store'), ['nominal' => 'abc', 'periode' => 13])
            ->assertSessionHasErrors(['nama', 'tahun', 'account_id', 'periode', 'nominal']);
        $this->as($this->owner, $c)->post(route('web.ledger.budgets.store'), ['nama' => 'X', 'tahun' => 2026, 'account_id' => $kas, 'periode' => 1, 'nominal' => '10'])
            ->assertSessionHasErrors('account_id');
    }

    public function test_baris_anggaran_ganda_ditolak(): void
    {
        $c = $this->company();
        $beban = $this->akun($c, '6-100', 'expense');
        $this->budget($c, $beban);

        $this->as($this->owner, $c)->post(route('web.ledger.budgets.store'), [
            'nama' => 'Anggaran 2026', 'tahun' => 2026, 'account_id' => $beban, 'periode' => 1, 'nominal' => '5',
        ])->assertSessionHasErrors('form');
        $this->assertSame(1, Budget::withoutGlobalScopes()->count());
    }

    public function test_ubah_dan_nonaktifkan(): void
    {
        $c = $this->company();
        $beban = $this->akun($c, '6-100', 'expense');
        $id = $this->budget($c, $beban);
        $id2 = $this->budget($c, $beban, 'Lain');

        $this->as($this->owner, $c)->put(route('web.ledger.budgets.update', $id), [
            'nama' => 'Anggaran Baru', 'tahun' => 2026, 'account_id' => $beban, 'periode' => 2, 'nominal' => '2000000', 'is_aktif' => 0,
        ])->assertRedirect(route('web.ledger.budgets.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('budgets', ['id' => $id, 'nama' => 'Anggaran Baru', 'periode' => 2, 'is_aktif' => 0]);

        $this->as($this->owner, $c)->delete(route('web.ledger.budgets.destroy', $id2))->assertSessionHas('success');
        $this->assertDatabaseHas('budgets', ['id' => $id2, 'is_aktif' => 0]);
    }

    public function test_anggaran_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $idb = $this->budget($b, $this->akun($b, '6-900', 'expense'), 'RHS-B');

        $this->as($this->owner, $a)->get(route('web.ledger.budgets.index'))->assertDontSee('RHS-B');
        $this->as($this->owner, $a)->get(route('web.ledger.budgets.edit', $idb))->assertNotFound();
        $this->as($this->owner, $a)->delete(route('web.ledger.budgets.destroy', $idb))->assertNotFound();
    }

    public function test_menu_menampilkan_anggaran(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.ledger.budgets.index'))->assertOk()->assertSee('Monitor Anggaran')->assertSee('Transfer Anggaran');
    }
}
