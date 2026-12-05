<?php

namespace Tests\Feature\SuperAdmin;

use Tests\Feature\Web\Concerns\PanelTestHelpers;
use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class SuperAdminAccountAuditTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    public function test_pencabutan_ditolak_bila_sisa_kurang_dari_dua(): void
    {
        [$a, $b] = $this->duaAdmin();
        $this->asAdmin($a)->post(route('sa.admins.revoke', $b->public_id), ['alasan' => 'Rotasi tugas'])->assertSessionHasErrors('form');
        $this->assertTrue($b->fresh()->is_admin_platform);
        $this->assertDatabaseMissing('platform_audit_logs', ['aksi' => 'admin.revoke']);
    }

    public function test_pencabutan_boleh_bila_sisa_tetap_dua_dan_hanya_oleh_admin_lain(): void
    {
        [$a, $b] = $this->duaAdmin();
        $c = $this->makeAdmin('sa3@platform.test');
        $this->asAdmin($a)->post(route('sa.admins.revoke', $a->public_id), ['alasan' => 'Mencabut diri sendiri'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->post(route('sa.admins.revoke', $c->public_id), ['alasan' => 'Pindah tugas'])->assertSessionHas('success');
        $this->assertFalse($c->fresh()->is_admin_platform);
        $this->assertNotNull($c->fresh()->session_revoked_at);
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'admin.revoke', 'target_id' => $c->id]);
    }

    public function test_menangguhkan_super_admin_juga_tunduk_pada_minimal_dua(): void
    {
        [$a, $b] = $this->duaAdmin();
        $this->asAdmin($a)->post(route('sa.users.suspend', $b->public_id), ['alasan' => 'Akun mencurigakan'])->assertSessionHasErrors('form');
        $this->assertSame('active', $b->fresh()->status);
    }

    public function test_pemberian_hak_hanya_untuk_akun_tanpa_keanggotaan_perusahaan(): void
    {
        [$a] = $this->duaAdmin();
        $this->company(); // owner kini anggota perusahaan
        $this->asAdmin($a)->post(route('sa.admins.grant'), ['email' => 'owner@contoh.test', 'alasan' => 'Perlu akses'])->assertSessionHasErrors('form');
        $this->assertFalse($this->owner->fresh()->is_admin_platform);

        $lone = User::factory()->create(['email' => 'ops@contoh.test'])->fresh();
        $this->asAdmin($a)->post(route('sa.admins.grant'), ['email' => 'ops@contoh.test', 'alasan' => 'Tim operasional baru'])->assertSessionHas('success');
        $this->assertTrue($lone->fresh()->is_admin_platform);
        $this->assertSame($a->id, (int) $lone->fresh()->platform_granted_by);
    }

    public function test_buat_super_admin_baru_lewat_menu_wajib_alasan_dan_2fa_saat_masuk(): void
    {
        [$a] = $this->duaAdmin();
        $data = ['name' => 'Ops Baru', 'email' => 'ops2@platform.test', 'password' => 'KataSandiPanjang123'];
        $this->asAdmin($a)->post(route('sa.admins.store'), $data)->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.admins.store'), $data + ['alasan' => 'Tambah personel'])->assertSessionHas('success');
        $baru = User::query()->where('email', 'ops2@platform.test')->first();
        $this->assertTrue($baru->is_admin_platform);
        $this->actingAs($baru, 'web')->get('/platform')->assertRedirect(route('sa.2fa.setup'));
    }

    public function test_hanya_super_admin_yang_bisa_mengelola_hak(): void
    {
        $this->actingAs($this->owner, 'web')->post(route('sa.admins.grant'), ['email' => $this->owner->email, 'alasan' => 'naikkan saya'])->assertForbidden();
        $this->assertFalse($this->owner->fresh()->is_admin_platform);
    }

    public function test_perintah_artisan_membuat_super_admin_pertama_dan_menolak_yang_kedua_tanpa_force(): void
    {
        $this->artisan('platform:make-super-admin', ['email' => 'pertama@platform.test', '--password' => 'KataSandiPanjang123'])->assertExitCode(0);
        $u = User::query()->where('email', 'pertama@platform.test')->first();
        $this->assertTrue($u->is_admin_platform);
        $this->assertFalse($u->hasTwoFactorEnabled());
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'admin.create_cli', 'target_id' => $u->id]);

        $this->artisan('platform:make-super-admin', ['email' => 'kedua@platform.test', '--password' => 'KataSandiPanjang123'])->assertExitCode(1);
        $this->artisan('platform:make-super-admin', ['email' => 'anggota@platform.test', '--password' => 'pendek'])->assertExitCode(1);
        $this->assertDatabaseMissing('users', ['email' => 'kedua@platform.test']);
    }

    public function test_perintah_artisan_menolak_email_anggota_perusahaan(): void
    {
        $this->company();
        $this->artisan('platform:make-super-admin', ['email' => 'owner@contoh.test', '--password' => 'KataSandiPanjang123'])->assertExitCode(1);
        $this->assertFalse($this->owner->fresh()->is_admin_platform);
    }

    public function test_log_platform_tidak_bisa_diubah_atau_dihapus(): void
    {
        $log = PlatformAuditLog::record($this->makeAdmin(), 'uji.aksi', 'company', 1, 'PT Uji', 'alasan uji');

        try {
            $log->update(['alasan' => 'diubah']);
            $this->fail('Model harus menolak update.');
        } catch (\LogicException) {
        }
        try {
            $log->delete();
            $this->fail('Model harus menolak delete.');
        } catch (\LogicException) {
        }
        // Pengaman kedua: trigger database, melewati model
        $this->expectException(QueryException::class);
        DB::table('platform_audit_logs')->where('id', $log->id)->update(['alasan' => 'diubah lewat query']);
    }

    public function test_log_platform_tidak_bisa_dihapus_lewat_query(): void
    {
        $log = PlatformAuditLog::record(null, 'uji.aksi');
        $this->expectException(QueryException::class);
        DB::table('platform_audit_logs')->where('id', $log->id)->delete();
    }

    public function test_halaman_audit_hanya_baca_dengan_filter(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->post(route('sa.companies.suspend', $c->public_id), ['alasan' => 'Tunggakan tagihan']);
        $this->asAdmin($a)->get('/platform/audit?aksi=company.')->assertOk()->assertSee('company.suspend')->assertSee('Tunggakan tagihan');
        $this->asAdmin($a)->get('/platform/audit?aksi=user.')->assertOk()->assertDontSee('company.suspend');
        // tidak ada rute ubah/hapus audit
        $this->asAdmin($a)->delete('/platform/audit')->assertStatus(405);
        $this->asAdmin($a)->put('/platform/audit', [])->assertStatus(405);
    }
}
