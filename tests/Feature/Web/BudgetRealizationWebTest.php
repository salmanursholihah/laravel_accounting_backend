<?php

namespace Tests\Feature\Web;

use App\Models\Budget;
use App\Models\BudgetRequest;
use App\Models\BudgetRequestItem;
use App\Models\Company;
use App\Models\Division;
use App\Models\User;
use App\Services\Ledger\Budgets\BudgetPlanRealization;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * B30 tahap 3: ringkasan realisasi RAB Tahunan, perbandingan item RAB Bulanan dengan RAB, serta Monitor Anggaran (filter divisi, kolom Di luar RAB,
 * RAB Bulanan menunggu). Butuh MySQL. Jalankan: php artisan test --filter=BudgetRealizationWebTest
 */
class BudgetRealizationWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    /** @return array{c:Company,div:int,admin:User,akun:int,plan:int,laptop:int,servis:int} RAB Tahunan 2027 final: Laptop 2 x 10.000.000 dan Servis AC 1 x 500.000 (total 20.500.000). */
    private function siap(): array
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $div = (int) $this->in($c, fn () => Division::create(['kode' => 'WEB', 'nama' => 'Web Development', 'is_aktif' => true]))->id;
        $admin = $this->anggota($c, 'Admin');
        DB::table('company_users')->where('company_id', $c->id)->where('user_id', $admin->id)->update(['division_id' => $div]);

        $this->as($admin, $c)->post(route('web.ledger.budget-plans.store'), [
            'tahun' => 2027, 'cadangan_persen' => '10', 'aksi' => 'ajukan',
            'items' => [
                ['kategori' => 'Hardware', 'uraian' => 'Laptop', 'volume' => '2', 'satuan' => 'Unit', 'harga_satuan' => '10000000'],
                ['kategori' => 'Maintenance', 'uraian' => 'Servis AC', 'volume' => '1', 'satuan' => 'Kali', 'harga_satuan' => '500000'],
            ],
        ])->assertSessionHasNoErrors();
        $plan = (int) BudgetRequest::withoutGlobalScopes()->orderByDesc('id')->value('id');
        $ids = BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $plan)->orderBy('urut')->pluck('id');
        $rows = [];
        foreach ($ids as $i => $id) {
            $rows[$i] = ['id' => $id, 'account_id' => $akun];
        }
        $this->as($this->owner, $c)->put(route('web.ledger.budget-plans.assign', $plan), ['akun' => $rows])->assertSessionHas('success');
        $this->as($this->owner, $c)->post(route('web.ledger.budget-requests.approve', $plan))->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $plan, 'status' => 'disetujui']);

        return ['c' => $c, 'div' => $div, 'admin' => $admin, 'akun' => $akun, 'plan' => $plan, 'laptop' => (int) $ids[0], 'servis' => (int) $ids[1]];
    }

    private function payload(array $s, array $over = []): array
    {
        return array_merge(['division_id' => $s['div'], 'tahun' => 2027, 'bulan' => 3, 'aksi' => 'simpan', 'plan' => [
            $s['laptop'] => ['pilih' => '1', 'volume' => '1', 'harga_satuan' => '9000000'],
        ]], $over);
    }

    private function simpan(array $s, array $over = [])
    {
        return $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-monthly.store'), $this->payload($s, $over));
    }

    private function terakhir(): int
    {
        return (int) BudgetRequest::withoutGlobalScopes()->where('jenis', 'bulanan')->orderByDesc('id')->value('id');
    }

    private function setuju(array $s, User $u, int $id)
    {
        return $this->as($u, $s['c'])->post(route('web.ledger.budget-requests.approve', $id));
    }

    /** Akuntan lalu Owner menyetujui sampai final. */
    private function setujuFinal(array $s, User $akuntan, int $id): void
    {
        $this->setuju($s, $akuntan, $id)->assertSessionHas('success');
        $this->setuju($s, $this->owner, $id)->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'disetujui']);
    }

    /** Ajukan RAB Bulanan berisi satu item di luar RAB, lengkapi kode akunnya sebagai Akuntan, lalu kembalikan id-nya (status menunggu). */
    private function luarRab(array $s, User $akuntan, int $bulan, string $uraian, string $volume, string $harga): int
    {
        $this->simpan($s, ['plan' => [], 'bulan' => $bulan, 'aksi' => 'ajukan', 'items' => [
            ['kategori' => 'Lain-lain', 'uraian' => $uraian, 'volume' => $volume, 'satuan' => 'Pcs', 'harga_satuan' => $harga],
        ]])->assertSessionHasNoErrors();
        $id = $this->terakhir();
        $itemId = (int) BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->value('id');
        $this->as($akuntan, $s['c'])->put(route('web.ledger.budget-plans.assign', $id), ['akun' => [['id' => $itemId, 'account_id' => $s['akun']]]])->assertSessionHas('success');

        return $id;
    }

    private function eq(string $expected, ?string $actual): void
    {
        $this->assertNotNull($actual, "diharapkan {$expected}, dapat null");
        $this->assertSame(0, bccomp($expected, $actual, 4), "diharapkan {$expected}, dapat {$actual}");
    }

    /** @return array<string,mixed> */
    private function plan(array $s): array
    {
        return $this->in($s['c'], fn () => app(BudgetPlanRealization::class)->forPlan(BudgetRequest::query()->findOrFail($s['plan'])));
    }

    /** @return array<string,mixed> */
    private function banding(array $s, int $id): array
    {
        return $this->in($s['c'], fn () => app(BudgetPlanRealization::class)->forMonthly(BudgetRequest::query()->findOrFail($id)));
    }

    public function test_ringkasan_realisasi_mengikuti_status_rab_bulanan(): void
    {
        $s = $this->siap();
        $akuntan = $this->anggota($s['c'], 'Akuntan'); // ada Akuntan: RAB Bulanan tetap menunggu sebelum Owner
        $r = $this->plan($s);
        $this->eq('20500000', $r['rab_total']);
        $this->eq('20500000', $r['sisa_nilai']);
        $this->assertSame(2, $r['sisa_item']);
        $this->assertSame(0, $r['diajukan_item']);
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-requests.show', $s['plan']))->assertOk()
            ->assertSee('Realisasi RAB Bulanan')->assertSee('Belum diajukan bulanan');

        // draft belum mengunci item
        $this->simpan($s)->assertSessionHasNoErrors();
        $a = $this->terakhir();
        $this->assertSame(2, $this->plan($s)['sisa_item']);

        // diajukan = menunggu
        $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-requests.submit', $a))->assertSessionHas('success');
        $r = $this->plan($s);
        $this->assertSame(1, $r['diajukan_item']);
        $this->assertSame(1, $r['menunggu_item']);
        $this->assertSame(1, $r['sisa_item']);
        $this->eq('9000000', $r['menunggu_nilai']);
        $this->eq('20000000', $r['diajukan_rab']);
        $this->eq('-11000000', $r['selisih']);
        $this->eq('500000', $r['sisa_nilai']);
        $this->assertSame('menunggu', $r['pakai'][$s['laptop']]['status']);
        $this->assertSame(3, $r['pakai'][$s['laptop']]['bulan']);
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-requests.show', $s['plan']))->assertOk()->assertSee('Diajukan di RAB Bulanan');

        // disetujui
        $this->setujuFinal($s, $akuntan, $a);
        $r = $this->plan($s);
        $this->assertSame(1, $r['disetujui_item']);
        $this->assertSame(0, $r['menunggu_item']);
        $this->eq('9000000', $r['disetujui_nilai']);

        // ditolak melepas item kembali ke sisa
        $this->simpan($s, ['bulan' => 4, 'aksi' => 'ajukan', 'plan' => [$s['servis'] => ['pilih' => '1']]])->assertSessionHasNoErrors();
        $b = $this->terakhir();
        $this->assertSame(0, $this->plan($s)['sisa_item']);
        $this->as($akuntan, $s['c'])->post(route('web.ledger.budget-requests.reject', $b), ['alasan' => 'Tunda'])->assertSessionHas('success');
        $r = $this->plan($s);
        $this->assertSame(1, $r['sisa_item']);
        $this->assertSame(1, $r['diajukan_item']);
        $this->assertSame(0, $r['menunggu_item']);
        $this->eq('500000', $r['sisa_nilai']);

        // perbandingan: laptop 9 juta lebih kecil dari RAB 20 juta
        $m = $this->banding($s, $a);
        $this->assertFalse($m['rows'][0]['lebih']);
        $this->assertFalse($m['rows'][0]['sama']);
    }

    public function test_total_di_luar_rab_dibedakan_menunggu_dan_disetujui_dan_ditolak_tidak_dihitung(): void
    {
        $s = $this->siap();
        $akuntan = $this->anggota($s['c'], 'Akuntan');

        $a = $this->luarRab($s, $akuntan, 3, 'Kabel HDMI', '3', '100000');
        $r = $this->plan($s);
        $this->assertSame(1, $r['luar_item']);
        $this->eq('300000', $r['luar_menunggu']);
        $this->eq('0', $r['luar_disetujui']);
        $this->as($akuntan, $s['c'])->get(route('web.ledger.budget-requests.show', $s['plan']))->assertOk()->assertSee('Di luar RAB (tahun 2027)');

        $this->setujuFinal($s, $akuntan, $a);
        $r = $this->plan($s);
        $this->eq('300000', $r['luar_disetujui']);
        $this->eq('0', $r['luar_menunggu']);

        $b = $this->luarRab($s, $akuntan, 5, 'Mouse', '1', '50000');
        $this->eq('350000', $this->plan($s)['luar_nilai']);
        $this->as($akuntan, $s['c'])->post(route('web.ledger.budget-requests.reject', $b), ['alasan' => 'Tidak perlu'])->assertSessionHas('success');
        $r = $this->plan($s);
        $this->assertSame(1, $r['luar_item']); // yang ditolak tidak dihitung
        $this->eq('300000', $r['luar_nilai']);
    }

    public function test_perbandingan_menandai_item_yang_lebih_besar_dari_rab(): void
    {
        $s = $this->siap();
        $this->simpan($s, ['plan' => [
            $s['laptop'] => ['pilih' => '1', 'volume' => '2', 'harga_satuan' => '11000000'], // 22 juta vs RAB 20 juta
            $s['servis'] => ['pilih' => '1'],                                                // sama dengan RAB
        ]])->assertSessionHasNoErrors();
        $id = $this->terakhir();

        $m = $this->banding($s, $id);
        $this->assertCount(2, $m['rows']);
        $this->assertTrue($m['rows'][0]['lebih']);
        $this->eq('2000000', $m['rows'][0]['selisih']);
        $this->assertTrue($m['rows'][1]['sama']);
        $this->assertTrue($m['ada_lebih']);
        $this->eq('20500000', $m['rab_total']);
        $this->eq('22500000', $m['aktual_total']);
        $this->eq('2000000', $m['selisih_total']);
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-requests.show', $id))->assertOk()
            ->assertSee('Perbandingan dengan RAB Tahunan')->assertSee('Lebih besar dari RAB')->assertSee('Sama dengan RAB');
    }

    public function test_monitor_filter_divisi_rab_menunggu_dan_di_luar_rab(): void
    {
        $s = $this->siap();
        $akuntan = $this->anggota($s['c'], 'Akuntan');
        $this->in($s['c'], fn () => Division::create(['kode' => 'HR', 'nama' => 'Human Resource', 'is_aktif' => true]));
        $hr = (int) DB::table('divisions')->where('company_id', $s['c']->id)->where('kode', 'HR')->value('id');
        $this->in($s['c'], fn () => Budget::create([
            'nama' => 'RAB 2027 - Human Resource', 'tahun' => 2027, 'account_id' => $s['akun'], 'periode' => 3, 'nominal' => '777000', 'is_aktif' => true,
            'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]));

        $this->simpan($s, ['aksi' => 'ajukan'])->assertSessionHasNoErrors();
        $this->setujuFinal($s, $akuntan, $this->terakhir()); // WEB: 9.000.000 di bulan 3

        $buka = fn (array $q) => $this->as($this->owner, $s['c'])->get(route('web.ledger.budget-monitor', $q + ['tahun' => 2027]))->assertOk();
        $row = fn (array $q) => collect($buka($q)->viewData('rows'))->firstWhere('kode', '6-100');

        // filter divisi memilih anggaran divisi itu saja
        $this->eq('9000000', $row(['divisi' => $s['div']])['anggaran']);
        $this->eq('777000', $row(['divisi' => $hr])['anggaran']);
        $this->eq('9777000', $row([])['anggaran']);
        $this->assertSame('RAB 2027 - Web Development', $buka(['divisi' => $s['div']])->viewData('f')['nama']);
        $buka(['divisi' => $s['div']])->assertSee('Divisi WEB - Web Development');

        // RAB Bulanan menunggu: ditambahkan (bukan mengganti) dan hanya muncul untuk divisinya
        $this->simpan($s, ['bulan' => 4, 'aksi' => 'ajukan', 'plan' => [$s['servis'] => ['pilih' => '1']]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('budget_requests', ['jenis' => 'bulanan', 'bulan' => 4, 'status' => 'menunggu']);
        $w = $row(['divisi' => $s['div']]);
        $this->eq('500000', $w['pengajuan']);
        $this->eq('9500000', $w['proyeksi']);
        $this->eq('9000000', $w['anggaran']); // belum berubah sebelum final
        $this->assertNull($row(['divisi' => $hr])['pengajuan']);
        $this->eq('500000', $row([])['pengajuan']);
        $buka(['divisi' => $s['div']])->assertSee('RAB menunggu')->assertSee('Jika disetujui');

        // di luar RAB (disetujui) ditandai, dan ikut di Anggaran
        $this->assertNull($row(['divisi' => $s['div']])['luar']);
        $this->setujuFinal($s, $akuntan, $this->luarRab($s, $akuntan, 5, 'Kabel HDMI', '3', '123000'));
        $w = $row(['divisi' => $s['div']]);
        $this->eq('369000', $w['luar']);
        $this->eq('9369000', $w['anggaran']);
        $this->eq('369000', $row(['nama' => 'RAB 2027 - Web Development'])['luar']);
        $this->eq('369000', $row([])['luar']);
        $this->assertNull($row(['divisi' => $hr])['luar']);
        $buka(['divisi' => $s['div']])->assertSee('Di luar RAB');

        // rentang bulan: bulan 5 di luar rentang 1-4
        $w = $row(['divisi' => $s['div'], 'dari' => 1, 'sampai' => 4]);
        $this->assertNull($w['luar']);
        $this->eq('9000000', $w['anggaran']);
        $this->eq('500000', $w['pengajuan']);
    }

    public function test_monitor_divisi_perusahaan_lain_atau_tidak_valid_ditolak(): void
    {
        $c1 = $this->company();
        $c2 = $this->company();
        $lain = (int) $this->in($c2, fn () => Division::create(['kode' => 'X', 'nama' => 'Divisi Lain', 'is_aktif' => true]))->id;

        $this->as($this->owner, $c1)->get(route('web.ledger.budget-monitor', ['divisi' => $lain]))->assertSessionHasErrors('divisi');
        $this->as($this->owner, $c1)->get(route('web.ledger.budget-monitor', ['divisi' => 'abc']))->assertSessionHasErrors('divisi');
        $this->as($this->owner, $c1)->get(route('web.ledger.budget-monitor'))->assertOk()->assertDontSee('Divisi Lain');
    }

    public function test_tamu_dan_role_tanpa_hak_tidak_melihat_monitor_divisi(): void
    {
        $this->get(route('web.ledger.budget-monitor', ['divisi' => 1]))->assertRedirect(route('web.login'));
        $c = $this->company();
        $this->as($this->anggota($c, 'Kasir'), $c)->get(route('web.ledger.budget-monitor', ['divisi' => 1]))->assertForbidden();
    }

    public function test_ringkasan_realisasi_hanya_untuk_rab_tahunan_yang_sudah_final(): void
    {
        $c = $this->company();
        $div = (int) $this->in($c, fn () => Division::create(['kode' => 'HR', 'nama' => 'Human Resource', 'is_aktif' => true]))->id;
        $this->as($this->owner, $c)->post(route('web.ledger.budget-plans.store'), [
            'division_id' => $div, 'tahun' => 2027, 'cadangan_persen' => '10', 'aksi' => 'simpan',
            'items' => [['kategori' => 'Hardware', 'uraian' => 'Printer', 'volume' => '1', 'satuan' => 'Unit', 'harga_satuan' => '2000000']],
        ])->assertSessionHasNoErrors();
        $id = (int) BudgetRequest::withoutGlobalScopes()->where('jenis', 'tahunan')->value('id');

        $this->as($this->owner, $c)->get(route('web.ledger.budget-requests.show', $id))->assertOk()->assertDontSee('Realisasi RAB Bulanan');
    }
}
