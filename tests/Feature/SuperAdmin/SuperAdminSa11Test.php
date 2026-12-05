<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\User;
use App\Services\Platform\Integrity\IntegrityChecker;
use App\Services\SuperAdmin\SubscriptionAdminService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-11: cek sisa tagihan pembelian, batas ukuran berkas di titik unggah tenant, dan coba ulang job gagal. Tanpa DDL di tes (MySQL commit implisit merusak RefreshDatabase). */
class SuperAdminSa11Test extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    private function faktur(int $cid, string $status, string $total, string $dibayar, string $sisa): void
    {
        DB::table('purchase_invoices')->insert([
            'public_id' => (string) Str::ulid(), 'company_id' => $cid, 'tanggal' => '2026-03-01', 'status' => $status, 'no_faktur_pemasok' => 'F-' . Str::random(8),
            'total' => $total, 'total_dibayar' => $dibayar, 'sisa_tagihan' => $sisa, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_cek_sisa_tagihan_pembelian_menghitung_hanya_yang_tidak_wajar_dan_terposting(): void
    {
        $c = $this->company();
        $cek = app(IntegrityChecker::class);
        $this->assertSame(0, $cek->checkCompany($c->id)['sisa_tagihan_beli']);

        $this->faktur($c->id, 'posted', '100', '0', '100');   // wajar
        $this->faktur($c->id, 'posted', '100', '40', '60');    // wajar (sebagian)
        $this->faktur($c->id, 'posted', '100', '0', '70');     // wajar (retur mengurangi sisa)
        $this->assertSame(0, $cek->checkCompany($c->id)['sisa_tagihan_beli']);

        $this->faktur($c->id, 'posted', '100', '0', '150');    // sisa > total
        $this->faktur($c->id, 'posted', '100', '120', '0');    // terbayar > total
        $this->faktur($c->id, 'void', '100', '0', '150');      // void: diabaikan
        $this->faktur($c->id, 'draft', '100', '0', '150');     // draft: diabaikan
        $hasil = $cek->checkCompany($c->id);
        // sisa negatif tidak diuji: check constraint database sudah melarangnya (chk_purchase_invoices_0)
        $this->assertSame(2, $hasil['sisa_tagihan_beli']);
        $this->assertSame(0, $hasil['sisa_tagihan']); // cek penjualan tidak terpengaruh
    }

    public function test_cek_pembelian_tercatat_sebagai_temuan_dan_tampil_dengan_label(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->faktur($c->id, 'posted', '100', '0', '150');

        $this->asAdmin($a)->post(route('sa.health.integrity.run'), ['alasan' => 'Cek manual'])->assertSessionHas('success');
        $run = DB::table('platform_integrity_runs')->latest('id')->first();
        $this->assertSame('temuan', $run->status);
        $f = DB::table('platform_integrity_findings')->where('run_id', $run->id)->where('cek', 'sisa_tagihan_beli')->first();
        $this->assertSame(1, (int) $f->jumlah);
        $this->asAdmin($a)->get(route('sa.health.index'))->assertOk()->assertSee('Sisa tagihan faktur pembelian wajar');
    }

    private function batasi($company, int $mb): void
    {
        $admin = User::query()->where('is_admin_platform', true)->first() ?? $this->makeAdmin('sa9@platform.test');
        $id = (int) DB::table('platform_plans')->where('kode', 'free')->value('id');
        DB::table('platform_plans')->where('id', $id)->update(['max_file_mb' => $mb]);
        app(SubscriptionAdminService::class)->assign($admin, $company, $id, 'active', null, null, 'Pasang paket uji');
    }

    private function unggah($c, int $kb)
    {
        return $this->as($this->owner, $c)->post(route('web.cashbank.statements.read'), [
            'bank_account_id' => 1, 'periode_mulai' => '2026-01-01', 'periode_selesai' => '2026-01-31', 'saldo_awal' => '0', 'saldo_akhir' => '0',
            'berkas' => UploadedFile::fake()->create('rk.csv', $kb, 'text/csv'),
        ]);
    }

    public function test_unggah_rekening_koran_ditolak_bila_melebihi_batas_paket(): void
    {
        $c = $this->company();
        $this->batasi($c, 1);
        $r = $this->unggah($c, 1500); // lolos validasi 2 MB bawaan, tetapi melebihi batas paket 1 MB
        $r->assertSessionHasErrors('berkas');
        $this->assertStringContainsString('melebihi batas paket', session('errors')->first('berkas'));
    }

    public function test_unggah_dalam_batas_paket_lolos_pemeriksaan_ukuran(): void
    {
        $c = $this->company();
        $this->batasi($c, 1);
        // berkas kosong lolos ukuran, lalu ditolak karena isinya kosong (pesan lain, bukan batas paket)
        $this->unggah($c, 100)->assertSessionHasErrors(['berkas' => 'Pilih berkas CSV atau tempel isinya.']);
    }

    public function test_coba_ulang_job_gagal_berhasil_menghapus_dari_daftar_dan_tercatat(): void
    {
        [$a] = $this->duaAdmin();
        DB::table('failed_jobs')->insert([
            'uuid' => 'uuid-coba-ulang', 'connection' => 'sync', 'queue' => 'default', 'failed_at' => now(),
            'payload' => json_encode(['uuid' => 'uuid-coba-ulang', 'displayName' => 'App\\Jobs\\JobUji', 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'maxTries' => null, 'data' => ['commandName' => 'App\\Jobs\\JobUji']]),
            'exception' => "RuntimeException: gagal\n#0 trace",
        ]);
        $this->asAdmin($a)->get(route('sa.health.index'))->assertOk()->assertSee('App\\Jobs\\JobUji');

        $this->asAdmin($a)->post(route('sa.health.jobs.retry', 'uuid-coba-ulang'), [])->assertSessionHasErrors('alasan');
        $this->assertDatabaseHas('failed_jobs', ['uuid' => 'uuid-coba-ulang']);

        $this->asAdmin($a)->post(route('sa.health.jobs.retry', 'uuid-coba-ulang'), ['alasan' => 'Penyebab sudah diperbaiki'])->assertSessionHas('success');
        $this->assertDatabaseMissing('failed_jobs', ['uuid' => 'uuid-coba-ulang']);
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'queue.retry', 'target_label' => 'uuid-coba-ulang', 'alasan' => 'Penyebab sudah diperbaiki']);
        $this->asAdmin($a)->get(route('sa.health.index'))->assertOk()->assertDontSee('App\\Jobs\\JobUji');

        // dicoba ulang kedua kali: sudah tidak ada
        $this->asAdmin($a)->post(route('sa.health.jobs.retry', 'uuid-coba-ulang'), ['alasan' => 'Coba sekali lagi'])->assertSessionHasErrors('form');
    }
}
