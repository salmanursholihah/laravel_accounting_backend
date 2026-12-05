<?php

namespace Tests\Feature\Web;

use App\Models\BudgetRequest;
use App\Models\BudgetRequestApproval;
use App\Models\BudgetRequestItem;
use App\Models\Company;
use App\Models\Division;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Tahap Review Admin untuk RAB Tahunan yang diajukan staf divisi (B31 tahap 2).
 * Di tes ini "staf divisi" = Akuntan yang tidak lagi dianggap lintas divisi lewat config (belum ada role staf di seeder);
 * Admin = reviewer. Pola yang sama dengan BudgetPlanWebTest. Butuh MySQL. Jalankan: php artisan test --filter=BudgetStaffReviewWebTest
 */
class BudgetStaffReviewWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        config(['rab.tahunan.lintas_divisi' => ['Owner', 'Admin']]); // Akuntan = staf divisi
    }

    private function divisi(Company $c, string $kode = 'WEB'): int
    {
        return (int) $this->in($c, fn () => Division::create(['kode' => $kode, 'nama' => "Divisi {$kode}", 'is_aktif' => true]))->id;
    }

    private function staf(Company $c, int $div): User
    {
        $u = $this->anggota($c, 'Akuntan');
        DB::table('company_users')->where('company_id', $c->id)->where('user_id', $u->id)->update(['division_id' => $div]);

        return $u;
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'tahun' => 2027, 'cadangan_persen' => '10', 'aksi' => 'simpan',
            'items' => [
                ['kategori' => 'Hardware', 'uraian' => 'Laptop', 'volume' => '2', 'satuan' => 'Unit', 'harga_satuan' => '10000000'],
                ['kategori' => 'Maintenance', 'uraian' => 'Servis AC', 'volume' => '1', 'satuan' => 'Kali', 'harga_satuan' => '500000'],
            ],
        ], $over);
    }

    private function ajukan(Company $c, User $by, array $over = []): int
    {
        $this->as($by, $c)->post(route('web.ledger.budget-plans.store'), $this->payload($over + ['aksi' => 'ajukan']))->assertSessionHasNoErrors();

        return (int) BudgetRequest::withoutGlobalScopes()->orderByDesc('id')->value('id');
    }

    private function langkah(int $id, int $ronde = 1): array
    {
        return BudgetRequestApproval::withoutGlobalScopes()->where('budget_request_id', $id)->where('ronde', $ronde)->orderBy('urutan')->get()
            ->map(fn ($s) => "{$s->kode}:{$s->status}")->all();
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

    public function test_pengaju_staf_melewati_review_admin_dulu_lalu_owner_final(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $staf = $this->staf($c, $this->divisi($c));
        $admin = $this->anggota($c, 'Admin');

        $id = $this->ajukan($c, $staf);
        $this->assertSame(['admin:menunggu', 'akuntan:dilewati', 'owner:menunggu'], $this->langkah($id)); // staf = Akuntan, jadi tahap Akuntan dilewati
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'langkah_aktif' => 1]);

        $this->setuju($c, $this->owner, $id)->assertSessionHas('error'); // belum gilirannya
        $this->setuju($c, $staf, $id)->assertSessionHas('error');        // pengaju tidak boleh memutuskan miliknya

        $this->setuju($c, $admin, $id)->assertSessionHas('success');     // review Admin TIDAK menuntut kode akun
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'langkah_aktif' => 3]);

        $this->setuju($c, $this->owner, $id)->assertSessionHas('error'); // tahap Owner tetap menuntut kode akun
        $this->isiAkun($c, $this->owner, $id, $akun)->assertSessionHas('success');
        $this->setuju($c, $this->owner, $id)->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'disetujui']);
    }

    public function test_pengaju_lintas_divisi_tidak_melewati_review_admin_alur_lama_utuh(): void
    {
        $c = $this->company();
        $div = $this->divisi($c);
        $admin = $this->anggota($c, 'Admin');
        $this->anggota($c, 'Akuntan');
        DB::table('company_users')->where('company_id', $c->id)->where('user_id', $admin->id)->update(['division_id' => $div]);

        $id = $this->ajukan($c, $admin);
        $this->assertSame(['akuntan:menunggu', 'owner:menunggu'], $this->langkah($id)); // persis seperti sebelum B31
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'langkah_aktif' => 1]);

        $idOwner = $this->ajukan($c, $this->owner, ['division_id' => $div, 'tahun' => 2028]);
        $this->assertNotContains('admin:menunggu', $this->langkah($idOwner));
        $this->assertCount(2, $this->langkah($idOwner));
    }

    public function test_review_dilewati_bila_tidak_ada_admin_aktif(): void
    {
        $c = $this->company();
        $staf = $this->staf($c, $this->divisi($c));

        $id = $this->ajukan($c, $staf);
        $this->assertSame(['admin:dilewati', 'akuntan:dilewati', 'owner:menunggu'], $this->langkah($id));
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'langkah_aktif' => 3]);
    }

    public function test_admin_mengubah_isi_saat_review_tanpa_menarik_pengajuan(): void
    {
        $c = $this->company();
        $staf = $this->staf($c, $this->divisi($c));
        $admin = $this->anggota($c, 'Admin');
        $id = $this->ajukan($c, $staf);
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'total' => 22550000]);

        $ids = BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->orderBy('urut')->pluck('id')->all();
        $this->as($admin, $c)->get(route('web.ledger.budget-plans.edit', $id))->assertOk();
        $this->as($admin, $c)->get(route('web.ledger.budget-requests.show', $id))->assertOk()->assertSee('Ubah (review)')->assertSee('Kembalikan ke staf');

        $baru = $this->payload(['cadangan_persen' => '0', 'keterangan' => 'Dikoreksi Admin']);
        $baru['items'][0] = ['id' => $ids[0], 'harga_satuan' => '9000000'] + $baru['items'][0]; // `+` menjaga kunci kiri: harga baru menang atas harga payload awal
        $baru['items'][1] += ['id' => $ids[1]];
        $this->as($admin, $c)->put(route('web.ledger.budget-plans.update', $id), $baru)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'langkah_aktif' => 1, 'ronde' => 1, 'created_by' => $staf->id, 'total' => 18500000, 'keterangan' => 'Dikoreksi Admin']);
        $this->assertDatabaseHas('budget_request_items', ['id' => $ids[0], 'harga_satuan' => 9000000, 'jumlah' => 18000000]);

        $this->as($staf, $c)->put(route('web.ledger.budget-plans.update', $id), $baru)->assertSessionHasErrors('form'); // pengaju tetap tidak bisa mengubah saat menunggu
        $this->as($this->owner, $c)->put(route('web.ledger.budget-plans.update', $id), $baru)->assertSessionHasErrors('form'); // bukan reviewer: aturan lama berlaku
        $this->as($this->anggota($c, 'Admin'), $c)->get(route('web.ledger.budget-plans.edit', $id))->assertOk(); // Admin lain juga reviewer sah
    }

    public function test_tidak_ada_tombol_ubah_review_di_luar_tahap_review(): void
    {
        $c = $this->company();
        $staf = $this->staf($c, $this->divisi($c));
        $admin = $this->anggota($c, 'Admin');
        $id = $this->ajukan($c, $staf);
        $this->setuju($c, $admin, $id)->assertSessionHas('success'); // giliran pindah ke Owner

        $this->as($admin, $c)->get(route('web.ledger.budget-plans.edit', $id))->assertRedirect(route('web.ledger.budget-requests.show', $id));
        $this->as($admin, $c)->get(route('web.ledger.budget-requests.show', $id))->assertOk()->assertDontSee('Ubah (review)');
    }

    public function test_admin_mengembalikan_staf_mengubah_lalu_mengajukan_ulang(): void
    {
        $c = $this->company();
        $staf = $this->staf($c, $this->divisi($c));
        $admin = $this->anggota($c, 'Admin');
        $id = $this->ajukan($c, $staf);

        $this->as($admin, $c)->post(route('web.ledger.budget-requests.reject', $id), ['alasan' => ''])->assertSessionHasErrors('alasan'); // catatan wajib
        $this->as($admin, $c)->post(route('web.ledger.budget-requests.reject', $id), ['alasan' => 'Harga laptop terlalu tinggi'])->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'ditolak', 'alasan_tolak' => 'Harga laptop terlalu tinggi']);

        $baru = $this->payload();
        $baru['items'][0]['harga_satuan'] = '8000000';
        $this->as($staf, $c)->put(route('web.ledger.budget-plans.update', $id), $baru)->assertSessionHasNoErrors();
        $this->as($staf, $c)->post(route('web.ledger.budget-requests.submit', $id))->assertSessionHas('success');

        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'ronde' => 2, 'langkah_aktif' => 1]);
        $this->assertSame(['admin:menunggu', 'akuntan:dilewati', 'owner:menunggu'], $this->langkah($id, 2));
    }

    public function test_kepala_divisi_bisa_diaktifkan_lewat_config_tanpa_ubah_kode(): void
    {
        config(['rab.tahap_staf' => array_map(fn ($s) => ['aktif' => true] + $s, (array) config('rab.tahap_staf'))]);
        $c = $this->company();
        $staf = $this->staf($c, $this->divisi($c));
        $this->anggota($c, 'Admin');

        $id = $this->ajukan($c, $staf);
        $this->assertSame(['kepala_divisi:dilewati', 'admin:menunggu', 'akuntan:dilewati', 'owner:menunggu'], $this->langkah($id)); // belum ada anggota ber-role Kepala Divisi
    }
}
