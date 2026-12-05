<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-5 Menu 13: nama aplikasi, warna, dan logo platform. */
class SuperAdminBrandingTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    private function payload(array $o = []): array
    {
        return $o + ['nama' => 'Akuntansi Uji', 'warna_utama' => '#1D4ED8', 'warna_aksen' => '#FACC15', 'warna_rail' => '#0F172A', 'alasan' => 'Penyesuaian merek'];
    }

    private function png(string $nama = 'logo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nama, base64_decode(self::PNG));
    }

    public function test_menu_menolak_tamu_dan_pengguna_tenant(): void
    {
        foreach (['/platform/branding'] as $u) {
            $this->get($u)->assertRedirect(route('sa.login'));
        }
        $this->post(route('sa.branding.update'), $this->payload())->assertRedirect(route('sa.login'));
        $this->actingAs($this->owner, 'web')->get('/platform/branding')->assertForbidden();
        $this->actingAs($this->owner, 'web')->post(route('sa.branding.update'), $this->payload())->assertForbidden();
        $this->actingAs($this->owner, 'web')->post(route('sa.branding.reset'), ['alasan' => 'coba saja'])->assertForbidden();
    }

    public function test_logo_publik_404_bila_belum_ada(): void
    {
        $this->get(route('sa.brand.logo'))->assertNotFound();
    }

    public function test_perubahan_wajib_alasan_dan_validasi_warna_serta_kontras(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->post(route('sa.branding.update'), $this->payload(['alasan' => '']))->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.branding.update'), $this->payload(['warna_utama' => 'biru']))->assertSessionHasErrors('warna_utama');
        $this->asAdmin($a)->post(route('sa.branding.update'), $this->payload(['warna_utama' => '#FFFF00']))->assertSessionHasErrors('form');
        $this->asAdmin($a)->post(route('sa.branding.update'), $this->payload(['warna_rail' => '#EEEEEE']))->assertSessionHasErrors('form');
        $this->assertDatabaseCount('platform_branding', 0);
    }

    public function test_nama_dan_warna_tampil_di_login_platform_dan_panel_tenant_serta_audit(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->post(route('sa.branding.update'), $this->payload())->assertSessionHas('success');

        $this->app['auth']->forgetGuards();
        $this->get(route('sa.login'))->assertOk()->assertSee('Akuntansi Uji')->assertSee('--pri:#1D4ED8', false);
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertOk()->assertSee('--pri:#1D4ED8', false)->assertSee('--rail:#0F172A', false)->assertSee('Akuntansi Uji');

        $log = PlatformAuditLog::query()->where('aksi', 'branding.update')->first();
        $this->assertNotNull($log);
        $this->assertSame('Penyesuaian merek', $log->alasan);
        $this->assertSame('#1D4ED8', $log->detail_json['perubahan']['warna_utama']['ke']);
    }

    public function test_logo_unggah_tampil_dilayani_dan_tidak_masuk_audit(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->post(route('sa.branding.update'), $this->payload(['logo' => $this->png()]))->assertSessionHas('success');

        $r = $this->get(route('sa.brand.logo'));
        $r->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('image/png', $r->headers->get('Content-Type'));
        $this->assertSame(base64_decode(self::PNG), $r->getContent());

        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertOk()->assertSee('/platform/logo?v=1', false);

        $json = json_encode(PlatformAuditLog::query()->where('aksi', 'branding.update')->first()->detail_json);
        $this->assertStringContainsString('diganti', $json);
        $this->assertStringNotContainsString(substr(self::PNG, 0, 20), $json);
    }

    public function test_logo_bukan_gambar_atau_kebesaran_ditolak(): void
    {
        [$a] = $this->duaAdmin();
        $palsu = UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;');
        $this->asAdmin($a)->post(route('sa.branding.update'), $this->payload(['logo' => $palsu]))->assertSessionHasErrors('form'); // lolos mimes (fake dinilai dari nama), ditolak pemeriksaan isi gambar di service
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->asAdmin($a)->post(route('sa.branding.update'), $this->payload(['logo' => $svg]))->assertSessionHasErrors('logo');
        $besar = UploadedFile::fake()->create('besar.png', 600);
        $this->asAdmin($a)->post(route('sa.branding.update'), $this->payload(['logo' => $besar]))->assertSessionHasErrors('logo');
        $this->assertDatabaseCount('platform_branding', 0);
    }

    public function test_hapus_logo_dan_kembalikan_ke_bawaan(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->post(route('sa.branding.update'), $this->payload(['logo' => $this->png()]))->assertSessionHas('success');
        $this->asAdmin($a)->post(route('sa.branding.update'), $this->payload(['hapus_logo' => 1]))->assertSessionHas('success');
        $this->get(route('sa.brand.logo'))->assertNotFound();

        $this->asAdmin($a)->post(route('sa.branding.update'), $this->payload(['logo' => $this->png()]));
        $this->asAdmin($a)->post(route('sa.branding.reset'), ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.branding.reset'), ['alasan' => 'Kembali ke awal'])->assertSessionHas('success');

        $row = \Illuminate\Support\Facades\DB::table('platform_branding')->first();
        $this->assertSame('Kasira', $row->app_nama);
        $this->assertSame('#0E7C66', $row->warna_utama);
        $this->assertNull($row->logo_data);
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'branding.reset', 'alasan' => 'Kembali ke awal']);
        $this->app['auth']->forgetGuards();
        $this->get(route('sa.login'))->assertSee('Kasira');
    }

    public function test_halaman_menu_tampil_untuk_super_admin(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->get(route('sa.branding.index'))->assertOk()->assertSee('Tampilan')->assertSee('Pratinjau');
    }
}
