<?php

namespace Tests\Feature\Web;

use App\Models\BudgetDeadlineOpening;
use App\Models\BudgetRequest;
use App\Models\Company;
use App\Models\Division;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Penutupan usulan RAB (B31 tahap 1). "Staf" di tes ini = Admin yang tidak lagi dianggap lintas divisi lewat config,
 * pola yang sama dengan BudgetPlanWebTest. Butuh MySQL. Jalankan: php artisan test --filter=BudgetDeadlineWebTest
 */
class BudgetDeadlineWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        config(['rab.tahunan.lintas_divisi' => ['Owner', 'Akuntan'], 'rab.penutupan.pengelola' => ['Owner']]); // Admin = staf divisi
        Carbon::setTestNow('2026-12-10 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function divisi(Company $c, string $kode = 'WEB'): int
    {
        return (int) $this->in($c, fn () => Division::create(['kode' => $kode, 'nama' => "Divisi {$kode}", 'is_aktif' => true]))->id;
    }

    private function tautkan(Company $c, User $u, int $div): void
    {
        DB::table('company_users')->where('company_id', $c->id)->where('user_id', $u->id)->update(['division_id' => $div]);
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'tahun' => 2027, 'cadangan_persen' => '10', 'aksi' => 'simpan',
            'items' => [['kategori' => 'Hardware', 'uraian' => 'Laptop', 'volume' => '2', 'satuan' => 'Unit', 'harga_satuan' => '10000000']],
        ], $over);
    }

    private function deadline(Company $c, string $tutup, ?string $buka = null, int $tahun = 2027)
    {
        return $this->as($this->owner, $c)->post(route('web.ledger.budget-deadlines.save'), ['tahun' => $tahun, 'buka_pada' => $buka, 'tutup_pada' => $tutup]);
    }

    private function staf(Company $c, int $div): User
    {
        $u = $this->anggota($c, 'Admin');
        $this->tautkan($c, $u, $div);

        return $u;
    }

    public function test_tanpa_deadline_staf_tidak_dibatasi(): void
    {
        $c = $this->company();
        $staf = $this->staf($c, $this->divisi($c));

        $this->as($staf, $c)->post(route('web.ledger.budget-plans.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(1, BudgetRequest::withoutGlobalScopes()->count());
    }

    public function test_sebelum_deadline_staf_boleh_setelahnya_terkunci_buat_ubah_dan_ajukan(): void
    {
        $c = $this->company();
        $staf = $this->staf($c, $this->divisi($c));
        $this->deadline($c, '2026-12-20')->assertSessionHasNoErrors();

        $this->as($staf, $c)->post(route('web.ledger.budget-plans.store'), $this->payload())->assertSessionHasNoErrors();
        $id = (int) BudgetRequest::withoutGlobalScopes()->value('id');

        Carbon::setTestNow('2026-12-21 08:00:00'); // sehari setelah tutup
        $this->as($staf, $c)->post(route('web.ledger.budget-plans.store'), $this->payload())->assertSessionHasErrors('form');
        $this->assertSame(1, BudgetRequest::withoutGlobalScopes()->count());
        $this->as($staf, $c)->put(route('web.ledger.budget-plans.update', $id), $this->payload())->assertSessionHasErrors('form');
        $this->as($staf, $c)->post(route('web.ledger.budget-requests.submit', $id))->assertSessionHas('error');
        $this->assertSame('draft', BudgetRequest::withoutGlobalScopes()->find($id)->status);
    }

    public function test_hari_tutup_masih_terbuka_dan_sebelum_tanggal_buka_terkunci(): void
    {
        $c = $this->company();
        $staf = $this->staf($c, $this->divisi($c));
        $this->deadline($c, '2026-12-10', '2026-12-12')->assertSessionHasErrors('form'); // buka setelah tutup ditolak
        $this->deadline($c, '2026-12-31', '2026-12-15')->assertSessionHasNoErrors();

        $this->as($staf, $c)->post(route('web.ledger.budget-plans.store'), $this->payload())->assertSessionHasErrors('form'); // belum dibuka
        Carbon::setTestNow('2026-12-31 23:00:00');
        $this->as($staf, $c)->post(route('web.ledger.budget-plans.store'), $this->payload())->assertSessionHasNoErrors(); // hari tutup masih boleh
    }

    public function test_owner_dan_akuntan_tidak_pernah_terkunci(): void
    {
        $c = $this->company();
        $div = $this->divisi($c);
        $this->deadline($c, '2026-12-01')->assertSessionHasNoErrors(); // sudah lewat

        $this->as($this->owner, $c)->post(route('web.ledger.budget-plans.store'), $this->payload(['division_id' => $div]))->assertSessionHasNoErrors();
        $this->as($this->anggota($c, 'Akuntan'), $c)->post(route('web.ledger.budget-plans.store'), $this->payload(['division_id' => $div]))->assertSessionHasNoErrors();
        $this->assertSame(2, BudgetRequest::withoutGlobalScopes()->count());
    }

    public function test_deadline_tahun_lain_tidak_memengaruhi(): void
    {
        $c = $this->company();
        $staf = $this->staf($c, $this->divisi($c));
        $this->deadline($c, '2026-12-01', null, 2026)->assertSessionHasNoErrors();

        $this->as($staf, $c)->post(route('web.ledger.budget-plans.store'), $this->payload(['tahun' => 2027]))->assertSessionHasNoErrors();
    }

    public function test_buka_kembali_satu_divisi_dengan_alasan_lalu_dicabut(): void
    {
        $c = $this->company();
        $a = $this->divisi($c, 'AAA');
        $b = $this->divisi($c, 'BBB');
        $stafA = $this->staf($c, $a);
        $stafB = $this->staf($c, $b);
        $this->deadline($c, '2026-12-01')->assertSessionHasNoErrors();

        $tanpaAlasan = ['division_id' => $a, 'tahun' => 2027, 'sampai' => '2026-12-15', 'alasan' => ''];
        $this->as($this->owner, $c)->post(route('web.ledger.budget-deadlines.reopen'), $tanpaAlasan)->assertSessionHasErrors('alasan');
        $this->as($this->owner, $c)->post(route('web.ledger.budget-deadlines.reopen'), ['alasan' => 'Revisi permintaan direksi', 'sampai' => '2026-12-05'] + $tanpaAlasan)->assertSessionHasErrors('form'); // tanggal lampau

        $this->as($this->owner, $c)->post(route('web.ledger.budget-deadlines.reopen'), ['alasan' => 'Revisi permintaan direksi'] + $tanpaAlasan)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('budget_deadline_openings', ['division_id' => $a, 'tahun' => 2027, 'alasan' => 'Revisi permintaan direksi']);

        $this->as($stafA, $c)->post(route('web.ledger.budget-plans.store'), $this->payload())->assertSessionHasNoErrors();
        $this->as($stafB, $c)->post(route('web.ledger.budget-plans.store'), $this->payload())->assertSessionHasErrors('form'); // divisi lain tetap terkunci

        Carbon::setTestNow('2026-12-16 08:00:00'); // lewat batas pembukaan kembali
        $this->as($stafA, $c)->post(route('web.ledger.budget-plans.store'), $this->payload())->assertSessionHasErrors('form');

        Carbon::setTestNow('2026-12-10 09:00:00');
        $o = BudgetDeadlineOpening::withoutGlobalScopes()->first();
        $this->as($this->owner, $c)->delete(route('web.ledger.budget-deadlines.revoke', $o->id))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('budget_deadline_openings', ['id' => $o->id]);
        $this->as($stafA, $c)->post(route('web.ledger.budget-plans.store'), $this->payload())->assertSessionHasErrors('form');
    }

    public function test_hanya_pengelola_yang_boleh_mengatur_dan_membuka_halaman(): void
    {
        $c = $this->company();
        $staf = $this->staf($c, $this->divisi($c));

        $this->get(route('web.ledger.budget-deadlines.index'))->assertRedirect(route('web.login'));
        $this->as($staf, $c)->get(route('web.ledger.budget-deadlines.index'))->assertForbidden();
        $this->as($staf, $c)->post(route('web.ledger.budget-deadlines.save'), ['tahun' => 2027, 'tutup_pada' => '2026-12-31'])->assertForbidden();
        $this->assertDatabaseCount('budget_deadlines', 0);

        $this->deadline($c, '2026-12-31', '2026-12-01')->assertSessionHasNoErrors();
        $this->deadline($c, '2027-01-15', '2026-12-01')->assertSessionHasNoErrors(); // ubah tahun yang sama, bukan baris baru
        $this->assertDatabaseCount('budget_deadlines', 1);
        $this->assertDatabaseHas('budget_deadlines', ['company_id' => $c->id, 'tahun' => 2027, 'tutup_pada' => '2027-01-15']);
        $this->as($this->owner, $c)->get(route('web.ledger.budget-deadlines.index'))->assertOk()->assertSee('2027');
    }
}
