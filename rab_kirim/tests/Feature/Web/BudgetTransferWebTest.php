<?php

namespace Tests\Feature\Web;

use App\Models\Budget;
use App\Models\BudgetTransfer;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Panel Web Transfer Anggaran (/panel/buku-besar/transfer-anggaran). Memerlukan MySQL asli. Jalankan: php artisan test --filter=BudgetTransferWebTest */
class BudgetTransferWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function budget($c, int $akun, string $nama, string $nominal): int
    {
        return (int) $this->in($c, fn () => Budget::create([
            'nama' => $nama, 'tahun' => 2026, 'account_id' => $akun, 'periode' => 1, 'nominal' => $nominal, 'is_aktif' => true,
            'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]))->id;
    }

    /** @return array{0:\App\Models\Company,1:int,2:int} */
    private function dua(): array
    {
        $c = $this->company();
        $a = $this->akun($c, '6-100', 'expense');
        $b = $this->akun($c, '6-200', 'expense');

        return [$c, $this->budget($c, $a, 'Asal', '1000000'), $this->budget($c, $b, 'Tujuan', '200000')];
    }

    private function kirim($c, int $asal, int $tujuan, string $nominal)
    {
        return $this->as($this->owner, $c)->post(route('web.ledger.budget-transfers.store'), [
            'tanggal' => '2026-02-01', 'budget_asal_id' => $asal, 'budget_tujuan_id' => $tujuan, 'nominal' => $nominal, 'keterangan' => 'Geser',
        ]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/buku-besar/transfer-anggaran')->assertRedirect(route('web.login'));
    }

    public function test_transfer_memindahkan_nominal(): void
    {
        [$c, $asal, $tujuan] = $this->dua();

        $this->kirim($c, $asal, $tujuan, '300000')->assertRedirect(route('web.ledger.budget-transfers.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('budgets', ['id' => $asal, 'nominal' => 700000]);
        $this->assertDatabaseHas('budgets', ['id' => $tujuan, 'nominal' => 500000]);
        $this->assertDatabaseHas('budget_transfers', ['budget_asal_id' => $asal, 'budget_tujuan_id' => $tujuan, 'status' => 'aktif']);
        $this->as($this->owner, $c)->get(route('web.ledger.budget-transfers.index'))->assertOk()->assertSee('300.000,00')->assertSee('Geser');
    }

    public function test_nominal_melebihi_asal_dan_asal_sama_ditolak(): void
    {
        [$c, $asal, $tujuan] = $this->dua();

        $this->kirim($c, $asal, $tujuan, '1000000.01')->assertSessionHasErrors('form');
        $this->kirim($c, $asal, $asal, '10')->assertSessionHasErrors('budget_tujuan_id');
        $this->assertDatabaseHas('budgets', ['id' => $asal, 'nominal' => 1000000]);
        $this->assertSame(0, BudgetTransfer::withoutGlobalScopes()->count());
    }

    public function test_batal_mengembalikan_nominal_dan_tidak_bisa_dua_kali(): void
    {
        [$c, $asal, $tujuan] = $this->dua();
        $this->kirim($c, $asal, $tujuan, '300000');
        $id = (int) BudgetTransfer::withoutGlobalScopes()->value('id');

        $this->as($this->owner, $c)->post(route('web.ledger.budget-transfers.cancel', $id))->assertSessionHas('success');
        $this->assertDatabaseHas('budgets', ['id' => $asal, 'nominal' => 1000000]);
        $this->assertDatabaseHas('budgets', ['id' => $tujuan, 'nominal' => 200000]);
        $this->assertDatabaseHas('budget_transfers', ['id' => $id, 'status' => 'batal']);

        $this->as($this->owner, $c)->post(route('web.ledger.budget-transfers.cancel', $id))->assertSessionHas('error');
        $this->assertDatabaseHas('budgets', ['id' => $asal, 'nominal' => 1000000]);
    }

    public function test_batal_ditolak_bila_anggaran_tujuan_sudah_berkurang(): void
    {
        [$c, $asal, $tujuan] = $this->dua();
        $this->kirim($c, $asal, $tujuan, '300000');
        $id = (int) BudgetTransfer::withoutGlobalScopes()->value('id');
        Budget::withoutGlobalScopes()->whereKey($tujuan)->update(['nominal' => 100000]);

        $this->as($this->owner, $c)->post(route('web.ledger.budget-transfers.cancel', $id))->assertSessionHas('error');
        $this->assertDatabaseHas('budget_transfers', ['id' => $id, 'status' => 'aktif']);
        $this->assertDatabaseHas('budgets', ['id' => $asal, 'nominal' => 700000]);
    }
}
