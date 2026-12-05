<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\User;
use App\Services\Platform\Integrity\IntegrityChecker;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-4 Menu 9: kesehatan sistem (antrean, HPP macet, integritas, mode pemeliharaan). */
class SuperAdminHealthTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    public function test_menu_menolak_tamu_dan_pengguna_tenant(): void
    {
        foreach (['/platform/kesehatan', '/platform/backup-data'] as $u) {
            $this->get($u)->assertRedirect(route('sa.login'));
        }
        foreach (['/platform/kesehatan', '/platform/backup-data'] as $u) {
            $this->actingAs($this->owner, 'web')->get($u)->assertForbidden();
        }
        $this->actingAs($this->owner, 'web')->post(route('sa.health.maintenance.disable'), ['alasan' => 'coba saja'])->assertForbidden();
    }

    public function test_mode_pemeliharaan_memblokir_tenant_tetapi_tidak_platform_dan_webhook(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();

        $this->asAdmin($a)->post(route('sa.health.maintenance.enable'), ['pesan' => 'Upgrade database'])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.health.maintenance.enable'), ['pesan' => 'Upgrade database', 'alasan' => 'Migrasi terjadwal'])->assertSessionHas('success');
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'maintenance.enable', 'alasan' => 'Migrasi terjadwal']);

        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertStatus(503)->assertSee('Upgrade database');
        $this->asAdmin($a)->get(route('sa.health.index'))->assertOk()->assertSee('AKTIF');
        $this->assertNotSame(503, $this->postJson('/api/v1/webhooks/midtrans', [])->getStatusCode());

        $this->asAdmin($a)->post(route('sa.health.maintenance.disable'), ['alasan' => 'Selesai'])->assertSessionHas('success');
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertOk();
        $this->asAdmin($a)->post(route('sa.health.maintenance.disable'), ['alasan' => 'Sekali lagi'])->assertSessionHasErrors('form');
    }

    public function test_job_gagal_tampil_tanpa_payload_dan_pesan_galat_dan_bisa_dihapus(): void
    {
        [$a] = $this->duaAdmin();
        DB::table('failed_jobs')->insert([
            'uuid' => 'abc-123', 'connection' => 'database', 'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\JobUji', 'data' => ['rahasia' => 'ISI-TENANT-RAHASIA']]),
            'exception' => "RuntimeException: INI-DATA-TENANT-DI-PESAN\n#0 trace", 'failed_at' => now(),
        ]);
        $this->asAdmin($a)->get(route('sa.health.index'))->assertOk()->assertSee('App\\Jobs\\JobUji')->assertSee('RuntimeException')
            ->assertDontSee('ISI-TENANT-RAHASIA')->assertDontSee('INI-DATA-TENANT-DI-PESAN');

        $this->asAdmin($a)->post(route('sa.health.jobs.forget', 'abc-123'), [])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.health.jobs.forget', 'abc-123'), ['alasan' => 'Sudah dibereskan'])->assertSessionHas('success');
        $this->assertDatabaseMissing('failed_jobs', ['uuid' => 'abc-123']);
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'queue.forget', 'target_label' => 'abc-123']);
        $this->asAdmin($a)->post(route('sa.health.jobs.retry', 'tidak-ada'), ['alasan' => 'Coba ulang'])->assertSessionHasErrors('form');
    }

    public function test_hitung_ulang_hpp_manual_dicatat(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->post(route('sa.health.recalc.run', $c->getKey()), ['alasan' => 'Cek rutin'])->assertSessionHas('success');
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'recalc.run', 'target_label' => $c->nama]);
        $this->asAdmin($a)->post(route('sa.health.recalc.run', 999999), ['alasan' => 'Cek rutin'])->assertSessionHasErrors('form');
    }

    public function test_integritas_bersih_temuan_dan_galat_tercatat_tanpa_nilai(): void
    {
        [$a] = $this->duaAdmin();
        $this->company();

        $this->asAdmin($a)->post(route('sa.health.integrity.run'), ['alasan' => 'Cek manual'])->assertSessionHas('success');
        $run = DB::table('platform_integrity_runs')->latest('id')->first();
        $this->assertSame('ok', $run->status);
        $this->assertSame(1, (int) $run->perusahaan_diperiksa);
        $this->assertSame(0, DB::table('platform_integrity_findings')->count());
        $this->asAdmin($a)->get(route('sa.dashboard'))->assertOk()->assertSee('bersih');

        $mock = new class extends IntegrityChecker {
            public function checkCompany(int $cid): array
            {
                return ['jurnal_seimbang' => 3, 'saldo_akun' => null, 'saldo_stok' => 0, 'sisa_tagihan' => 0];
            }
        };
        $this->app->instance(IntegrityChecker::class, $mock);
        $this->asAdmin($a)->post(route('sa.health.integrity.run'), ['alasan' => 'Cek ulang'])->assertSessionHas('success');
        $run = DB::table('platform_integrity_runs')->latest('id')->first();
        $this->assertSame('temuan', $run->status);
        $this->assertSame(3, (int) $run->total_temuan);
        $this->assertSame(2, DB::table('platform_integrity_findings')->where('run_id', $run->id)->count());
        $this->asAdmin($a)->get(route('sa.health.index'))->assertOk()->assertSee('pemeriksaan galat');
    }

    public function test_perintah_integritas_dan_pemeriksaan_nyata_pada_perusahaan_kosong(): void
    {
        $this->company();
        $this->artisan('platform:integrity-check')->assertSuccessful();
        $this->assertSame('ok', DB::table('platform_integrity_runs')->latest('id')->value('status'));
    }
}
