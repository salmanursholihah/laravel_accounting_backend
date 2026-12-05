<?php

namespace Tests\Feature\SuperAdmin;

use Tests\Feature\Web\Concerns\PanelTestHelpers;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

class SuperAdminCompanyUserTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    public function test_aksi_sensitif_wajib_alasan(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->post(route('sa.companies.suspend', $c->public_id), [])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.companies.suspend', $c->public_id), ['alasan' => 'x'])->assertSessionHasErrors('alasan');
        $this->assertSame('active', $c->fresh()->status);
        $this->assertDatabaseMissing('platform_audit_logs', ['aksi' => 'company.suspend']);
    }

    public function test_suspend_menegakkan_status_dan_tercatat_di_audit(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->post(route('sa.companies.suspend', $c->public_id), ['alasan' => 'Tunggakan tagihan'])->assertSessionHas('success');

        $this->assertSame('suspended', $c->fresh()->status);
        $this->assertDatabaseHas('platform_audit_logs', ['actor_id' => $a->id, 'aksi' => 'company.suspend', 'target_type' => 'company', 'target_id' => $c->id, 'alasan' => 'Tunggakan tagihan']);
        $log = PlatformAuditLog::query()->where('aksi', 'company.suspend')->first();
        $this->assertNotNull($log->ip);

        // Anggota tidak bisa memakai perusahaan lagi: sesi yang sedang berjalan keluar dari perusahaan
        $this->as($this->owner, $c)->get('/panel')->assertRedirect(route('web.company.choose'));
        // dan login baru ditolak dengan pesan jelas (LoginController tidak lagi hanya menyaring users.status)
        $this->app['auth']->forgetGuards();
        $this->post(route('web.login.store'), ['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])
            ->assertSessionHasErrors(['email' => 'Perusahaan Anda sedang ditangguhkan. Hubungi pengelola platform.']);
        $this->assertGuest('web');
        $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost'])
            ->postJson('/api/v1/auth/login', ['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->assertStatus(422);
    }

    public function test_aktifkan_kembali_membuka_login_dan_suspend_ganda_ditolak(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->post(route('sa.companies.suspend', $c->public_id), ['alasan' => 'Alasan awal'])->assertSessionHas('success');
        $this->asAdmin($a)->post(route('sa.companies.suspend', $c->public_id), ['alasan' => 'Alasan awal'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->post(route('sa.companies.activate', $c->public_id), ['alasan' => 'Sudah bayar'])->assertSessionHas('success');
        $this->assertSame('active', $c->fresh()->status);
        $this->post(route('web.login.store'), ['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->owner, 'web');
    }

    public function test_pengguna_dengan_perusahaan_lain_yang_aktif_tetap_bisa_masuk(): void
    {
        [$a] = $this->duaAdmin();
        $c1 = $this->company();
        $c2 = $this->company();
        $this->asAdmin($a)->post(route('sa.companies.suspend', $c1->public_id), ['alasan' => 'Pelanggaran syarat'])->assertSessionHas('success');
        $this->post(route('web.login.store'), ['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->owner, 'web');
    }

    public function test_tutup_perusahaan_bersifat_final(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->post(route('sa.companies.close', $c->public_id), ['alasan' => 'Permintaan pemilik'])->assertSessionHas('success');
        $this->assertSame('closed', $c->fresh()->status);
        $this->asAdmin($a)->post(route('sa.companies.activate', $c->public_id), ['alasan' => 'Coba buka lagi'])->assertSessionHasErrors('form');
        $this->assertSame('closed', $c->fresh()->status);
    }

    public function test_ganti_pemilik_wajib_alasan_dan_pemilik_baru_anggota_aktif(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $baru = $this->anggota($c, 'Akuntan');
        $luar = User::factory()->create()->fresh();

        $this->asAdmin($a)->post(route('sa.companies.owner', $c->public_id), ['pemilik_baru' => $baru->public_id])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.companies.owner', $c->public_id), ['pemilik_baru' => $luar->public_id, 'alasan' => 'Pemilik lama keluar'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->post(route('sa.companies.owner', $c->public_id), ['pemilik_baru' => $baru->public_id, 'alasan' => 'Pemilik lama keluar'])->assertSessionHas('success');

        $role = fn (User $u) => CompanyUser::query()->where('company_id', $c->id)->where('user_id', $u->id)->first()->role_id;
        $this->assertSame($this->roleId('Owner'), $role($baru));
        $this->assertSame($this->roleId('Admin'), $role($this->owner));
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'company.change_owner', 'target_id' => $c->id, 'alasan' => 'Pemilik lama keluar']);
    }

    public function test_daftar_detail_filter_dan_catatan_internal(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->get('/platform/perusahaan?q=' . urlencode($c->nama))->assertOk()->assertSee($c->nama);
        $this->asAdmin($a)->get('/platform/perusahaan?status=closed')->assertOk()->assertDontSee($c->nama);
        $this->asAdmin($a)->get(route('sa.companies.show', $c->public_id))->assertOk()->assertSee($c->nama)->assertSee('owner@contoh.test');
        $this->asAdmin($a)->post(route('sa.companies.note', $c->public_id), ['catatan' => 'Minta naik paket bulan depan'])->assertSessionHas('success');
        $this->asAdmin($a)->get(route('sa.companies.show', $c->public_id))->assertSee('Minta naik paket bulan depan');
    }

    public function test_pengguna_global_cari_lintas_perusahaan_dan_detail(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->get('/platform/pengguna?q=owner@contoh')->assertOk()->assertSee('owner@contoh.test');
        $this->asAdmin($a)->get(route('sa.users.show', $this->owner->public_id))->assertOk()->assertSee($c->nama)->assertSee('Owner');
    }

    public function test_suspend_pengguna_mencabut_sesi_dan_melarang_login(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->post(route('sa.users.suspend', $this->owner->public_id), [])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.users.suspend', $this->owner->public_id), ['alasan' => 'Akun diretas'])->assertSessionHas('success');
        $this->assertSame('suspended', $this->owner->fresh()->status);
        $this->as($this->owner->fresh(), $c)->get('/panel')->assertRedirect(route('web.login'));
        $this->post(route('web.login.store'), ['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->assertSessionHasErrors('email');
        $this->asAdmin($a)->post(route('sa.users.activate', $this->owner->public_id), ['alasan' => 'Sudah aman'])->assertSessionHas('success');
        $this->assertSame('active', $this->owner->fresh()->status);
    }

    public function test_cabut_sesi_membuat_sesi_lama_keluar_tetapi_login_baru_diterima(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->owner->createToken('hp');
        $this->asAdmin($a)->post(route('sa.users.revoke-sessions', $this->owner->public_id), ['alasan' => 'Laptop hilang'])->assertSessionHas('success');
        $this->assertSame(0, $this->owner->tokens()->count());

        $lama = now()->subMinute()->timestamp;
        $this->actingAs($this->owner->fresh(), 'web')->withSession(['active_company' => $c->public_id, 'login_at' => $lama])->get('/panel')->assertRedirect(route('web.login'));
        $this->actingAs($this->owner->fresh(), 'web')->withSession(['active_company' => $c->public_id, 'login_at' => now()->addMinute()->timestamp])->get('/panel')->assertOk();
    }

    public function test_paksa_reset_sandi_membatalkan_sandi_lama(): void
    {
        Notification::fake();
        [$a] = $this->duaAdmin();
        $this->company();
        $this->asAdmin($a)->post(route('sa.users.reset-password', $this->owner->public_id), ['alasan' => 'Sandi bocor'])->assertSessionHas('success');
        $this->post(route('web.login.store'), ['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->assertSessionHasErrors('email');
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'user.force_password_reset', 'alasan' => 'Sandi bocor']);
    }

    public function test_status_dan_reset_2fa_pengguna(): void
    {
        [$a] = $this->duaAdmin();
        $this->totp()->storeSecret($this->owner, $this->totp()->generateSecret());
        $this->owner->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->asAdmin($a)->get(route('sa.users.show', $this->owner->public_id))->assertSee('Reset 2FA');
        $this->asAdmin($a)->post(route('sa.users.reset-2fa', $this->owner->public_id), ['alasan' => 'HP hilang'])->assertSessionHas('success');
        $this->assertFalse($this->owner->fresh()->hasTwoFactorEnabled());
    }

    public function test_riwayat_login_tercatat_dan_tampil(): void
    {
        [$a] = $this->duaAdmin();
        $this->company();
        $this->post(route('web.login.store'), ['email' => 'owner@contoh.test', 'password' => 'Rahasia12345']);
        $this->assertDatabaseHas('login_histories', ['user_id' => $this->owner->id, 'success' => 1, 'area' => 'panel']);
        $this->asAdmin($a)->get(route('sa.users.show', $this->owner->public_id))->assertSee('Berhasil');
    }
}
