<?php

namespace Tests\Feature\Web;

use App\Models\Budget;
use App\Models\BudgetRequest;
use App\Models\BudgetRequestItem;
use App\Models\Company;
use App\Models\Division;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Revisi RAB Tahunan final (B30 tahap 5): item terkunci, pemindahan RAB Bulanan, RAB lama jadi arsip. Butuh MySQL. Jalankan: php artisan test --filter=BudgetPlanRevisionWebTest */
class BudgetPlanRevisionWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    /** @return array{c:Company,div:int,admin:User,akuntan:User,akun:int,plan:int,laptop:int,servis:int} RAB Tahunan 2027 final; Akuntan ada sesudahnya, jadi dokumen berikutnya menunggu Akuntan. */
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

        $akuntan = $this->anggota($c, 'Akuntan');

        return ['c' => $c, 'div' => $div, 'admin' => $admin, 'akuntan' => $akuntan, 'akun' => $akun, 'plan' => $plan, 'laptop' => (int) $ids[0], 'servis' => (int) $ids[1]];
    }

    private function buatRevisi(array $s, ?int $dari = null, ?User $by = null): int
    {
        $this->as($by ?? $s['admin'], $s['c'])->post(route('web.ledger.budget-plans.revise', $dari ?? $s['plan']))->assertSessionHasNoErrors();

        return (int) BudgetRequest::withoutGlobalScopes()->whereNotNull('revisi_dari_id')->orderByDesc('id')->value('id');
    }

    /** Item revisi sebagai baris form (untuk PUT ubah). @return list<array<string,mixed>> */
    private function rows(int $id): array
    {
        return BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->orderBy('urut')->get()->map(fn ($i) => [
            'id' => $i->id, 'kategori' => $i->kategori, 'uraian' => $i->uraian, 'spesifikasi' => (string) $i->spesifikasi, 'volume' => (string) $i->volume,
            'satuan' => (string) $i->satuan, 'harga_satuan' => (string) $i->harga_satuan, 'bulan_rencana' => '', 'sumber_harga' => '', 'is_online' => '',
        ])->all();
    }

    private function ubah(array $s, int $rev, array $items, string $aksi = 'simpan')
    {
        return $this->as($s['admin'], $s['c'])->put(route('web.ledger.budget-plans.update', $rev), ['tahun' => 2027, 'cadangan_persen' => '10', 'aksi' => $aksi, 'items' => $items]);
    }

    private function item(int $planId, string $uraian): BudgetRequestItem
    {
        return BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $planId)->where('uraian', $uraian)->firstOrFail();
    }

    private function bulanan(array $s, array $plan, int $bulan = 3, string $aksi = 'simpan'): int
    {
        $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-monthly.store'), ['division_id' => $s['div'], 'tahun' => 2027, 'bulan' => $bulan, 'aksi' => $aksi, 'plan' => $plan])
            ->assertSessionHasNoErrors();

        return (int) BudgetRequest::withoutGlobalScopes()->where('jenis', 'bulanan')->orderByDesc('id')->value('id');
    }

    /** Akuntan melengkapi kode akun dan menyetujui, lalu Owner menyetujui final. */
    private function finalkan(array $s, int $id)
    {
        $rows = [];
        foreach (BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->orderBy('urut')->pluck('id') as $i => $itemId) {
            $rows[$i] = ['id' => $itemId, 'account_id' => $s['akun']];
        }
        $this->as($s['akuntan'], $s['c'])->put(route('web.ledger.budget-plans.assign', $id), ['akun' => $rows]);
        $this->as($s['akuntan'], $s['c'])->post(route('web.ledger.budget-requests.approve', $id));

        return $this->as($this->owner, $s['c'])->post(route('web.ledger.budget-requests.approve', $id));
    }

    public function test_tamu_dan_role_tanpa_hak_tidak_bisa_membuat_revisi(): void
    {
        $s = $this->siap();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->post(route('web.ledger.budget-plans.revise', $s['plan']))->assertRedirect(route('web.login'));
        $this->as($this->anggota($s['c'], 'Kasir'), $s['c'])->post(route('web.ledger.budget-plans.revise', $s['plan']))->assertForbidden();
        $this->assertSame(0, BudgetRequest::withoutGlobalScopes()->whereNotNull('revisi_dari_id')->count());
    }

    public function test_revisi_menyalin_item_dan_rab_lama_tetap_berlaku_selama_revisi_belum_final(): void
    {
        $s = $this->siap();
        $rev = $this->buatRevisi($s);

        $this->assertDatabaseHas('budget_requests', ['id' => $rev, 'jenis' => 'tahunan', 'status' => 'draft', 'revisi_dari_id' => $s['plan'], 'revisi_ke' => 1, 'division_id' => $s['div'], 'tahun' => 2027, 'total' => 22550000]);
        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $rev, 'uraian' => 'Laptop', 'sumber_item_id' => $s['laptop'], 'account_id' => $s['akun'], 'jumlah' => 20000000]);
        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $rev, 'uraian' => 'Servis AC', 'sumber_item_id' => $s['servis']]);
        $this->assertDatabaseHas('budget_requests', ['id' => $s['plan'], 'status' => 'disetujui', 'digantikan_oleh_id' => null]);
        $this->assertStringContainsString('Revisi 1', (string) BudgetRequest::withoutGlobalScopes()->whereKey($rev)->value('judul'));

        // RAB lama masih jadi acuan: RAB Bulanan masih bisa dibuat darinya.
        $this->bulanan($s, [$s['laptop'] => ['pilih' => '1']]);
        $this->assertDatabaseHas('budget_requests', ['jenis' => 'bulanan', 'rab_tahunan_id' => $s['plan']]);
    }

    public function test_hanya_rab_final_berlaku_yang_direvisi_dan_hanya_satu_revisi(): void
    {
        $s = $this->siap();
        $rev = $this->buatRevisi($s);

        $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-plans.revise', $s['plan']))->assertSessionHas('error'); // revisi sudah ada
        $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-plans.revise', $rev))->assertSessionHas('error'); // revisi belum final
        $this->assertSame(1, BudgetRequest::withoutGlobalScopes()->whereNotNull('revisi_dari_id')->count());

        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-requests.show', $s['plan']))->assertOk()->assertSee('sedang berjalan');
    }

    public function test_tombol_revisi_tampil_hanya_pada_rab_berlaku_bagi_yang_berhak(): void
    {
        $s = $this->siap();
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-requests.show', $s['plan']))->assertOk()->assertSee('Buat revisi RAB Tahunan');
        $this->as($this->anggota($s['c'], 'Kasir'), $s['c'])->get(route('web.ledger.budget-requests.show', $s['plan']))->assertForbidden();

        $rev = $this->buatRevisi($s);
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-requests.show', $s['plan']))->assertOk()->assertDontSee('Buat revisi RAB Tahunan');
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-plans.edit', $rev))->assertOk()->assertSee('Revisi ke-1');
    }

    public function test_item_yang_sudah_dipakai_bulanan_terkunci_di_revisi(): void
    {
        $s = $this->siap();
        $this->bulanan($s, [$s['laptop'] => ['pilih' => '1']], 3, 'ajukan'); // menunggu Akuntan: laptop terkunci
        $rev = $this->buatRevisi($s);
        $rows = $this->rows($rev);

        $tanpaLaptop = array_values(array_filter($rows, fn ($r) => $r['uraian'] !== 'Laptop'));
        $this->ubah($s, $rev, $tanpaLaptop)->assertSessionHasErrors('form');

        $harga = $rows;
        $harga[0]['harga_satuan'] = '12000000';
        $this->ubah($s, $rev, $harga)->assertSessionHasErrors('form');

        $volume = $rows;
        $volume[0]['volume'] = '3';
        $this->ubah($s, $rev, $volume)->assertSessionHasErrors('form');

        $nama = $rows;
        $nama[0]['uraian'] = 'Laptop Pro';
        $this->ubah($s, $rev, $nama)->assertSessionHasErrors('form');

        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $rev, 'uraian' => 'Laptop', 'volume' => 2, 'harga_satuan' => 10000000]); // semua penolakan membatalkan perubahan

        // Item lain dan catatan di item terkunci bebas diubah.
        $ok = $rows;
        $ok[0]['spesifikasi'] = 'RAM 32GB';
        $ok[1]['harga_satuan'] = '600000';
        $ok[] = ['kategori' => 'Peripheral', 'uraian' => 'Monitor', 'spesifikasi' => '', 'volume' => '2', 'satuan' => 'Unit', 'harga_satuan' => '2000000', 'bulan_rencana' => '', 'sumber_harga' => '', 'is_online' => ''];
        $this->ubah($s, $rev, $ok)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $rev, 'uraian' => 'Servis AC', 'harga_satuan' => 600000]);
        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $rev, 'uraian' => 'Monitor', 'jumlah' => 4000000]);
        $this->assertSame($s['laptop'], (int) $this->item($rev, 'Laptop')->sumber_item_id);
    }

    public function test_item_tanpa_pemakaian_bebas_dihapus_di_revisi(): void
    {
        $s = $this->siap();
        $rev = $this->buatRevisi($s);
        $this->ubah($s, $rev, array_values(array_filter($this->rows($rev), fn ($r) => $r['uraian'] !== 'Servis AC')))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('budget_request_items', ['budget_request_id' => $rev, 'uraian' => 'Servis AC']);
        $this->assertDatabaseHas('budget_requests', ['id' => $rev, 'total' => 22000000]);
    }

    public function test_revisi_final_menggantikan_rab_lama_dan_memindahkan_rab_bulanan(): void
    {
        $s = $this->siap();
        $a = $this->bulanan($s, [$s['laptop'] => ['pilih' => '1', 'volume' => '1', 'harga_satuan' => '9000000']], 3, 'ajukan'); // menunggu: laptop terkunci
        $rev = $this->buatRevisi($s);
        $rows = $this->rows($rev);
        $rows[1]['harga_satuan'] = '600000';
        $rows[] = ['kategori' => 'Peripheral', 'uraian' => 'Monitor', 'spesifikasi' => '', 'volume' => '2', 'satuan' => 'Unit', 'harga_satuan' => '2000000', 'bulan_rencana' => '', 'sumber_harga' => '', 'is_online' => ''];
        $this->ubah($s, $rev, $rows, 'ajukan')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('budget_requests', ['id' => $rev, 'status' => 'menunggu']);
        $this->assertDatabaseHas('budget_requests', ['id' => $s['plan'], 'digantikan_oleh_id' => null]);

        $this->finalkan($s, $rev)->assertSessionHas('success');

        $this->assertDatabaseHas('budget_requests', ['id' => $rev, 'status' => 'disetujui']);
        $this->assertDatabaseHas('budget_requests', ['id' => $s['plan'], 'status' => 'disetujui', 'digantikan_oleh_id' => $rev]); // arsip
        $laptopBaru = (int) $this->item($rev, 'Laptop')->id;
        $this->assertDatabaseHas('budget_requests', ['id' => $a, 'rab_tahunan_id' => $rev, 'status' => 'menunggu']);
        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $a, 'plan_item_id' => $laptopBaru, 'claim_item_id' => $laptopBaru]);
        $this->assertSame(0, Budget::withoutGlobalScopes()->count()); // revisi tidak menyentuh Anggaran

        // Acuan baru: item terpakai tetap tidak bisa diajukan lagi, item baru bisa.
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-monthly.create', ['division_id' => $s['div'], 'tahun' => 2027]))->assertOk()->assertSee('Monitor');
        $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-monthly.store'), ['division_id' => $s['div'], 'tahun' => 2027, 'bulan' => 4, 'plan' => [$laptopBaru => ['pilih' => '1']]])->assertSessionHasErrors('form');
        $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-monthly.store'), ['division_id' => $s['div'], 'tahun' => 2027, 'bulan' => 4, 'plan' => [$s['servis'] => ['pilih' => '1']]])->assertSessionHasErrors('form'); // item RAB lama tidak lagi acuan
        $this->bulanan($s, [(int) $this->item($rev, 'Monitor')->id => ['pilih' => '1']], 4);

        // Setelah RAB Bulanan lama disetujui, ringkasan RAB Tahunan baru menghitungnya.
        $this->finalkan($s, $a)->assertSessionHas('success');
        $this->assertDatabaseHas('budgets', ['account_id' => $s['akun'], 'periode' => 3, 'nominal' => 9000000]);
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-requests.show', $rev))->assertOk()->assertSee('Realisasi RAB Bulanan');
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-requests.show', $s['plan']))->assertOk()->assertSee('digantikan')->assertDontSee('Buat revisi RAB Tahunan');
    }

    public function test_revisi_ditolak_tidak_mengubah_rab_lama(): void
    {
        $s = $this->siap();
        $rev = $this->buatRevisi($s);
        $this->ubah($s, $rev, $this->rows($rev), 'ajukan')->assertSessionHasNoErrors();
        $this->as($s['akuntan'], $s['c'])->post(route('web.ledger.budget-requests.reject', $rev), ['alasan' => 'Harga terlalu tinggi']);

        $this->assertDatabaseHas('budget_requests', ['id' => $rev, 'status' => 'ditolak']);
        $this->assertDatabaseHas('budget_requests', ['id' => $s['plan'], 'status' => 'disetujui', 'digantikan_oleh_id' => null]);
        $this->bulanan($s, [$s['laptop'] => ['pilih' => '1']]); // RAB lama masih acuan
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-plans.edit', $rev))->assertOk(); // revisi yang ditolak masih bisa diubah
        $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-plans.revise', $s['plan']))->assertSessionHas('error'); // tetap satu revisi
    }

    public function test_pemakaian_baru_saat_revisi_menunggu_membatalkan_finalisasi_bila_item_sudah_dibuang(): void
    {
        $s = $this->siap();
        $rev = $this->buatRevisi($s);
        $this->ubah($s, $rev, array_values(array_filter($this->rows($rev), fn ($r) => $r['uraian'] !== 'Laptop')), 'ajukan')->assertSessionHasNoErrors(); // laptop belum terpakai: boleh dibuang
        $a = $this->bulanan($s, [$s['laptop'] => ['pilih' => '1']], 3, 'ajukan'); // RAB lama masih acuan: laptop kini terkunci

        $this->finalkan($s, $rev);

        $this->assertDatabaseHas('budget_requests', ['id' => $rev, 'status' => 'menunggu']); // finalisasi batal seluruhnya
        $this->assertDatabaseHas('budget_requests', ['id' => $s['plan'], 'digantikan_oleh_id' => null]);
        $this->assertDatabaseHas('budget_requests', ['id' => $a, 'rab_tahunan_id' => $s['plan']]);
        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $a, 'plan_item_id' => $s['laptop'], 'claim_item_id' => $s['laptop']]);
    }

    public function test_rab_bulanan_draft_kehilangan_item_yang_dibuang_di_revisi(): void
    {
        $s = $this->siap();
        $d = $this->bulanan($s, [$s['laptop'] => ['pilih' => '1'], $s['servis'] => ['pilih' => '1']]); // draft: tidak ada kunci
        $this->assertDatabaseHas('budget_requests', ['id' => $d, 'status' => 'draft', 'total' => 20500000]);
        $rev = $this->buatRevisi($s);
        $this->ubah($s, $rev, array_values(array_filter($this->rows($rev), fn ($r) => $r['uraian'] !== 'Servis AC')), 'ajukan')->assertSessionHasNoErrors();

        $this->finalkan($s, $rev)->assertSessionHas('success');

        $this->assertDatabaseHas('budget_requests', ['id' => $d, 'rab_tahunan_id' => $rev, 'status' => 'draft', 'total' => 20000000]);
        $this->assertDatabaseMissing('budget_request_items', ['budget_request_id' => $d, 'uraian' => 'Servis AC']);
        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $d, 'uraian' => 'Laptop', 'plan_item_id' => (int) $this->item($rev, 'Laptop')->id]);
    }

    public function test_revisi_berantai_dan_rab_arsip_tidak_bisa_direvisi(): void
    {
        $s = $this->siap();
        $r1 = $this->buatRevisi($s);
        $this->ubah($s, $r1, $this->rows($r1), 'ajukan')->assertSessionHasNoErrors();
        $this->finalkan($s, $r1)->assertSessionHas('success');

        $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-plans.revise', $s['plan']))->assertSessionHas('error'); // sudah digantikan
        $r2 = $this->buatRevisi($s, $r1);
        $this->assertDatabaseHas('budget_requests', ['id' => $r2, 'revisi_ke' => 2, 'revisi_dari_id' => $r1]);
        $this->ubah($s, $r2, $this->rows($r2), 'ajukan')->assertSessionHasNoErrors(); // tidak bentrok dengan RAB final sebelumnya
        $this->finalkan($s, $r2)->assertSessionHas('success');

        $this->assertDatabaseHas('budget_requests', ['id' => $r1, 'digantikan_oleh_id' => $r2]);
        $this->assertDatabaseHas('budget_requests', ['id' => $r2, 'status' => 'disetujui', 'digantikan_oleh_id' => null]);
        $aktif = BudgetRequest::withoutGlobalScopes()->where('jenis', 'tahunan')->where('division_id', $s['div'])->where('tahun', 2027)->where('status', 'disetujui')->whereNull('digantikan_oleh_id')->count();
        $this->assertSame(1, $aktif);
    }

    public function test_revisi_tidak_lintas_perusahaan_dan_tidak_lintas_divisi(): void
    {
        config(['rab.tahunan.lintas_divisi' => ['Owner']]);
        $s = $this->siap();
        $orang = User::factory()->create()->fresh();
        $lain = $this->company($orang);
        $this->as($orang, $lain)->post(route('web.ledger.budget-plans.revise', $s['plan']))->assertNotFound();

        $fin = (int) $this->in($s['c'], fn () => Division::create(['kode' => 'FIN', 'nama' => 'Keuangan', 'is_aktif' => true]))->id;
        $pak = $this->anggota($s['c'], 'Admin');
        DB::table('company_users')->where('company_id', $s['c']->id)->where('user_id', $pak->id)->update(['division_id' => $fin]);
        $this->as($pak, $s['c'])->post(route('web.ledger.budget-plans.revise', $s['plan']))->assertSessionHas('error'); // bukan divisinya
        $this->assertSame(0, BudgetRequest::withoutGlobalScopes()->whereNotNull('revisi_dari_id')->count());
    }

    public function test_cetak_revisi_dan_arsip_memuat_penanda(): void
    {
        $s = $this->siap();
        $r1 = $this->buatRevisi($s);
        $this->as($this->owner, $s['c'])->get(route('web.ledger.budget-requests.print', $r1))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->ubah($s, $r1, $this->rows($r1), 'ajukan')->assertSessionHasNoErrors();
        $this->finalkan($s, $r1)->assertSessionHas('success');
        $this->as($this->owner, $s['c'])->get(route('web.ledger.budget-requests.print', $s['plan']))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $printer = app(\App\Services\Ledger\Budgets\BudgetRequestPrinter::class);
        $this->in($s['c'], function () use ($printer, $s, $r1) {
            $data = $printer->data(BudgetRequest::query()->findOrFail($r1), $this->owner);
            $this->assertStringContainsString('REVISI KE-1', $data['banner']['teks']);
            $arsip = $printer->data(BudgetRequest::query()->findOrFail($s['plan']), $this->owner);
            $this->assertStringContainsString('DIGANTIKAN', $arsip['banner']['teks']);
        });
    }
}
