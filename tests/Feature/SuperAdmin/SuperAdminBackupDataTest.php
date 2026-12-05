<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-4 Menu 10: backup (driver fake), uji restore, permintaan data pribadi (UU PDP), retensi. */
class SuperAdminBackupDataTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        config(['platform_ops.backup_driver' => 'fake']);
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    public function test_backup_fake_uji_restore_dan_catatan_eksternal(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->get(route('sa.data.index'))->assertOk()->assertSee('belum ada backup sukses')->assertSee('Driver backup = fake');

        $this->asAdmin($a)->post(route('sa.data.backup.run'), ['jenis' => 'full'])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.data.backup.run'), ['jenis' => 'full', 'alasan' => 'Sebelum upgrade'])->assertSessionHas('success');
        $b = DB::table('platform_backup_runs')->where('jenis', 'full')->first();
        $this->assertSame('sukses', $b->status);
        $this->assertSame(hash('sha256', $b->lokasi_label), $b->checksum);
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'backup.run', 'alasan' => 'Sebelum upgrade']);

        $this->asAdmin($a)->post(route('sa.data.backup.test', $b->id), ['alasan' => 'Uji kuartal'])->assertSessionHas('success');
        $t = DB::table('platform_backup_runs')->where('jenis', 'uji_restore')->first();
        $this->assertSame('sukses', $t->status);
        $this->assertSame((int) $b->id, (int) $t->sumber_id);

        // checksum rusak -> uji gagal
        DB::table('platform_backup_runs')->where('id', $b->id)->update(['checksum' => 'rusak']);
        $this->asAdmin($a)->post(route('sa.data.backup.test', $b->id), ['alasan' => 'Uji ulang'])->assertSessionHas('success');
        $this->assertSame('gagal', DB::table('platform_backup_runs')->where('jenis', 'uji_restore')->latest('id')->value('status'));

        $this->asAdmin($a)->post(route('sa.data.backup.external'), ['jenis' => 'full', 'ukuran_mb' => 512, 'lokasi_label' => 's3://bucket-cadangan/2026-12-08', 'alasan' => 'XtraBackup malam'])->assertSessionHas('success');
        $x = DB::table('platform_backup_runs')->where('driver', 'manual')->first();
        $this->assertSame(512 * 1048576, (int) $x->ukuran_bytes);
        $this->asAdmin($a)->post(route('sa.data.backup.test', $x->id), ['alasan' => 'Uji eksternal'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->post(route('sa.data.backup.test', 99999), ['alasan' => 'Tidak ada'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->get(route('sa.dashboard'))->assertOk()->assertDontSee('belum ada backup');
    }

    public function test_peringatan_backup_usang(): void
    {
        [$a] = $this->duaAdmin();
        DB::table('platform_backup_runs')->insert(['jenis' => 'full', 'driver' => 'manual', 'status' => 'sukses', 'mulai' => now()->subDays(3), 'selesai' => now()->subDays(3)]);
        $this->asAdmin($a)->get(route('sa.data.index'))->assertOk()->assertSee('lebih tua dari');
    }

    public function test_anonimisasi_akun_mempertahankan_dokumen_dan_tidak_membocorkan_email(): void
    {
        [$a] = $this->duaAdmin();
        $u = User::factory()->create(['email' => 'budi.rahasia@contoh.test', 'password' => 'Rahasia12345'])->fresh();
        DB::table('login_histories')->insert(['user_id' => $u->getKey(), 'email' => $u->email, 'success' => 1, 'area' => 'panel', 'ip' => '10.1.2.3', 'user_agent' => 'UA', 'created_at' => now()]);

        $this->asAdmin($a)->post(route('sa.data.requests.store'), ['email' => 'admin-tidak-ada@x.test', 'jenis' => 'hapus'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->post(route('sa.data.requests.store'), ['email' => $a->email, 'jenis' => 'hapus'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->post(route('sa.data.requests.store'), ['email' => $u->email, 'jenis' => 'hapus'])->assertSessionHas('success');
        $this->asAdmin($a)->post(route('sa.data.requests.store'), ['email' => $u->email, 'jenis' => 'hapus'])->assertSessionHasErrors('form');
        $req = DB::table('platform_data_requests')->first();
        $this->assertStringNotContainsString('budi.rahasia', $req->label);

        $this->asAdmin($a)->post(route('sa.data.requests.anonymize', $req->id), [])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.data.requests.anonymize', $req->id), ['alasan' => 'Permintaan subjek data'])->assertSessionHas('success');

        $u->refresh();
        $this->assertSame('terhapus+' . $u->getKey() . '@invalid.local', $u->email);
        $this->assertSame('suspended', $u->status);
        $this->assertNotNull($u->session_revoked_at);
        $this->assertNull(DB::table('login_histories')->where('user_id', $u->getKey())->value('ip'));
        $this->assertSame('selesai', DB::table('platform_data_requests')->where('id', $req->id)->value('status'));
        $log = DB::table('platform_audit_logs')->where('aksi', 'datareq.anonymize')->first();
        $this->assertStringNotContainsString('budi.rahasia', json_encode($log));
        $this->asAdmin($a)->post(route('sa.data.requests.anonymize', $req->id), ['alasan' => 'Ulang'])->assertSessionHasErrors('form');
    }

    public function test_pemilik_tunggal_perusahaan_aktif_tidak_bisa_dianonimkan(): void
    {
        [$a] = $this->duaAdmin();
        $this->company();
        $this->asAdmin($a)->post(route('sa.data.requests.store'), ['email' => $this->owner->email, 'jenis' => 'hapus'])->assertSessionHas('success');
        $id = DB::table('platform_data_requests')->value('id');
        $this->asAdmin($a)->post(route('sa.data.requests.anonymize', $id), ['alasan' => 'Permintaan subjek data'])->assertSessionHasErrors('form');
        $this->assertSame('owner@contoh.test', $this->owner->fresh()->email);
        $this->assertSame('diterima', DB::table('platform_data_requests')->where('id', $id)->value('status'));
    }

    public function test_ekspor_dan_tolak_permintaan(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->post(route('sa.data.requests.store'), ['email' => $this->owner->email, 'jenis' => 'ekspor'])->assertSessionHas('success');
        $id = DB::table('platform_data_requests')->value('id');
        $this->asAdmin($a)->post(route('sa.data.requests.anonymize', $id), ['alasan' => 'Salah jenis'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->post(route('sa.data.requests.export', $id), ['alasan' => 'Permintaan subjek'])->assertOk()->assertJsonPath('akun.email', 'owner@contoh.test')->assertJsonStructure(['akun', 'keanggotaan', 'riwayat_login']);
        $this->assertSame('selesai', DB::table('platform_data_requests')->where('id', $id)->value('status'));

        $this->asAdmin($a)->post(route('sa.data.requests.store'), ['email' => $this->owner->email, 'jenis' => 'hapus'])->assertSessionHas('success');
        $id2 = DB::table('platform_data_requests')->where('jenis', 'hapus')->value('id');
        $this->asAdmin($a)->post(route('sa.data.requests.reject', $id2), ['alasan' => 'Identitas tidak terverifikasi'])->assertSessionHas('success');
        $this->assertSame('ditolak', DB::table('platform_data_requests')->where('id', $id2)->value('status'));
    }

    public function test_retensi_menghapus_data_lama_saja_dan_tidak_menyentuh_audit(): void
    {
        [$a] = $this->duaAdmin();
        DB::table('login_histories')->insert([
            ['user_id' => null, 'email' => null, 'success' => 1, 'area' => 'panel', 'created_at' => now()->subDays(400)],
            ['user_id' => null, 'email' => null, 'success' => 1, 'area' => 'panel', 'created_at' => now()->subDays(10)],
        ]);
        DB::table('failed_jobs')->insert(['uuid' => 'lama-1', 'connection' => 'd', 'queue' => 'q', 'payload' => '{}', 'exception' => 'E', 'failed_at' => now()->subDays(60)]);
        $audit = DB::table('platform_audit_logs')->count();

        $this->asAdmin($a)->put(route('sa.data.retention.update', 'login_histories'), ['hari' => 3, 'alasan' => 'Terlalu pendek'])->assertSessionHasErrors('hari');
        $this->asAdmin($a)->put(route('sa.data.retention.update', 'login_histories'), ['hari' => 365, 'is_active' => 1, 'alasan' => 'Tetap setahun'])->assertSessionHas('success');
        $this->asAdmin($a)->post(route('sa.data.retention.run'), ['alasan' => 'Rutin'])->assertSessionHas('success');

        $this->assertSame(1, DB::table('login_histories')->where('area', 'panel')->count());
        $this->assertSame(0, DB::table('failed_jobs')->where('uuid', 'lama-1')->count());
        $this->assertGreaterThanOrEqual($audit, DB::table('platform_audit_logs')->count());
        $this->assertSame(1, (int) DB::table('platform_retention_policies')->where('kunci', 'login_histories')->value('terakhir_dihapus'));
        $this->artisan('platform:retention')->assertSuccessful();
    }
}
