<?php

namespace Tests\Feature\Web;

use App\Models\Budget;
use App\Models\BudgetRequest;
use App\Models\BudgetRequestApproval;
use App\Models\Company;
use App\Models\PrintTemplate;
use App\Services\Ledger\Budgets\BudgetRequestPrinter;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use App\Mail\PlatformBulkMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Pengajuan Anggaran (RAB): persetujuan bertahap Akuntan lalu Owner (final). Memerlukan MySQL asli. Jalankan: php artisan test --filter=BudgetRequestWebTest */
class BudgetRequestWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function payload(int $akun, array $over = []): array
    {
        return array_merge([
            'judul' => 'RAB 2026',
            'tahun' => 2026,
            'keterangan' => 'Operasional',
            'aksi' => 'simpan',
            'lines' => [
                ['account_id' => $akun, 'periode' => 1, 'nominal' => '1000000', 'catatan' => 'Listrik'],
                ['account_id' => $akun, 'periode' => 2, 'nominal' => '1500000', 'catatan' => ''],
            ],
        ], $over);
    }

    /** Buat RAB lewat HTTP oleh $by lalu ajukan; kembalikan id. */
    private function ajukan(Company $c, User $by, int $akun, array $over = []): int
    {
        $this->as($by, $c)->post(route('web.ledger.budget-requests.store'), $this->payload($akun, $over + ['aksi' => 'ajukan']))->assertSessionHasNoErrors();

        return (int) BudgetRequest::withoutGlobalScopes()->orderByDesc('id')->value('id');
    }

    private function setuju(Company $c, User $u, int $id)
    {
        return $this->as($u, $c)->post(route('web.ledger.budget-requests.approve', $id));
    }

    public function test_tamu_diarahkan_ke_login_dan_kasir_tidak_punya_akses(): void
    {
        $this->get('/panel/buku-besar/pengajuan-anggaran')->assertRedirect(route('web.login'));
        $c = $this->company();
        $this->as($this->anggota($c, 'Kasir'), $c)->get(route('web.ledger.budget-requests.index'))->assertForbidden();
    }

    public function test_alur_penuh_admin_mengajukan_akuntan_lalu_owner_final_menulis_ke_anggaran(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $admin = $this->anggota($c, 'Admin');
        $akuntan = $this->anggota($c, 'Akuntan');

        $id = $this->ajukan($c, $admin, $akun);
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'langkah_aktif' => 1, 'total' => 2500000]);
        $this->assertSame(0, Budget::withoutGlobalScopes()->count()); // belum diterapkan

        $this->setuju($c, $akuntan, $id)->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'langkah_aktif' => 2]);
        $this->assertSame(0, Budget::withoutGlobalScopes()->count()); // tahap Akuntan saja belum cukup

        $this->setuju($c, $this->owner, $id)->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'disetujui']);
        $this->assertDatabaseHas('budgets', ['nama' => 'RAB 2026', 'tahun' => 2026, 'account_id' => $akun, 'periode' => 1, 'nominal' => 1000000]);
        $this->assertDatabaseHas('budgets', ['nama' => 'RAB 2026', 'account_id' => $akun, 'periode' => 2, 'nominal' => 1500000]);
        $this->as($this->owner, $c)->get(route('web.ledger.budget-requests.show', $id))->assertOk()->assertSee('Disetujui');
    }

    public function test_owner_tidak_bisa_melompati_tahap_akuntan(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $admin = $this->anggota($c, 'Admin');
        $this->anggota($c, 'Akuntan');
        $id = $this->ajukan($c, $admin, $akun);

        $this->setuju($c, $this->owner, $id)->assertSessionHas('error');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'langkah_aktif' => 1]);
        $this->assertSame(0, Budget::withoutGlobalScopes()->count());
    }

    public function test_pengaju_tidak_bisa_menyetujui_pengajuannya_sendiri(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $admin = $this->anggota($c, 'Admin');
        $id = $this->ajukan($c, $admin, $akun);

        $this->setuju($c, $admin, $id)->assertSessionHas('error');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu']);
    }

    public function test_akuntan_sebagai_pengaju_melewati_tahap_sendiri_dan_langsung_ke_owner(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $akuntan = $this->anggota($c, 'Akuntan');
        $id = $this->ajukan($c, $akuntan, $akun);

        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'langkah_aktif' => 2]);
        $this->assertDatabaseHas('budget_request_approvals', ['budget_request_id' => $id, 'urutan' => 1, 'status' => 'dilewati']);
        $this->setuju($c, $akuntan, $id)->assertSessionHas('error'); // Akuntan bukan tahap Owner, dan pengaju sendiri
        $this->setuju($c, $this->owner, $id)->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'disetujui']);
    }

    public function test_tanpa_akuntan_di_perusahaan_tahap_akuntan_dilewati(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $admin = $this->anggota($c, 'Admin');
        $id = $this->ajukan($c, $admin, $akun);

        $this->assertDatabaseHas('budget_request_approvals', ['budget_request_id' => $id, 'urutan' => 1, 'status' => 'dilewati']);
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'langkah_aktif' => 2]);
        $this->setuju($c, $this->owner, $id)->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'disetujui']);
    }

    public function test_owner_mengajukan_sendiri_tetap_lewat_tinjauan_akuntan_lalu_otomatis_final(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $akuntan = $this->anggota($c, 'Akuntan');
        $id = $this->ajukan($c, $this->owner, $akun);

        $this->assertDatabaseHas('budget_request_approvals', ['budget_request_id' => $id, 'urutan' => 2, 'status' => 'dilewati']);
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'langkah_aktif' => 1]);
        $this->setuju($c, $akuntan, $id)->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'disetujui']);
        $this->assertSame(2, Budget::withoutGlobalScopes()->count());
    }

    public function test_tolak_wajib_alasan_lalu_diubah_dan_diajukan_ulang_ronde_baru(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $admin = $this->anggota($c, 'Admin');
        $akuntan = $this->anggota($c, 'Akuntan');
        $id = $this->ajukan($c, $admin, $akun);

        $this->as($akuntan, $c)->post(route('web.ledger.budget-requests.reject', $id), ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->as($akuntan, $c)->post(route('web.ledger.budget-requests.reject', $id), ['alasan' => 'Terlalu besar'])->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'ditolak', 'alasan_tolak' => 'Terlalu besar']);
        $this->assertDatabaseHas('budget_request_approvals', ['budget_request_id' => $id, 'urutan' => 2, 'status' => 'batal']);
        $this->assertSame(0, Budget::withoutGlobalScopes()->count());

        $this->as($admin, $c)->put(route('web.ledger.budget-requests.update', $id), $this->payload($akun, [
            'lines' => [['account_id' => $akun, 'periode' => 1, 'nominal' => '800000']],
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'draft', 'total' => 800000]);

        $this->as($admin, $c)->post(route('web.ledger.budget-requests.submit', $id))->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'menunggu', 'ronde' => 2, 'langkah_aktif' => 1]);
        $this->assertSame(2, BudgetRequestApproval::withoutGlobalScopes()->where('budget_request_id', $id)->where('ronde', 1)->count()); // riwayat ronde 1 tetap
        $this->assertSame(1, BudgetRequest::withoutGlobalScopes()->whereNotNull('nomor')->count()); // nomor tidak berganti
    }

    public function test_persetujuan_final_mengganti_nominal_anggaran_yang_sudah_ada_dan_menyimpan_nilai_lama(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $this->in($c, fn() => Budget::create(['nama' => 'RAB 2026', 'tahun' => 2026, 'account_id' => $akun, 'periode' => 1, 'nominal' => '400000', 'is_aktif' => true]));
        $akuntan = $this->anggota($c, 'Akuntan'); // harus ada SEBELUM diajukan, kalau tidak tahap Akuntan dilewati
        $id = $this->ajukan($c, $this->owner, $akun);
        $this->setuju($c, $akuntan, $id)->assertSessionHas('success');

        $this->assertSame(2, Budget::withoutGlobalScopes()->count()); // bulan 1 diperbarui, bulan 2 baru
        $this->assertDatabaseHas('budgets', ['account_id' => $akun, 'periode' => 1, 'nominal' => 1000000]);
        $this->assertDatabaseHas('budget_request_lines', ['budget_request_id' => $id, 'periode' => 1, 'nominal_sebelumnya' => 400000]);
        $this->assertDatabaseHas('budget_request_lines', ['budget_request_id' => $id, 'periode' => 2, 'nominal_sebelumnya' => null]);
    }

    public function test_tarik_kembali_membuat_draft_dan_tidak_bisa_disetujui(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $admin = $this->anggota($c, 'Admin');
        $akuntan = $this->anggota($c, 'Akuntan');
        $id = $this->ajukan($c, $admin, $akun);

        $this->as($admin, $c)->post(route('web.ledger.budget-requests.withdraw', $id))->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'draft']);
        $this->setuju($c, $akuntan, $id)->assertSessionHas('error');
    }

    public function test_baris_ganda_akun_dan_bulan_atau_akun_header_ditolak(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $kas = $this->akun($c, '1-100', 'asset');

        $this->as($this->owner, $c)->post(route('web.ledger.budget-requests.store'), $this->payload($akun, [
            'lines' => [['account_id' => $akun, 'periode' => 1, 'nominal' => '10'], ['account_id' => $akun, 'periode' => 1, 'nominal' => '20']],
        ]))->assertSessionHasErrors('form');
        $this->as($this->owner, $c)->post(route('web.ledger.budget-requests.store'), $this->payload($akun, [
            'lines' => [['account_id' => $kas, 'periode' => 1, 'nominal' => '10']],
        ]))->assertSessionHasErrors('form'); // akun neraca tidak boleh dianggarkan
        $this->as($this->owner, $c)->post(route('web.ledger.budget-requests.store'), $this->payload($akun, [
            'lines' => [['account_id' => $akun, 'periode' => 13, 'nominal' => '10']],
        ]))->assertSessionHasErrors('lines.0.periode');
        $this->assertSame(0, BudgetRequest::withoutGlobalScopes()->count());
    }

    public function test_draft_bisa_dihapus_tetapi_yang_pernah_diajukan_tidak(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $this->as($this->owner, $c)->post(route('web.ledger.budget-requests.store'), $this->payload($akun))->assertSessionHasNoErrors();
        $draft = (int) BudgetRequest::withoutGlobalScopes()->value('id');
        $this->as($this->owner, $c)->delete(route('web.ledger.budget-requests.destroy', $draft))->assertSessionHas('success');
        $this->assertSame(0, BudgetRequest::withoutGlobalScopes()->count());

        $admin = $this->anggota($c, 'Admin');
        $this->anggota($c, 'Akuntan');
        $id = $this->ajukan($c, $admin, $akun);
        $this->as($admin, $c)->post(route('web.ledger.budget-requests.withdraw', $id));
        $this->as($admin, $c)->delete(route('web.ledger.budget-requests.destroy', $id))->assertSessionHas('error');
        $this->assertDatabaseHas('budget_requests', ['id' => $id]);
    }

    public function test_tab_menunggu_saya_hanya_menampilkan_yang_menjadi_giliran_peran_saya(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $admin = $this->anggota($c, 'Admin');
        $akuntan = $this->anggota($c, 'Akuntan');
        $this->ajukan($c, $admin, $akun, ['judul' => 'RAB Marketing']);

        $this->as($akuntan, $c)->get(route('web.ledger.budget-requests.index', ['tab' => 'menunggu']))->assertOk()->assertSee('RAB Marketing');
        $this->as($this->owner, $c)->get(route('web.ledger.budget-requests.index', ['tab' => 'menunggu']))->assertOk()->assertDontSee('RAB Marketing'); // masih tahap Akuntan
        $this->as($admin, $c)->get(route('web.ledger.budget-requests.index', ['tab' => 'menunggu']))->assertOk()->assertDontSee('RAB Marketing'); // pembuat
        $this->as($admin, $c)->get(route('web.ledger.budget-requests.index', ['tab' => 'diajukan']))->assertOk()->assertSee('RAB Marketing');
    }

    public function test_perusahaan_lain_tidak_bisa_membuka_rab(): void
    {
        $c1 = $this->company();
        $akun = $this->akun($c1, '6-100', 'expense');
        $id = $this->ajukan($c1, $this->owner, $akun);

        $lain = User::factory()->create()->fresh();
        $c2 = $this->company($lain);
        $this->as($lain, $c2)->get(route('web.ledger.budget-requests.show', $id))->assertNotFound();
    }

    public function test_email_terkirim_ke_penyetuju_giliran_lalu_ke_pembuat_saat_final_atau_ditolak(): void
    {
        Mail::fake();
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $admin = $this->anggota($c, 'Admin');
        $akuntan = $this->anggota($c, 'Akuntan');

        $id = $this->ajukan($c, $admin, $akun);
        Mail::assertSent(PlatformBulkMail::class, fn($m) => $m->hasTo($akuntan->email) && str_contains($m->subjekEmail, 'menunggu persetujuan Akuntan'));
        Mail::assertNotSent(PlatformBulkMail::class, fn($m) => $m->hasTo($this->owner->email)); // belum giliran Owner

        $this->setuju($c, $akuntan, $id);
        Mail::assertSent(PlatformBulkMail::class, fn($m) => $m->hasTo($this->owner->email) && str_contains($m->isiEmail, 'persetujuan final'));

        $this->setuju($c, $this->owner, $id);
        Mail::assertSent(PlatformBulkMail::class, fn($m) => $m->hasTo($admin->email) && str_contains($m->subjekEmail, 'disetujui final'));

        $id2 = $this->ajukan($c, $admin, $akun, ['judul' => 'RAB lain']);
        $this->as($akuntan, $c)->post(route('web.ledger.budget-requests.reject', $id2), ['alasan' => 'Terlalu besar']);
        Mail::assertSent(PlatformBulkMail::class, fn($m) => $m->hasTo($admin->email) && str_contains($m->subjekEmail, 'ditolak') && str_contains($m->isiEmail, 'Terlalu besar'));
    }

    public function test_notifikasi_email_bisa_dimatikan_lewat_config(): void
    {
        Mail::fake();
        config(['rab.notifikasi_email' => false]);
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $this->anggota($c, 'Akuntan');
        $this->ajukan($c, $this->anggota($c, 'Admin'), $akun);

        Mail::assertNothingSent();
    }

    private function berkas(string $nama = 'penawaran.pdf', int $kb = 100): UploadedFile
    {
        return UploadedFile::fake()->create($nama, $kb, str_ends_with($nama, '.pdf') ? 'application/pdf' : 'application/octet-stream');
    }

    /** Buat draft (tanpa ajukan) lewat HTTP oleh $by; kembalikan id. */
    private function draft(Company $c, User $by, int $akun): int
    {
        $this->as($by, $c)->post(route('web.ledger.budget-requests.store'), $this->payload($akun))->assertSessionHasNoErrors();

        return (int) BudgetRequest::withoutGlobalScopes()->orderByDesc('id')->value('id');
    }

    public function test_lampiran_diunggah_tampil_diunduh_dan_dihapus(): void
    {
        Storage::fake('local');
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $admin = $this->anggota($c, 'Admin');
        $id = $this->draft($c, $admin, $akun);

        $this->as($admin, $c)->post(route('web.ledger.budget-requests.attachments.store', $id), ['berkas' => $this->berkas()])->assertSessionHas('success');
        $f = \DB::table('files')->first();
        $this->assertSame('penawaran.pdf', $f->nama);
        $this->assertSame(64, strlen($f->checksum));
        Storage::disk('local')->assertExists($f->path);
        $this->assertDatabaseHas('budget_request_attachments', ['budget_request_id' => $id, 'file_id' => $f->id]);
        $this->as($admin, $c)->get(route('web.ledger.budget-requests.show', $id))->assertOk()->assertSee('penawaran.pdf');

        // Owner (anggota lain) boleh mengunduh; berkas privat tidak punya URL publik
        $this->as($this->owner, $c)->get(route('web.ledger.budget-requests.attachments.download', [$id, $f->id]))->assertOk()->assertDownload('penawaran.pdf');

        $this->as($admin, $c)->delete(route('web.ledger.budget-requests.attachments.destroy', [$id, $f->id]))->assertSessionHas('success');
        Storage::disk('local')->assertMissing($f->path);
        $this->assertSame(0, \DB::table('files')->count());
        $this->assertSame(0, \DB::table('budget_request_attachments')->count());
    }

    public function test_lampiran_jenis_ukuran_dan_jumlah_dibatasi(): void
    {
        Storage::fake('local');
        config(['rab.lampiran.maks_berkas' => 2]);
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $id = $this->draft($c, $this->owner, $akun);
        $url = route('web.ledger.budget-requests.attachments.store', $id);

        $this->as($this->owner, $c)->post($url, ['berkas' => $this->berkas('virus.exe')])->assertSessionHasErrors('berkas');
        $this->as($this->owner, $c)->post($url, ['berkas' => $this->berkas('besar.pdf', 6000)])->assertSessionHasErrors('berkas');
        $this->as($this->owner, $c)->post($url, [])->assertSessionHasErrors('berkas');
        $this->as($this->owner, $c)->post($url, ['berkas' => $this->berkas('a.pdf')]);
        $this->as($this->owner, $c)->post($url, ['berkas' => $this->berkas('b.pdf')]);
        $this->as($this->owner, $c)->post($url, ['berkas' => $this->berkas('c.pdf')])->assertSessionHas('error');
        $this->assertSame(2, \DB::table('files')->count());
    }

    public function test_lampiran_terkunci_saat_menunggu_dan_hanya_pembuat_atau_owner_yang_boleh_ubah(): void
    {
        Storage::fake('local');
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $admin = $this->anggota($c, 'Admin');
        $akuntan = $this->anggota($c, 'Akuntan');
        $id = $this->draft($c, $admin, $akun);
        $url = route('web.ledger.budget-requests.attachments.store', $id);

        $this->as($akuntan, $c)->post($url, ['berkas' => $this->berkas()])->assertSessionHas('error'); // bukan pembuat dan bukan Owner
        $this->as($admin, $c)->post($url, ['berkas' => $this->berkas()])->assertSessionHas('success');

        $this->as($admin, $c)->post(route('web.ledger.budget-requests.submit', $id));
        $this->as($admin, $c)->post($url, ['berkas' => $this->berkas('lagi.pdf')])->assertSessionHas('error'); // sudah diajukan
        $fid = \DB::table('files')->value('id');
        $this->as($admin, $c)->delete(route('web.ledger.budget-requests.attachments.destroy', [$id, $fid]))->assertSessionHas('error');
        $this->as($akuntan, $c)->get(route('web.ledger.budget-requests.attachments.download', [$id, $fid]))->assertOk(); // penyetuju tetap bisa melihat lampiran
        $this->assertSame(1, \DB::table('files')->count());
    }

    public function test_lampiran_tidak_bisa_diunduh_dari_perusahaan_lain(): void
    {
        Storage::fake('local');
        $c1 = $this->company();
        $akun = $this->akun($c1, '6-100', 'expense');
        $id = $this->draft($c1, $this->owner, $akun);
        $this->as($this->owner, $c1)->post(route('web.ledger.budget-requests.attachments.store', $id), ['berkas' => $this->berkas()]);
        $fid = \DB::table('files')->value('id');

        $lain = User::factory()->create()->fresh();
        $c2 = $this->company($lain);
        $this->as($lain, $c2)->get(route('web.ledger.budget-requests.attachments.download', [$id, $fid]))->assertNotFound();
    }

    public function test_menghapus_draft_ikut_menghapus_lampiran_dan_berkas_fisik(): void
    {
        Storage::fake('local');
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $id = $this->draft($c, $this->owner, $akun);
        $this->as($this->owner, $c)->post(route('web.ledger.budget-requests.attachments.store', $id), ['berkas' => $this->berkas()]);
        $path = \DB::table('files')->value('path');
        Storage::disk('local')->assertExists($path);

        $this->as($this->owner, $c)->delete(route('web.ledger.budget-requests.destroy', $id))->assertSessionHas('success');
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, \DB::table('files')->count());
    }

    private function jurnal(Company $c, int $debit, int $kredit, string $nominal, string $tanggal = '2026-01-15'): void
    {
        $this->as($this->owner, $c)->post(route('web.ledger.journals.store'), [
            'tanggal' => $tanggal,
            'memo' => 'Uji RAB',
            'lines' => [
                ['account_id' => $debit, 'debit' => $nominal, 'kredit' => '', 'memo' => '', 'contact_id' => ''],
                ['account_id' => $kredit, 'debit' => '', 'kredit' => $nominal, 'memo' => '', 'contact_id' => ''],
            ],
        ])->assertSessionHasNoErrors();
    }

    public function test_monitor_anggaran_menampilkan_rab_menunggu_tanpa_mengubah_angka_anggaran(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $this->in($c, fn() => Budget::create(['nama' => 'RAB 2026', 'tahun' => 2026, 'account_id' => $akun, 'periode' => 1, 'nominal' => '400000', 'is_aktif' => true]));
        $akuntan = $this->anggota($c, 'Akuntan');
        $this->ajukan($c, $this->anggota($c, 'Admin'), $akun); // bulan 1 = 1.000.000 (ganti 400.000), bulan 2 = 1.500.000 (baru)

        $url = route('web.ledger.budget-monitor', ['tahun' => 2026, 'nama' => 'RAB 2026']);
        $this->as($this->owner, $c)->get($url)->assertOk()
            ->assertSee('RAB menunggu')->assertSee('Jika disetujui')
            ->assertSee('+2.100.000,00')   // (1.000.000 - 400.000) + 1.500.000
            ->assertSee('2.500.000,00')    // proyeksi = 400.000 + 2.100.000
            ->assertSee('400.000,00');     // anggaran aktif TIDAK berubah sebelum final

        // sesudah final: kolom pengajuan hilang dan anggaran benar-benar berubah
        $id = (int) BudgetRequest::withoutGlobalScopes()->value('id');
        $this->setuju($c, $akuntan, $id);
        $this->setuju($c, $this->owner, $id);
        $this->as($this->owner, $c)->get($url)->assertOk()->assertDontSee('RAB menunggu')->assertSee('2.500.000,00');
    }

    public function test_monitor_anggaran_memberi_status_hampir_habis_lalu_melebihi(): void
    {
        $c = $this->company();
        $beban = $this->akun($c, '6-100', 'expense');
        $kas = $this->akun($c, '1-100', 'asset');
        $this->in($c, fn() => Budget::create(['nama' => 'Operasional', 'tahun' => 2026, 'account_id' => $beban, 'periode' => 1, 'nominal' => '100000', 'is_aktif' => true]));
        $url = route('web.ledger.budget-monitor', ['tahun' => 2026]);

        $this->as($this->owner, $c)->get($url)->assertOk()->assertSee('Aman');
        $this->jurnal($c, $beban, $kas, '95000');
        $this->as($this->owner, $c)->get($url)->assertOk()->assertSee('Hampir habis');
        $this->jurnal($c, $beban, $kas, '30000');
        $this->as($this->owner, $c)->get($url)->assertOk()->assertSee('Melebihi')->assertSee('125,00%');
    }

    public function test_halaman_rab_menunjukkan_anggaran_saat_ini_dan_realisasi_bulan_itu_untuk_penyetuju(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $kas = $this->akun($c, '1-100', 'asset');
        $this->in($c, fn() => Budget::create(['nama' => 'RAB 2026', 'tahun' => 2026, 'account_id' => $akun, 'periode' => 1, 'nominal' => '400000', 'is_aktif' => true]));
        $this->jurnal($c, $akun, $kas, '250000');
        $akuntan = $this->anggota($c, 'Akuntan');
        $id = $this->ajukan($c, $this->anggota($c, 'Admin'), $akun);

        $this->as($akuntan, $c)->get(route('web.ledger.budget-requests.show', $id))->assertOk()
            ->assertSee('Anggaran saat ini')->assertSee('Realisasi bulan itu')->assertSee('Rp 400.000')->assertSee('Rp 250.000');

        $this->setuju($c, $akuntan, $id);
        $this->setuju($c, $this->owner, $id);
        $this->as($this->owner, $c)->get(route('web.ledger.budget-requests.show', $id))->assertOk()
            ->assertDontSee('Anggaran saat ini')->assertSee('Lihat di Monitor Anggaran')->assertSee('Sebelumnya');
    }

    /** Data cetak dan HTML-nya (tanpa membaca biner PDF). */
    private function dataCetak(Company $c, int $id, ?User $by = null): array
    {
        return $this->in($c, fn() => app(BudgetRequestPrinter::class)->data(BudgetRequest::query()->findOrFail($id), $by ?? $this->owner));
    }

    public function test_cetak_pdf_inline_dan_unduh_serta_dicatat_di_audit(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $id = $this->draft($c, $this->owner, $akun);

        $r = $this->as($this->owner, $c)->get(route('web.ledger.budget-requests.print', $id))->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringContainsString("inline; filename=\"RAB-draft-{$id}.pdf\"", $r->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $r->getContent());

        $r2 = $this->as($this->owner, $c)->get(route('web.ledger.budget-requests.print', [$id, 'unduh' => 1]))->assertOk();
        $this->assertStringContainsString('attachment;', $r2->headers->get('Content-Disposition'));
        $this->assertSame(2, \DB::table('audit_logs')->where('entity_type', 'budget_request')->where('aksi', 'print')->count());
    }

    public function test_cetak_butuh_hak_print_dan_tidak_lintas_perusahaan(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $id = $this->draft($c, $this->owner, $akun);
        $url = route('web.ledger.budget-requests.print', $id);

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($url)->assertRedirect(route('web.login'));
        $this->as($this->anggota($c, 'Kasir'), $c)->get($url)->assertForbidden();
        $this->as($this->anggota($c, 'Admin'), $c)->get($url)->assertOk(); // Admin level C punya hak print

        $lain = User::factory()->create()->fresh();
        $this->as($lain, $this->company($lain))->get($url)->assertNotFound();
    }

    public function test_data_cetak_matriks_total_dan_pita_status_mengikuti_status_rab(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $akuntan = $this->anggota($c, 'Akuntan');
        $admin = $this->anggota($c, 'Admin');
        $id = $this->ajukan($c, $admin, $akun);

        $d = $this->dataCetak($c, $id);
        $this->assertSame('2500000.0000', $d['matriks']['total']);
        $this->assertSame('1000000.0000', $d['matriks']['rows'][0]['bulan'][1]);
        $this->assertSame('1500000.0000', $d['matriks']['rows'][0]['bulan'][2]);
        $this->assertNull($d['matriks']['rows'][0]['bulan'][3]);
        $this->assertStringContainsString('MENUNGGU PERSETUJUAN', $d['banner']['teks']);
        $this->assertTrue($d['pivot']);

        $this->setuju($c, $akuntan, $id);
        $this->setuju($c, $this->owner, $id);
        $d = $this->dataCetak($c, $id);
        $this->assertStringContainsString('DISETUJUI FINAL', $d['banner']['teks']);
        $labels = array_column($d['tanda_tangan'], 'label');
        $this->assertSame(['Disusun oleh', 'Akuntan', 'Owner (final)'], $labels);
        $this->assertSame($akuntan->name, $d['tanda_tangan'][1]['nama']);
        $this->assertSame($this->owner->name, $d['tanda_tangan'][2]['nama']);

        $html = $this->in($c, fn() => view('pages.budget-requests.print', $d)->render());
        $this->assertStringContainsString('RENCANA ANGGARAN BIAYA', $html);
        $this->assertStringContainsString('DISETUJUI FINAL', $html);
        $this->assertStringContainsString($akuntan->name, $html);
        $this->assertStringContainsString('2.500.000', $html);
    }

    public function test_cetak_mengikuti_desain_cetakan_header_footer_tanda_tangan_dan_potret(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $this->in($c, fn() => PrintTemplate::create([
            'doc_type' => 'budget_request',
            'nama' => 'RAB Resmi',
            'ukuran_kertas' => 'A5',
            'orientasi' => 'portrait',
            'is_default' => true,
            'is_aktif' => true,
            'layout_json' => ['header' => ['teks' => 'Dokumen internal rahasia', 'tampil_alamat' => true], 'footer' => ['teks' => 'Simpan 5 tahun', 'tanda_tangan' => ['Pemohon', 'Kepala Keuangan', 'Direktur']]],
        ]));
        $this->in($c, fn() => $c->forceFill(['alamat' => 'Jl. Malioboro 1, Yogyakarta'])->save());
        $id = $this->draft($c, $this->owner, $akun);

        $d = $this->dataCetak($c, $id);
        $this->assertSame('A5', $d['kertas']);
        $this->assertSame('portrait', $d['orientasi']);
        $this->assertFalse($d['pivot']);
        $this->assertSame(['Pemohon', 'Kepala Keuangan', 'Direktur'], array_column($d['tanda_tangan'], 'label'));
        $this->assertSame(2, count($d['daftar']));
        $html = $this->in($c, fn() => view('pages.budget-requests.print', $d)->render());
        foreach (['Dokumen internal rahasia', 'Simpan 5 tahun', 'Kepala Keuangan', 'Jl. Malioboro 1, Yogyakarta', 'DRAFT'] as $t) {
            $this->assertStringContainsString($t, $html);
        }

        // desain nonaktif tidak dipakai
        $this->in($c, fn() => PrintTemplate::query()->update(['is_aktif' => false]));
        $d = $this->dataCetak($c, $id);
        $this->assertSame('landscape', $d['orientasi']);
        $this->assertNull($d['header_teks']);
    }

    public function test_halaman_rab_menampilkan_tombol_cetak_hanya_bagi_yang_berhak(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $id = $this->draft($c, $this->owner, $akun);

        $this->as($this->owner, $c)->get(route('web.ledger.budget-requests.show', $id))->assertOk()->assertSee('Cetak PDF');
    }
}
