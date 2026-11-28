<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Services\Platform\Auth\TotpService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Batch 5b: verifikasi dua langkah (TOTP + kode pemulihan) di panel Web.
 * Jalankan: php artisan test --filter=TwoFactorWebTest
 */
class TwoFactorWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create(['email' => 'dua@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    private function totp(): TotpService
    {
        return app(TotpService::class);
    }

    /** Aktifkan 2FA langsung lewat layanan. @return array{secret:string, codes:array<int,string>} */
    private function aktifkan(): array
    {
        $secret = $this->totp()->generateSecret();
        $this->totp()->storeSecret($this->owner, $secret);
        $codes = $this->totp()->regenerateRecoveryCodes($this->owner);
        $this->owner->forceFill(['two_factor_confirmed_at' => now()])->save();

        return ['secret' => $secret, 'codes' => $codes];
    }

    private function kodeSekarang(string $secret): string
    {
        return $this->totp()->codeForStep($secret, $this->totp()->stepAt(time()));
    }

    private function masuk(): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('web.login.store'), ['email' => 'dua@contoh.test', 'password' => 'Rahasia12345']);
    }

    public function test_tamu_ke_halaman_keamanan_diarahkan_ke_login(): void
    {
        $this->get('/panel/keamanan')->assertRedirect(route('web.login'));
        $this->get(route('web.two-factor.challenge'))->assertRedirect(route('web.login'));
    }

    public function test_login_tanpa_2fa_tetap_langsung_masuk(): void
    {
        $this->masuk()->assertRedirect();
        $this->assertAuthenticatedAs($this->owner, 'web');
    }

    public function test_aktivasi_dimulai_dikonfirmasi_dan_kode_pemulihan_tampil_sekali(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get('/panel/keamanan')->assertOk()->assertSee('Aktifkan 2FA');

        $this->as($this->owner, $c)->post(route('web.security.two-factor.start'))->assertRedirect(route('web.security.index'));
        $user = $this->owner->fresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertFalse($user->hasTwoFactorEnabled());
        $secret = $this->totp()->secretOf($user);
        $this->assertNotSame($secret, $user->two_factor_secret, 'rahasia tersimpan terenkripsi');

        $this->as($this->owner, $c)->get('/panel/keamanan')->assertOk()->assertSee('Kunci setelan');

        $this->as($this->owner, $c)->post(route('web.security.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($this->owner->fresh()->hasTwoFactorEnabled());

        $res = $this->as($this->owner, $c)->post(route('web.security.two-factor.confirm'), ['code' => $this->kodeSekarang($secret)])
            ->assertRedirect(route('web.security.index'))
            ->assertSessionHas('recovery_codes');
        $this->assertCount(8, session('recovery_codes'));
        $this->assertTrue($this->owner->fresh()->hasTwoFactorEnabled());
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'user', 'entity_id' => $this->owner->id, 'aksi' => 'two_factor_enabled']);

        // Yang tersimpan hanya hash, bukan kode asli.
        $stored = (string) $this->owner->fresh()->getAttribute('two_factor_recovery_codes');
        foreach (session('recovery_codes') as $kode) {
            $this->assertStringNotContainsString($kode, $stored);
        }
    }

    public function test_rahasia_2fa_tidak_ikut_serialisasi_user(): void
    {
        $this->aktifkan();
        $arr = $this->owner->fresh()->toArray();

        $this->assertArrayNotHasKey('two_factor_secret', $arr);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $arr);
    }

    public function test_login_dengan_2fa_butuh_kode_dan_kata_sandi_saja_tidak_cukup(): void
    {
        $x = $this->aktifkan();

        $this->masuk()->assertRedirect(route('web.two-factor.challenge'));
        $this->assertGuest('web');

        $this->get(route('web.two-factor.challenge'))->assertOk()->assertSee('Verifikasi');

        $this->post(route('web.two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest('web');

        $this->post(route('web.two-factor.verify'), ['code' => $this->kodeSekarang($x['secret'])])
            ->assertRedirect(route('web.dashboard'));
        $this->assertAuthenticatedAs($this->owner, 'web');
        $this->assertNotNull($this->owner->fresh()->last_login);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->owner->id, 'aksi' => 'login']);
    }

    public function test_kode_yang_sama_tidak_bisa_dipakai_dua_kali(): void
    {
        $x = $this->aktifkan();
        $kode = $this->kodeSekarang($x['secret']);

        $this->masuk();
        $this->post(route('web.two-factor.verify'), ['code' => $kode])->assertRedirect(route('web.dashboard'));
        $this->assertAuthenticatedAs($this->owner, 'web');

        $this->post(route('web.logout'));
        $this->assertGuest('web');

        $this->masuk()->assertRedirect(route('web.two-factor.challenge'));
        $this->post(route('web.two-factor.verify'), ['code' => $kode])->assertSessionHasErrors('code');
        $this->assertGuest('web');
    }

    public function test_kode_pemulihan_sekali_pakai(): void
    {
        $x = $this->aktifkan();
        $kode = $x['codes'][0];

        $this->masuk();
        $this->post(route('web.two-factor.verify'), ['code' => strtoupper($kode)])->assertRedirect(route('web.dashboard'));
        $this->assertAuthenticatedAs($this->owner, 'web');
        $this->assertSame(7, $this->totp()->recoveryCodesLeft($this->owner->fresh()));
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $this->owner->id, 'aksi' => 'two_factor_recovery_used']);

        $this->post(route('web.logout'));
        $this->masuk();
        $this->post(route('web.two-factor.verify'), ['code' => $kode])->assertSessionHasErrors('code');
        $this->assertGuest('web');
    }

    public function test_terlalu_banyak_kode_salah_membatalkan_sesi_verifikasi(): void
    {
        $x = $this->aktifkan();
        $this->masuk();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('web.two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        }

        // Percobaan ke-6 diblokir, sesi verifikasi dihapus, dan kode benar pun tidak menolong.
        $this->post(route('web.two-factor.verify'), ['code' => $this->kodeSekarang($x['secret'])])
            ->assertRedirect(route('web.login'));
        $this->assertGuest('web');
        $this->get(route('web.two-factor.challenge'))->assertRedirect(route('web.login'));
    }

    public function test_sesi_verifikasi_kedaluwarsa_setelah_sepuluh_menit(): void
    {
        $x = $this->aktifkan();
        $this->masuk();

        $this->travel(11)->minutes();
        $this->post(route('web.two-factor.verify'), ['code' => $this->kodeSekarang($x['secret'])])
            ->assertRedirect(route('web.login'));
        $this->assertGuest('web');
    }

    public function test_matikan_2fa_butuh_kata_sandi_saat_ini(): void
    {
        $this->aktifkan();
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.security.two-factor.disable'), ['password' => 'salah-banget'])
            ->assertSessionHasErrors('password');
        $this->assertTrue($this->owner->fresh()->hasTwoFactorEnabled());

        $this->as($this->owner, $c)->post(route('web.security.two-factor.disable'), ['password' => 'Rahasia12345'])
            ->assertRedirect(route('web.security.index'));
        $u = $this->owner->fresh();
        $this->assertFalse($u->hasTwoFactorEnabled());
        $this->assertNull($u->two_factor_secret);
        $this->assertNull($u->two_factor_recovery_codes);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $this->owner->id, 'aksi' => 'two_factor_disabled']);

        // Setelah dimatikan, login kembali hanya dengan kata sandi.
        $this->masuk();
        $this->assertAuthenticatedAs($this->owner, 'web');
    }

    public function test_buat_ulang_kode_pemulihan_membatalkan_kode_lama(): void
    {
        $x = $this->aktifkan();
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.security.two-factor.recovery'), ['password' => 'salah'])
            ->assertSessionHasErrors('password');

        $this->as($this->owner, $c)->post(route('web.security.two-factor.recovery'), ['password' => 'Rahasia12345'])
            ->assertSessionHas('recovery_codes');
        $baru = session('recovery_codes');
        $this->assertCount(8, $baru);

        $u = $this->owner->fresh();
        $this->assertFalse($this->totp()->consumeRecoveryCode($u, $x['codes'][0]), 'kode lama tidak berlaku');
        $this->assertTrue($this->totp()->consumeRecoveryCode($u, $baru[0]));
    }
}
