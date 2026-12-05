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

/** RAB Bulanan (B30 tahap 2): item RAB Tahunan sekali pakai, item di luar RAB, persetujuan, dan penambahan ke Anggaran. Butuh MySQL. Jalankan: php artisan test --filter=BudgetMonthlyWebTest */
class BudgetMonthlyWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    /** @return array{c:Company,div:int,admin:User,akun:int,plan:int,laptop:int,servis:int} Perusahaan dengan RAB Tahunan 2027 yang sudah final (tanpa Akuntan, jadi Owner yang melengkapi kode akun). */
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

    private function simpan(array $s, array $over = [], ?User $by = null)
    {
        return $this->as($by ?? $s['admin'], $s['c'])->post(route('web.ledger.budget-monthly.store'), $this->payload($s, $over));
    }

    private function terakhir(): int
    {
        return (int) BudgetRequest::withoutGlobalScopes()->where('jenis', 'bulanan')->orderByDesc('id')->value('id');
    }

    private function setuju(array $s, User $u, int $id)
    {
        return $this->as($u, $s['c'])->post(route('web.ledger.budget-requests.approve', $id));
    }

    public function test_tanpa_rab_tahunan_final_tidak_bisa_membuat_rab_bulanan(): void
    {
        $c = $this->company();
        $div = (int) $this->in($c, fn () => Division::create(['kode' => 'FIN', 'nama' => 'Keuangan', 'is_aktif' => true]))->id;
        $admin = $this->anggota($c, 'Admin');
        DB::table('company_users')->where('company_id', $c->id)->where('user_id', $admin->id)->update(['division_id' => $div]);

        $this->as($admin, $c)->post(route('web.ledger.budget-monthly.store'), ['division_id' => $div, 'tahun' => 2027, 'bulan' => 3, 'plan' => [1 => ['pilih' => '1']]])->assertSessionHasErrors('form');
        $this->assertSame(0, BudgetRequest::withoutGlobalScopes()->where('jenis', 'bulanan')->count());
        $this->as($admin, $c)->get(route('web.ledger.budget-monthly.create'))->assertOk()->assertSee('belum punya RAB Tahunan');
    }

    public function test_tamu_dan_role_tanpa_hak_ditolak(): void
    {
        $this->get(route('web.ledger.budget-monthly.index'))->assertRedirect(route('web.login'));
        $c = $this->company();
        $this->as($this->anggota($c, 'Kasir'), $c)->get(route('web.ledger.budget-monthly.index'))->assertForbidden();
    }

    public function test_susun_dari_item_rab_tahunan_menyalin_data_dan_menyesuaikan_harga(): void
    {
        $s = $this->siap();
        $this->simpan($s)->assertSessionHasNoErrors();
        $id = $this->terakhir();

        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'jenis' => 'bulanan', 'division_id' => $s['div'], 'rab_tahunan_id' => $s['plan'], 'tahun' => 2027, 'bulan' => 3, 'status' => 'draft', 'total' => 9000000]);
        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $id, 'uraian' => 'Laptop', 'plan_item_id' => $s['laptop'], 'di_luar_rab' => 0, 'account_id' => $s['akun'], 'jumlah' => 9000000]);
        $this->assertNull(BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->value('claim_item_id')); // draft belum mengunci item
        $this->assertSame(0, Budget::withoutGlobalScopes()->count());
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-monthly.create', ['division_id' => $s['div'], 'tahun' => 2027]))->assertOk()->assertSee('Servis AC');
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-requests.show', $id))->assertOk()->assertSee('Laptop');
    }

    public function test_final_menambahkan_ke_anggaran_dan_rab_kedua_di_bulan_sama_menambah_lagi(): void
    {
        $s = $this->siap();
        $this->simpan($s, ['aksi' => 'ajukan'])->assertSessionHasNoErrors();
        $a = $this->terakhir();
        $this->assertDatabaseHas('budget_requests', ['id' => $a, 'status' => 'menunggu']);
        $this->assertSame($s['laptop'], (int) BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $a)->value('claim_item_id'));

        $this->setuju($s, $this->owner, $a)->assertSessionHas('success');
        $nama = 'RAB 2027 - Web Development';
        $this->assertDatabaseHas('budget_requests', ['id' => $a, 'status' => 'disetujui']);
        $this->assertDatabaseHas('budgets', ['nama' => $nama, 'tahun' => 2027, 'account_id' => $s['akun'], 'periode' => 3, 'nominal' => 9000000]);

        $this->simpan($s, ['aksi' => 'ajukan', 'plan' => [$s['servis'] => ['pilih' => '1']]])->assertSessionHasNoErrors();
        $b = $this->terakhir();
        $this->setuju($s, $this->owner, $b)->assertSessionHas('success');
        $this->assertDatabaseHas('budgets', ['nama' => $nama, 'account_id' => $s['akun'], 'periode' => 3, 'nominal' => 9500000]); // ditambah, bukan diganti
        $this->assertSame(1, Budget::withoutGlobalScopes()->count());
    }

    public function test_item_rab_tahunan_hanya_boleh_dipakai_sekali_dan_dilepas_saat_ditolak(): void
    {
        $s = $this->siap();
        $akuntan = $this->anggota($s['c'], 'Akuntan'); // ada Akuntan: RAB tetap menunggu

        $this->simpan($s, ['aksi' => 'ajukan'])->assertSessionHasNoErrors();
        $a = $this->terakhir();
        $this->simpan($s, ['bulan' => 4])->assertSessionHasErrors('form'); // item sedang diajukan
        $this->assertSame(1, BudgetRequest::withoutGlobalScopes()->where('jenis', 'bulanan')->count());

        $this->as($akuntan, $s['c'])->post(route('web.ledger.budget-requests.reject', $a), ['alasan' => 'Tunda'])->assertSessionHas('success');
        $this->assertNull(BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $a)->value('claim_item_id'));

        $this->simpan($s, ['bulan' => 4, 'aksi' => 'ajukan'])->assertSessionHasNoErrors();
        $b = $this->terakhir();
        $this->setuju($s, $akuntan, $b)->assertSessionHas('success');
        $this->setuju($s, $this->owner, $b)->assertSessionHas('success');

        $this->simpan($s, ['bulan' => 5])->assertSessionHasErrors('form'); // sudah disetujui di RAB Bulanan lain
        // RAB Bulanan lama yang ditolak tidak bisa diajukan ulang karena itemnya sudah dipakai
        $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-requests.submit', $a))->assertSessionHas('error');
        $this->assertDatabaseHas('budget_requests', ['id' => $a, 'status' => 'ditolak']);
    }

    public function test_tarik_kembali_melepas_kunci_item(): void
    {
        $s = $this->siap();
        $this->anggota($s['c'], 'Akuntan');
        $this->simpan($s, ['aksi' => 'ajukan'])->assertSessionHasNoErrors();
        $a = $this->terakhir();
        $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-requests.withdraw', $a))->assertSessionHas('success');

        $this->assertNull(BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $a)->value('claim_item_id'));
        $this->simpan($s, ['bulan' => 4])->assertSessionHasNoErrors();
    }

    public function test_item_di_luar_rab_ditandai_wajib_kode_akun_lalu_ikut_menambah_anggaran(): void
    {
        $s = $this->siap();
        $akuntan = $this->anggota($s['c'], 'Akuntan');
        $this->simpan($s, ['plan' => [], 'aksi' => 'ajukan', 'items' => [
            ['kategori' => 'Lain-lain', 'uraian' => 'Kabel HDMI', 'volume' => '3', 'satuan' => 'Pcs', 'harga_satuan' => '100000'],
        ]])->assertSessionHasNoErrors();
        $id = $this->terakhir();

        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $id, 'uraian' => 'Kabel HDMI', 'di_luar_rab' => 1, 'plan_item_id' => null, 'account_id' => null, 'jumlah' => 300000]);
        $this->as($akuntan, $s['c'])->get(route('web.ledger.budget-requests.show', $id))->assertOk()->assertSee('DI LUAR RAB');

        $this->setuju($s, $akuntan, $id)->assertSessionHas('error'); // kode akun kosong
        $itemId = (int) BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->value('id');
        $this->as($akuntan, $s['c'])->put(route('web.ledger.budget-plans.assign', $id), ['akun' => [['id' => $itemId, 'account_id' => $s['akun']]]])->assertSessionHas('success');
        $this->setuju($s, $akuntan, $id)->assertSessionHas('success');
        $this->setuju($s, $this->owner, $id)->assertSessionHas('success');

        $this->assertDatabaseHas('budgets', ['account_id' => $s['akun'], 'periode' => 3, 'nominal' => 300000]);
    }

    public function test_rab_bulanan_kosong_atau_item_bukan_milik_rab_acuan_ditolak(): void
    {
        $s = $this->siap();
        $this->simpan($s, ['plan' => []])->assertSessionHasErrors('form');
        $this->simpan($s, ['plan' => [999999 => ['pilih' => '1']]])->assertSessionHasErrors('form');
        $this->simpan($s, ['bulan' => 13])->assertSessionHasErrors('bulan');
        $this->assertSame(0, BudgetRequest::withoutGlobalScopes()->where('jenis', 'bulanan')->count());
    }

    public function test_ubah_draft_mengganti_pilihan_bulan_dan_total(): void
    {
        $s = $this->siap();
        $this->simpan($s)->assertSessionHasNoErrors();
        $id = $this->terakhir();

        $ubah = $this->payload($s, ['bulan' => 4, 'plan' => [$s['servis'] => ['pilih' => '1', 'volume' => '1', 'harga_satuan' => '600000']]]);
        $this->as($s['admin'], $s['c'])->put(route('web.ledger.budget-monthly.update', $id), $ubah)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'draft', 'bulan' => 4, 'total' => 600000]);
        $this->assertSame(1, BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->count());
        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $id, 'uraian' => 'Servis AC', 'jumlah' => 600000]);
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-monthly.edit', $id))->assertOk();
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-requests.edit', $id))->assertRedirect(route('web.ledger.budget-monthly.edit', $id));
    }

    public function test_perusahaan_lain_tidak_bisa_membuka_rab_bulanan(): void
    {
        $s = $this->siap();
        $this->simpan($s)->assertSessionHasNoErrors();
        $id = $this->terakhir();

        $lain = User::factory()->create()->fresh();
        $c2 = $this->company($lain);
        $this->as($lain, $c2)->get(route('web.ledger.budget-requests.show', $id))->assertNotFound();
        $this->as($lain, $c2)->get(route('web.ledger.budget-monthly.edit', $id))->assertNotFound();
    }

    public function test_daftar_rab_bulanan_tampil(): void
    {
        $s = $this->siap();
        $this->simpan($s)->assertSessionHasNoErrors();
        $this->as($s['admin'], $s['c'])->get(route('web.ledger.budget-monthly.index', ['tab' => 'semua']))->assertOk()->assertSee('Maret 2027');
    }
}
