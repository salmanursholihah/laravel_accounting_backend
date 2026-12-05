<?php

namespace Tests\Feature\Web;

use App\Models\BudgetRequest;
use App\Models\Company;
use App\Models\Division;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Penjaga ganti nama divisi (B31 batch C). Butuh MySQL. Jalankan: php artisan test --filter=DivisionRenameGuardWebTest */
class DivisionRenameGuardWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function divisi(Company $c): int
    {
        return (int) $this->in($c, fn () => Division::create(['kode' => 'WEB', 'nama' => 'Divisi Web', 'is_aktif' => true]))->id;
    }

    private function bulanan(Company $c, int $div, string $status, string $nomor): void
    {
        $this->in($c, fn () => BudgetRequest::create([
            'nomor' => $nomor, 'judul' => "RAB {$nomor}", 'tahun' => 2027, 'bulan' => 3, 'status' => $status, 'jenis' => BudgetRequest::BULANAN,
            'division_id' => $div, 'cadangan_persen' => 0, 'total' => '1000000', 'ronde' => 1,
        ]));
    }

    private function ubah(Company $c, int $id, string $kode, string $nama)
    {
        return $this->as($this->owner, $c)->put(route('web.settings.divisions.update', $id), ['kode' => $kode, 'nama' => $nama, 'is_aktif' => '1']);
    }

    public function test_nama_bebas_diganti_bila_belum_ada_rab_bulanan(): void
    {
        $c = $this->company();
        $id = $this->divisi($c);

        $this->ubah($c, $id, 'WEB', 'Divisi Digital')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('divisions', ['id' => $id, 'nama' => 'Divisi Digital']);
    }

    public function test_nama_terkunci_bila_ada_rab_bulanan_disetujui_atau_menunggu(): void
    {
        $c = $this->company();
        $id = $this->divisi($c);
        $this->bulanan($c, $id, BudgetRequest::DISETUJUI, 'RB-1');
        $this->bulanan($c, $id, BudgetRequest::MENUNGGU, 'RB-2');

        $this->ubah($c, $id, 'WEB', 'Divisi Digital')->assertSessionHasErrors('form');
        $this->assertDatabaseHas('divisions', ['id' => $id, 'nama' => 'Divisi Web']);
    }

    public function test_kode_dan_status_aktif_tetap_bebas_diubah_walau_nama_terkunci(): void
    {
        $c = $this->company();
        $id = $this->divisi($c);
        $this->bulanan($c, $id, BudgetRequest::DISETUJUI, 'RB-1');

        $this->ubah($c, $id, 'WEB2', 'Divisi Web')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('divisions', ['id' => $id, 'kode' => 'WEB2', 'nama' => 'Divisi Web']);
    }

    public function test_rab_bulanan_draft_atau_ditolak_tidak_mengunci_nama(): void
    {
        $c = $this->company();
        $id = $this->divisi($c);
        $this->bulanan($c, $id, BudgetRequest::DRAFT, 'RB-1');
        $this->bulanan($c, $id, BudgetRequest::DITOLAK, 'RB-2');

        $this->ubah($c, $id, 'WEB', 'Divisi Digital')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('divisions', ['id' => $id, 'nama' => 'Divisi Digital']);
    }
}
