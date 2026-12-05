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

/** RAB Tahunan berbasis item (B30 tahap 1): Divisi, item, cadangan, kode akun oleh Akuntan, persetujuan bertahap. Butuh MySQL. Jalankan: php artisan test --filter=BudgetPlanWebTest */
class BudgetPlanWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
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
            'items' => [
                ['kategori' => 'Hardware', 'uraian' => 'Laptop', 'spesifikasi' => "RAM 16GB\nSSD 512GB", 'volume' => '2', 'satuan' => 'Unit', 'harga_satuan' => '10000000', 'bulan_rencana' => '', 'sumber_harga' => 'Tokopedia', 'is_online' => '1'],
                ['kategori' => 'Maintenance', 'uraian' => 'Servis AC', 'volume' => '1', 'satuan' => 'Kali', 'harga_satuan' => '500000'],
            ],
        ], $over);
    }

    private function simpan(Company $c, User $by, array $over = []): int
    {
        $this->as($by, $c)->post(route('web.ledger.budget-plans.store'), $this->payload($over))->assertSessionHasNoErrors();

        return (int) BudgetRequest::withoutGlobalScopes()->orderByDesc('id')->value('id');
    }

    private function ajukan(Company $c, User $by, array $over = []): int
    {
        return $this->simpan($c, $by, $over + ['aksi' => 'ajukan']);
    }

    private function setuju(Company $c, User $u, int $id)
    {
        return $this->as($u, $c)->post(route('web.ledger.budget-requests.approve', $id));
    }

    private function isiAkun(Company $c, User $u, int $id, int $akun)
    {
        $rows = [];
        foreach (BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->orderBy('urut')->pluck('id') as $i => $itemId) {
            $rows[$i] = ['id' => $itemId, 'account_id' => $akun, 'jenis_pengeluaran' => 'Operasional'];
        }

        return $this->as($u, $c)->put(route('web.ledger.budget-plans.assign', $id), ['akun' => $rows]);
    }

    public function test_tamu_dan_role_tanpa_hak_ditolak(): void
    {
        $this->get(route('web.ledger.budget-plans.index'))->assertRedirect(route('web.login'));
        $c = $this->company();
        $this->as($this->anggota($c, 'Kasir'), $c)->get(route('web.ledger.budget-plans.index'))->assertForbidden();
        $this->as($this->anggota($c, 'Kasir'), $c)->get(route('web.settings.divisions.index'))->assertForbidden();
    }

    public function test_divisi_dibuat_ditautkan_dan_kode_ganda_ditolak(): void
    {
        $c = $this->company();
        $admin = $this->anggota($c, 'Admin');

        $this->as($this->owner, $c)->post(route('web.settings.divisions.store'), ['kode' => 'web', 'nama' => 'Web Development'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('divisions', ['company_id' => $c->id, 'kode' => 'WEB', 'nama' => 'Web Development']);
        $this->as($this->owner, $c)->post(route('web.settings.divisions.store'), ['kode' => 'WEB', 'nama' => 'Lain'])->assertSessionHasErrors('form');

        $div = (int) Division::withoutGlobalScopes()->where('company_id', $c->id)->value('id');
        $this->as($this->owner, $c)->put(route('web.settings.divisions.assign'), ['anggota' => [$admin->id => $div]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('company_users', ['company_id' => $c->id, 'user_id' => $admin->id, 'division_id' => $div]);

        $this->as($this->owner, $c)->delete(route('web.settings.divisions.destroy', $div))->assertSessionHas('error'); // masih punya anggota
        $this->as($this->owner, $c)->get(route('web.settings.divisions.index'))->assertOk()->assertSee('Web Development');
    }

    public function test_susun_rab_tahunan_menghitung_jumlah_total_dan_cadangan_tanpa_menulis_anggaran(): void
    {
        $c = $this->company();
        $div = $this->divisi($c);
        $admin = $this->anggota($c, 'Admin');
        $this->tautkan($c, $admin, $div);

        $id = $this->simpan($c, $admin);
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'jenis' => 'tahunan', 'division_id' => $div, 'tahun' => 2027, 'status' => 'draft', 'total' => 22550000]);
        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $id, 'uraian' => 'Laptop', 'jumlah' => 20000000, 'is_online' => 1]);
        $this->assertDatabaseHas('budget_request_items', ['budget_request_id' => $id, 'uraian' => 'Servis AC', 'jumlah' => 500000]);
        $this->assertSame(0, Budget::withoutGlobalScopes()->count());
        $this->as($admin, $c)->get(route('web.ledger.budget-requests.show', $id))->assertOk()->assertSee('Laptop')->assertSee('RAM 16GB');
        $this->as($admin, $c)->get(route('web.ledger.budget-plans.index', ['tab' => 'semua']))->assertOk();
    }

    public function test_input_tidak_valid_ditolak(): void
    {
        $c = $this->company();
        $div = $this->divisi($c);
        $admin = $this->anggota($c, 'Admin');
        $this->tautkan($c, $admin, $div);

        $buruk = $this->payload();
        $buruk['items'][0]['volume'] = '0';
        $this->as($admin, $c)->post(route('web.ledger.budget-plans.store'), $buruk)->assertSessionHasErrors('form');
        $this->as($admin, $c)->post(route('web.ledger.budget-plans.store'), $this->payload(['cadangan_persen' => '150']))->assertSessionHasErrors();
        $this->as($admin, $c)->post(route('web.ledger.budget-plans.store'), $this->payload(['items' => []]))->assertSessionHasErrors('items');
        $this->assertSame(0, BudgetRequest::withoutGlobalScopes()->count());
    }

    public function test_role_non_lintas_terkunci_ke_divisinya_dan_wajib_punya_divisi(): void
    {
        config(['rab.tahunan.lintas_divisi' => ['Owner']]);
        $c = $this->company();
        $web = $this->divisi($c, 'WEB');
        $fin = $this->divisi($c, 'FIN');
        $admin = $this->anggota($c, 'Admin');

        $this->as($admin, $c)->post(route('web.ledger.budget-plans.store'), $this->payload(['division_id' => $fin]))->assertSessionHasErrors('form'); // belum ditautkan

        $this->tautkan($c, $admin, $web);
        $id = $this->simpan($c, $admin, ['division_id' => $fin]); // dipaksa ke divisinya sendiri
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'division_id' => $web]);
    }

    public function test_alur_penuh_kode_akun_diisi_akuntan_lalu_owner_final_tanpa_menulis_anggaran(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $div = $this->divisi($c);
        $admin = $this->anggota($c, 'Admin');
        $akuntan = $this->anggota($c, 'Akuntan');
        $this->tautkan($c, $admin, $div);

        $id = $this->ajukan($c, $admin);
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'langkah_aktif' => 1]);
        $this->assertNotNull(BudgetRequest::withoutGlobalScopes()->find($id)->nomor);

        $this->setuju($c, $akuntan, $id)->assertSessionHas('error'); // kode akun belum lengkap
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'langkah_aktif' => 1]);

        $this->isiAkun($c, $akuntan, $id, $akun)->assertSessionHas('success');
        $this->assertSame(2, BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->where('account_id', $akun)->count());

        $this->setuju($c, $akuntan, $id)->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'langkah_aktif' => 2]);
        $this->setuju($c, $this->owner, $id)->assertSessionHas('success');

        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'disetujui']);
        $this->assertNull(BudgetRequest::withoutGlobalScopes()->find($id)->diterapkan_pada);
        $this->assertSame(0, Budget::withoutGlobalScopes()->count()); // RAB Tahunan hanya acuan
        $this->as($admin, $c)->get(route('web.ledger.budget-requests.show', $id))->assertOk()->assertSee('Disetujui');
    }

    public function test_tanpa_akuntan_owner_wajib_melengkapi_kode_akun_sebelum_final(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $div = $this->divisi($c);
        $admin = $this->anggota($c, 'Admin');
        $this->tautkan($c, $admin, $div);

        $id = $this->ajukan($c, $admin); // tahap Akuntan dilewati (tidak ada Akuntan aktif)
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'langkah_aktif' => 2]);

        $this->setuju($c, $this->owner, $id)->assertSessionHas('error');
        $this->isiAkun($c, $this->owner, $id, $akun)->assertSessionHas('success');
        $this->setuju($c, $this->owner, $id)->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'disetujui']);
    }

    public function test_kode_akun_hanya_oleh_penyetuju_yang_bergiliran(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $div = $this->divisi($c);
        $admin = $this->anggota($c, 'Admin');
        $this->anggota($c, 'Akuntan');
        $this->tautkan($c, $admin, $div);
        $id = $this->ajukan($c, $admin);

        $this->isiAkun($c, $admin, $id, $akun)->assertSessionHas('error');        // pengaju bukan pengisi akun
        $this->isiAkun($c, $this->owner, $id, $akun)->assertSessionHas('error');   // giliran Akuntan, bukan Owner
        $this->assertSame(0, BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->whereNotNull('account_id')->count());
    }

    public function test_satu_rab_tahunan_per_divisi_per_tahun(): void
    {
        $c = $this->company();
        $div = $this->divisi($c);
        $admin = $this->anggota($c, 'Admin');
        $akuntan = $this->anggota($c, 'Akuntan');
        $this->tautkan($c, $admin, $div);

        $pertama = $this->ajukan($c, $admin);
        $kedua = $this->simpan($c, $admin);
        $this->as($admin, $c)->post(route('web.ledger.budget-requests.submit', $kedua))->assertSessionHas('error');
        $this->assertDatabaseHas('budget_requests', ['id' => $kedua, 'status' => 'draft']);

        $this->as($akuntan, $c)->post(route('web.ledger.budget-requests.reject', $pertama), ['alasan' => 'Revisi harga'])->assertSessionHas('success');
        $this->as($admin, $c)->post(route('web.ledger.budget-requests.submit', $kedua))->assertSessionHas('success'); // yang pertama sudah ditolak

        $this->assertDatabaseHas('budget_requests', ['id' => $kedua, 'status' => 'menunggu']);
    }

    public function test_ubah_setelah_ditolak_menjaga_kode_akun_yang_sudah_diisi(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $div = $this->divisi($c);
        $admin = $this->anggota($c, 'Admin');
        $akuntan = $this->anggota($c, 'Akuntan');
        $this->tautkan($c, $admin, $div);
        $id = $this->ajukan($c, $admin);
        $this->isiAkun($c, $akuntan, $id, $akun)->assertSessionHas('success');
        $this->as($akuntan, $c)->post(route('web.ledger.budget-requests.reject', $id), ['alasan' => 'Harga kemahalan'])->assertSessionHas('success');

        $items = BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->orderBy('urut')->get();
        $ubah = $this->payload();
        $ubah['items'][0]['id'] = $items[0]->id;
        $ubah['items'][0]['harga_satuan'] = '9000000';
        $ubah['items'][1]['id'] = $items[1]->id;
        $this->as($admin, $c)->put(route('web.ledger.budget-plans.update', $id), $ubah)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('budget_request_items', ['id' => $items[0]->id, 'account_id' => $akun, 'harga_satuan' => 9000000, 'jumlah' => 18000000]);
        $this->assertDatabaseHas('budget_request_items', ['id' => $items[1]->id, 'account_id' => $akun]);
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'draft', 'total' => 20350000]); // (18.000.000 + 500.000) x 1,1
    }

    public function test_draft_bisa_dihapus_dan_item_ikut_terhapus(): void
    {
        $c = $this->company();
        $div = $this->divisi($c);
        $admin = $this->anggota($c, 'Admin');
        $this->tautkan($c, $admin, $div);
        $id = $this->simpan($c, $admin);

        $this->as($admin, $c)->delete(route('web.ledger.budget-requests.destroy', $id))->assertSessionHas('success');
        $this->assertSame(0, BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->count());
    }

    public function test_perusahaan_lain_tidak_bisa_membuka_atau_mengubah_rab_tahunan(): void
    {
        $c1 = $this->company();
        $div = $this->divisi($c1);
        $admin = $this->anggota($c1, 'Admin');
        $this->tautkan($c1, $admin, $div);
        $id = $this->simpan($c1, $admin);

        $lain = User::factory()->create()->fresh();
        $c2 = $this->company($lain);
        $this->as($lain, $c2)->get(route('web.ledger.budget-requests.show', $id))->assertNotFound();
        $this->as($lain, $c2)->get(route('web.ledger.budget-plans.edit', $id))->assertNotFound();
    }

    public function test_rab_lama_tetap_berjenis_ringkas_dan_rab_tahunan_bisa_dicetak(): void
    {
        $c = $this->company();
        $div = $this->divisi($c);
        $admin = $this->anggota($c, 'Admin');
        $this->tautkan($c, $admin, $div);
        $id = $this->simpan($c, $admin);

        $r = $this->as($this->owner, $c)->get(route('web.ledger.budget-requests.print', $id))->assertOk(); // cetak RAB Tahunan dibuka di tahap 4
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->as($admin, $c)->get(route('web.ledger.budget-requests.edit', $id))->assertRedirect(route('web.ledger.budget-plans.edit', $id));
    }
}
