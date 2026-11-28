<?php

namespace Tests\Feature\Web;

use App\Models\ApprovalRequest;
use App\Models\Company;
use App\Models\User;
use App\Models\CompanyUser;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\Navigation;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Kotak Persetujuan panel web + lonceng + tautan Beranda.
 * Pengajuan dibuat langsung di tabel dengan dokumen yang tidak ada (seperti ApprovalInboxTest API); karena itu yang
 * diuji: isi tab, tombol, penolakan (aksi void agar tidak menyentuh dokumen), pengaju tidak bisa memutuskan, isolasi perusahaan.
 * Alur "setujui lalu dokumen diposting" memakai ApprovalService/PostingOrchestrator yang sudah diuji di tes Platform.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=ApprovalInboxWebTest
 */
class ApprovalInboxWebTest extends TestCase
{
    use PanelTestHelpers;
    use RefreshDatabase;

    private Company $co;
    private User $kasir;
    private User $akuntan;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create(['name' => 'Budi Pemilik'])->fresh();
        $this->co = $this->company($this->owner);
        $this->kasir = $this->anggota($this->co, 'Kasir');
        $this->kasir->forceFill(['name' => 'Sari Kasir'])->save();
        $this->akuntan = $this->anggota($this->co, 'Akuntan');
    }

    private function pending(User $pengaju, string $aksi = 'void', ?Company $co = null, int $docId = 987654): ApprovalRequest
    {
        $co ??= $this->co;

        return $this->in($co, fn () => ApprovalRequest::create([
            'company_id' => $co->id, 'rule_id' => null, 'doc_type' => 'sales_invoice', 'doc_id' => $docId, 'aksi' => $aksi,
            'pengaju' => $pengaju->id, 'approver_role_id' => $this->roleId('Owner'),
            'status' => ApprovalRequest::PENDING, 'alasan_void' => $aksi === 'void' ? 'Salah pelanggan' : null,
            'aktif_key' => ApprovalRequest::activeKey($co->id, 'sales_invoice', $docId, $aksi), 'diajukan_pada' => now(),
        ]));
    }

    private function baris(int $id): object
    {
        return DB::table('approval_requests')->where('id', $id)->first();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('web.approvals.index'))->assertRedirect(route('web.login'));
    }

    public function test_owner_melihat_pengajuan_kasir_dengan_tombol_setujui_dan_tolak(): void
    {
        $this->pending($this->kasir);

        $this->as($this->owner, $this->co)->get(route('web.approvals.index'))
            ->assertOk()->assertSee('Sari Kasir')->assertSee('Salah pelanggan')
            ->assertSee('Setujui Void')->assertSee('Tolak')->assertSee('Menunggu');
    }

    public function test_pengaju_tidak_melihat_tombol_setujui_tetapi_bisa_menarik_kembali(): void
    {
        $this->pending($this->kasir);

        $this->as($this->kasir, $this->co)->get(route('web.approvals.index', ['tab' => 'waiting']))
            ->assertOk()->assertSee('Tidak ada pengajuan yang menunggu persetujuan Anda.')->assertSee('Buka Faktur Penjualan');

        $this->as($this->kasir, $this->co)->get(route('web.approvals.index', ['tab' => 'mine']))
            ->assertOk()->assertSee('Tarik kembali')->assertDontSee('Setujui Void');
    }

    public function test_akuntan_bukan_penyetuju_tidak_melihat_tombol(): void
    {
        $this->pending($this->kasir);

        $this->as($this->akuntan, $this->co)->get(route('web.approvals.index', ['tab' => 'waiting']))
            ->assertOk()->assertDontSee('Setujui Void')->assertSee('Tidak ada pengajuan yang menunggu persetujuan Anda.');
    }

    public function test_tab_tidak_valid_menampilkan_pesan_dan_tab_menunggu(): void
    {
        $this->as($this->owner, $this->co)->get(route('web.approvals.index', ['tab' => 'aneh']))
            ->assertOk()->assertSee('Pilihan tab atau halaman tidak valid');
    }

    public function test_tolak_wajib_alasan_dan_menyimpan_alasan(): void
    {
        $req = $this->pending($this->kasir);

        $this->as($this->owner, $this->co)->post(route('web.approvals.reject', $req->id), ['alasan' => ''])
            ->assertSessionHasErrors('alasan', null, 'tolak' . $req->id);
        $this->assertSame(ApprovalRequest::PENDING, $this->baris($req->id)->status);

        $this->as($this->owner, $this->co)->post(route('web.approvals.reject', $req->id), ['alasan' => 'Nomor faktur salah'])
            ->assertRedirect(route('web.approvals.index'))->assertSessionHas('success');
        $baru = $this->baris($req->id);
        $this->assertSame(ApprovalRequest::REJECTED, $baru->status);
        $this->assertSame('Nomor faktur salah', $baru->alasan_tolak);
        $this->assertSame($this->owner->id, (int) $baru->approver_id);
    }

    public function test_pengaju_tidak_boleh_menyetujui_atau_menolak_miliknya_sendiri(): void
    {
        $req = $this->pending($this->kasir);

        $this->as($this->kasir, $this->co)->post(route('web.approvals.approve', $req->id))->assertSessionHas('error');
        $this->as($this->kasir, $this->co)->post(route('web.approvals.reject', $req->id), ['alasan' => 'x'])->assertSessionHas('error');
        $this->assertSame(ApprovalRequest::PENDING, $this->baris($req->id)->status);
    }

    public function test_bukan_penyetuju_ditolak_service(): void
    {
        $req = $this->pending($this->kasir);

        $this->as($this->akuntan, $this->co)->post(route('web.approvals.approve', $req->id))->assertSessionHas('error');
        $this->assertSame(ApprovalRequest::PENDING, $this->baris($req->id)->status);
    }

    public function test_pengaju_menarik_kembali_pengajuannya(): void
    {
        $req = $this->pending($this->kasir);

        $this->as($this->kasir, $this->co)->post(route('web.approvals.cancel', $req->id), ['tab' => 'mine'])
            ->assertRedirect(route('web.approvals.index', ['tab' => 'mine']))->assertSessionHas('success');
        $this->assertSame(ApprovalRequest::CANCELLED, $this->baris($req->id)->status);

        $this->as($this->owner, $this->co)->get(route('web.approvals.index', ['tab' => 'history']))
            ->assertOk()->assertSee('Dibatalkan');
    }

    public function test_pengajuan_perusahaan_lain_tidak_bocor(): void
    {
        $lain = User::factory()->create()->fresh();
        $coLain = $this->company($lain);
        $asing = $this->pending($lain, 'void', $coLain, 555001);

        $this->as($this->owner, $this->co)->get(route('web.approvals.index'))->assertOk()->assertDontSee('Salah pelanggan');
        $this->as($this->owner, $this->co)->post(route('web.approvals.approve', $asing->id))->assertNotFound();
        $this->as($this->owner, $this->co)->post(route('web.approvals.reject', $asing->id), ['alasan' => 'x'])->assertNotFound();
        $this->as($this->owner, $this->co)->post(route('web.approvals.cancel', $asing->id))->assertNotFound();
        $this->assertSame(ApprovalRequest::PENDING, $this->baris($asing->id)->status);
    }

    public function test_lonceng_dan_baris_beranda_menunjuk_ke_kotak_persetujuan(): void
    {
        $this->pending($this->kasir);

        $html = $this->as($this->owner, $this->co)->get(route('web.dashboard'))->assertOk();
        $html->assertSee('Kotak Persetujuan, 1 menunggu saya');
        $html->assertSee('>1 menunggu persetujuan</a>', false);

        // pengaju sendiri tidak dihitung sebagai "menunggu saya"
        $this->as($this->kasir, $this->co)->get(route('web.dashboard'))->assertOk()->assertSee('Kotak Persetujuan, 0 menunggu saya');
    }

    public function test_beranda_bukan_kartu_modul_dan_kotak_persetujuan_ada_sekali_untuk_owner(): void
    {
        $m = CompanyUser::query()->where('company_id', $this->co->id)->where('user_id', $this->owner->id)->firstOrFail();
        app(CurrentCompany::class)->set($this->co, $m->load('role'));

        $rute = [];
        foreach (app(Navigation::class)->modules($this->owner) as $modul) {
            foreach ($modul['grup'] as $g) {
                foreach ($g['item'] as $it) {
                    $rute[] = $it['route'];
                }
            }
        }

        $this->assertNotContains('web.dashboard', $rute);
        $this->assertSame(1, count(array_keys($rute, 'web.approvals.index', true)));
    }
}
