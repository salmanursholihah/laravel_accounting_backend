<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\SuperAdmin\AccessSecurityService;
use Illuminate\Support\Facades\DB;

/** SA-7: daftar IP dan batas waktu sesi Super Admin. Jalankan: php artisan test --filter=SuperAdminAccessSecurityTest */
class SuperAdminAccessSecurityTest extends SuperAdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Tes ini menguji penegakan daftar IP, jadi tidak boleh ikut nilai PLATFORM_IP_ALLOWLIST_BYPASS dari .env developer.
        config(['platform_ops.ip_allowlist_bypass' => false]);
    }

    private function tambah(User $a, string $cidr, string $alasan = 'daftar awal'): void
    {
        $this->asAdmin($a)->post(route('sa.security.ip.add'), ['cidr' => $cidr, 'alasan' => $alasan]);
    }

    private function dariIp(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    /** Gerbang IP lolos = bukan 403. Bisa 200 (tamu) atau 302 (akun admin yang masih login di sesi tes diarahkan dari halaman login). */
    private function lolos(string $ip): void
    {
        $kode = $this->dariIp($ip)->get(route('sa.login'))->getStatusCode();
        $this->assertContains($kode, [200, 302], "IP $ip seharusnya lolos gerbang, status $kode");
    }

    public function test_menu_ditolak_untuk_tamu_dan_pengguna_tenant(): void
    {
        $owner = User::factory()->create()->fresh();
        $this->get('/platform/keamanan-akses')->assertRedirect(route('sa.login'));
        $this->actingAs($owner, 'web')->get('/platform/keamanan-akses')->assertForbidden();
        $this->actingAs($owner, 'web')->post('/platform/keamanan-akses/ip-aktif', ['alasan' => 'coba saja'])->assertForbidden();
    }

    public function test_bawaan_nonaktif_dan_halaman_tampil(): void
    {
        [$a] = $this->duaAdmin();
        $this->assertFalse(app(AccessSecurityService::class)->ipActive());
        $this->lolos('198.51.100.7');
        $this->dariIp('127.0.0.1'); // REMOTE_ADDR dari dariIp() menempel di sesi tes; kembalikan ke IP bawaan
        $this->asAdmin($a)->get(route('sa.security.index'))->assertOk()->assertSee('IP Anda saat ini')->assertSee('127.0.0.1')->assertSee('Keamanan akses');
    }

    public function test_validasi_alamat_alasan_dan_duplikat(): void
    {
        [$a] = $this->duaAdmin();
        $post = fn (array $d) => $this->asAdmin($a)->post(route('sa.security.ip.add'), $d);
        $post(['cidr' => '10.0.0.0/8'])->assertSessionHasErrors('alasan');
        $post(['cidr' => 'bukan-ip', 'alasan' => 'uji validasi'])->assertSessionHasErrors('form');
        $post(['cidr' => '0.0.0.0/0', 'alasan' => 'uji validasi'])->assertSessionHasErrors('form');
        $post(['cidr' => '10.0.0.1/99', 'alasan' => 'uji validasi'])->assertSessionHasErrors('form');
        $post(['cidr' => '203.0.113.0/24', 'label' => 'Kantor', 'alasan' => 'uji validasi'])->assertSessionHas('success');
        $post(['cidr' => '203.0.113.0/24', 'alasan' => 'uji validasi'])->assertSessionHasErrors('form');
        $post(['cidr' => '2001:db8::1', 'alasan' => 'uji validasi'])->assertSessionHas('success');
        $this->assertDatabaseHas('platform_ip_allowlist', ['cidr' => '203.0.113.0/24', 'label' => 'Kantor']);
        $this->assertTrue(PlatformAuditLog::query()->where('aksi', 'ipallow.add')->where('target_label', '203.0.113.0/24')->exists());
    }

    public function test_aktifkan_ditolak_bila_ip_sendiri_belum_terdaftar(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->post(route('sa.security.ip.enable'), ['alasan' => 'aktifkan'])->assertSessionHasErrors('form'); // daftar kosong
        $this->tambah($a, '10.0.0.0/8');
        $this->asAdmin($a)->post(route('sa.security.ip.enable'), ['alasan' => 'aktifkan'])->assertSessionHasErrors('form'); // 127.0.0.1 belum ada
        $this->assertFalse(app(AccessSecurityService::class)->ipActive());
        $this->tambah($a, '127.0.0.1');
        $this->asAdmin($a)->post(route('sa.security.ip.enable'), ['alasan' => 'aktifkan'])->assertSessionHas('success');
        $this->assertTrue(app(AccessSecurityService::class)->ipActive());
    }

    public function test_penegakan_ip_diluar_daftar_ditolak_dan_dicatat_sekali(): void
    {
        [$a] = $this->duaAdmin();
        $this->tambah($a, '127.0.0.1');
        $this->tambah($a, '203.0.113.0/24');
        $this->asAdmin($a)->post(route('sa.security.ip.enable'), ['alasan' => 'aktifkan']);

        $this->dariIp('198.51.100.7')->get(route('sa.login'))->assertForbidden();
        $this->dariIp('198.51.100.7')->get(route('sa.dashboard'))->assertForbidden();
        $this->assertSame(1, PlatformAuditLog::query()->where('aksi', 'platform.ip_blocked')->where('target_label', '198.51.100.7')->count());

        $this->lolos('203.0.113.50'); // dalam CIDR
        $this->lolos('127.0.0.1');
        $this->assertNotSame(403, $this->dariIp('198.51.100.7')->get(route('sa.brand.logo'))->getStatusCode()); // logo tetap publik
    }

    public function test_hapus_entri_yang_mengunci_diri_ditolak(): void
    {
        [$a] = $this->duaAdmin();
        $this->tambah($a, '127.0.0.1');
        $this->tambah($a, '203.0.113.0/24');
        $diriId = (int) DB::table('platform_ip_allowlist')->where('cidr', '127.0.0.1')->value('id');
        $lainId = (int) DB::table('platform_ip_allowlist')->where('cidr', '203.0.113.0/24')->value('id');
        $this->asAdmin($a)->post(route('sa.security.ip.enable'), ['alasan' => 'aktifkan']);

        $this->asAdmin($a)->delete(route('sa.security.ip.remove', $diriId), ['alasan' => 'bersih-bersih'])->assertSessionHasErrors('form');
        $this->assertDatabaseHas('platform_ip_allowlist', ['id' => $diriId]);
        $this->asAdmin($a)->delete(route('sa.security.ip.remove', $lainId), ['alasan' => 'bersih-bersih'])->assertSessionHas('success');
        $this->asAdmin($a)->post(route('sa.security.ip.disable'), ['alasan' => 'nonaktif'])->assertSessionHas('success');
        $this->asAdmin($a)->delete(route('sa.security.ip.remove', $diriId), ['alasan' => 'bersih-bersih'])->assertSessionHas('success'); // nonaktif: bebas
    }

    public function test_katup_darurat_env_dan_artisan(): void
    {
        [$a] = $this->duaAdmin();
        $this->tambah($a, '127.0.0.1');
        $this->asAdmin($a)->post(route('sa.security.ip.enable'), ['alasan' => 'aktifkan']);
        $this->dariIp('198.51.100.7')->get(route('sa.login'))->assertForbidden();

        config(['platform_ops.ip_allowlist_bypass' => true]);
        $this->lolos('198.51.100.7');
        config(['platform_ops.ip_allowlist_bypass' => false]);

        $this->artisan('platform:ip-allowlist-off')->assertExitCode(0);
        $this->assertFalse(app(AccessSecurityService::class)->ipActive());
        $this->assertTrue(PlatformAuditLog::query()->where('aksi', 'ipallow.disable_cli')->exists());
        $this->lolos('198.51.100.7');
    }

    public function test_sesi_berakhir_karena_idle_maksimum_dan_pengaturan(): void
    {
        [$a] = $this->duaAdmin();
        $now = now()->timestamp;

        $this->asAdmin($a)->withSession(['sa_last_activity' => $now - 600, 'sa_login_at' => $now - 1200])->get(route('sa.dashboard'))->assertOk(); // 10 menit idle: aman
        $this->asAdmin($a)->withSession(['sa_last_activity' => $now - 45 * 60, 'sa_login_at' => $now - 3000])->get(route('sa.dashboard'))->assertRedirect(route('sa.login')); // idle 45 > 30
        $this->asAdmin($a)->withSession(['sa_last_activity' => $now - 60, 'sa_login_at' => $now - 9 * 3600])->get(route('sa.dashboard'))->assertRedirect(route('sa.login')); // 9 jam > 8

        $this->asAdmin($a)->put(route('sa.security.session'), ['idle_menit' => 5, 'maks_jam' => 2, 'alasan' => 'perketat'])->assertSessionHas('success');
        $this->asAdmin($a)->withSession(['sa_last_activity' => $now - 600, 'sa_login_at' => $now - 1200])->get(route('sa.dashboard'))->assertRedirect(route('sa.login')); // 10 > 5
        $this->assertTrue(PlatformAuditLog::query()->where('aksi', 'session.update')->exists());
    }

    public function test_pengaturan_sesi_divalidasi(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->put(route('sa.security.session'), ['idle_menit' => 1, 'maks_jam' => 2, 'alasan' => 'uji'])->assertSessionHasErrors();
        $this->asAdmin($a)->put(route('sa.security.session'), ['idle_menit' => 30, 'maks_jam' => 99, 'alasan' => 'uji validasi'])->assertSessionHasErrors('maks_jam');
        $this->asAdmin($a)->put(route('sa.security.session'), ['idle_menit' => 30, 'maks_jam' => 8])->assertSessionHasErrors('alasan');
    }
}
