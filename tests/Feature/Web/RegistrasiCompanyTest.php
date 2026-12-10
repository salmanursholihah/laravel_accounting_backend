<?php

namespace Tests\Feature\Web;

use App\Jobs\Registrasi\SendRegistrasiMail;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use App\Services\Platform\Access\CompanyUserService;
use App\Services\Registrasi\RegistrasiService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Registrasi ke perusahaan yang sudah ada (Jalur B: kode perusahaan, Jalur C: undangan) + regresi Jalur A.
 * Memerlukan MySQL asli di database *_test. Jalankan: php artisan test --filter=RegistrasiCompanyTest
 */
class RegistrasiCompanyTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    private const SANDI = 'Rahasia123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        config(['registrasi.mandiri_aktif' => true, 'registrasi.undangan_aktif' => true]);
        Bus::fake([SendRegistrasiMail::class]);
        $this->owner = User::factory()->create()->fresh();
    }

    // ------------------------------------------------------------ pembantu

    private function companyTerbuka(?User $owner = null, string $kode = 'KODEUJI234'): Company
    {
        $c = $this->company($owner);
        DB::table('companies')->where('id', $c->id)->update(['kode_pendaftaran' => $kode, 'izinkan_daftar_mandiri' => true]);

        return $c->fresh();
    }

    private function dataJoin(array $o = []): array
    {
        return $o + [
            'name' => 'Sari Karyawan', 'email' => 'sari@uji.test',
            'password' => self::SANDI, 'password_confirmation' => self::SANDI,
            'kode_perusahaan' => 'KODEUJI234', 'role_id' => $this->roleId('Kasir'), 'setuju' => '1',
        ];
    }

    private function membership(Company $c, string $email): ?CompanyUser
    {
        $uid = User::where('email', $email)->value('id');

        return $uid ? CompanyUser::where('company_id', $c->id)->where('user_id', $uid)->first() : null;
    }

    /** Pendaftar Jalur B yang sudah verifikasi email (menunggu persetujuan). */
    private function pendaftarTerverifikasi(Company $c, string $email = 'sari@uji.test', string $kode = 'KODEUJI234'): CompanyUser
    {
        $this->post(route('web.register.join.store'), $this->dataJoin(['email' => $email, 'kode_perusahaan' => $kode]))->assertRedirect(route('web.registrasi.done'));
        User::where('email', $email)->firstOrFail()->forceFill(['email_verified_at' => now()])->save();

        return $this->membership($c, $email);
    }

    private function login(string $email)
    {
        return $this->post(route('web.login.store'), ['email' => $email, 'password' => self::SANDI]);
    }

    // ------------------------------------------------------------ Jalur B

    public function test_jalur_b_membuat_akun_menunggu_dan_mengirim_verifikasi(): void
    {
        $c = $this->companyTerbuka();

        $this->post(route('web.register.join.store'), $this->dataJoin())->assertRedirect(route('web.registrasi.done'));

        $m = $this->membership($c, 'sari@uji.test');
        $this->assertNotNull($m);
        $this->assertSame('inactive', $m->status);
        $this->assertSame('menunggu', $m->persetujuan);
        $this->assertSame($this->roleId('Kasir'), (int) $m->role_id);
        $this->assertNull(User::where('email', 'sari@uji.test')->value('email_verified_at'));
        $this->assertGuest('web');
        Bus::assertDispatched(SendRegistrasiMail::class, fn ($j) => $j->kodeTemplat === 'verifikasi_email' && $j->email === 'sari@uji.test');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'company_user', 'entity_id' => $m->id, 'aksi' => 'register_join', 'company_id' => $c->id]);
    }

    public function test_jalur_b_tidak_pernah_memberi_owner_walau_request_dimanipulasi(): void
    {
        $this->companyTerbuka();

        foreach (['Owner', 'Admin', 'Akuntan'] as $role) {
            $this->post(route('web.register.join.store'), $this->dataJoin(['email' => strtolower($role) . '@uji.test', 'role_id' => $this->roleId($role)]))
                ->assertSessionHasErrors('role_id');
        }
        // Nama role mentah juga ditolak (role tidak pernah diambil dari input mentah)
        $this->post(route('web.register.join.store'), $this->dataJoin(['email' => 'mentah@uji.test', 'role_id' => 'owner', 'role' => 'owner']))
            ->assertSessionHasErrors('role_id');

        $this->assertDatabaseMissing('users', ['email' => 'owner@uji.test']);
        $this->assertDatabaseMissing('users', ['email' => 'admin@uji.test']);
        $this->assertDatabaseMissing('users', ['email' => 'mentah@uji.test']);
    }

    public function test_kode_salah_dan_daftar_mandiri_mati_ditolak_dengan_pesan_generik(): void
    {
        $c = $this->companyTerbuka();
        $generik = RegistrasiService::PESAN_KODE_GENERIK;

        $this->post(route('web.register.join.store'), $this->dataJoin(['kode_perusahaan' => 'SALAHKODE9']))
            ->assertSessionHasErrors(['kode_perusahaan' => $generik]);

        DB::table('companies')->where('id', $c->id)->update(['izinkan_daftar_mandiri' => false]);
        $this->post(route('web.register.join.store'), $this->dataJoin())->assertSessionHasErrors(['kode_perusahaan' => $generik]);

        DB::table('companies')->where('id', $c->id)->update(['izinkan_daftar_mandiri' => true, 'status' => 'suspended']);
        $this->post(route('web.register.join.store'), $this->dataJoin())->assertSessionHasErrors(['kode_perusahaan' => $generik]);

        $this->assertDatabaseMissing('users', ['email' => 'sari@uji.test']);
    }

    public function test_feature_flag_mati_menutup_jalur_b_dan_c(): void
    {
        $this->companyTerbuka();
        config(['registrasi.mandiri_aktif' => false, 'registrasi.undangan_aktif' => false]);

        $this->get(route('web.register.join'))->assertNotFound();
        $this->post(route('web.register.join.store'), $this->dataJoin())->assertNotFound();
        $this->get(route('web.invitation.register', ['token' => 'apa-saja']))->assertNotFound();
        // Tamu di halaman undangan kembali ke perilaku lama: diarahkan ke login
        $this->get(route('web.invitation.show', ['token' => 'apa-saja']))->assertRedirect(route('web.login'));
        $this->get(route('web.register'))->assertOk()->assertDontSee('Bergabung ke perusahaan');
    }

    public function test_email_yang_sudah_terdaftar_mendapat_respons_sama_tanpa_membuat_apa_pun(): void
    {
        $c = $this->companyTerbuka();
        $lama = User::factory()->create(['email' => 'lama@uji.test']);

        $this->post(route('web.register.join.store'), $this->dataJoin(['email' => 'lama@uji.test']))->assertRedirect(route('web.registrasi.done'));

        $this->assertNull(CompanyUser::where('company_id', $c->id)->where('user_id', $lama->id)->first());
        Bus::assertNotDispatched(SendRegistrasiMail::class);
    }

    public function test_pendaftar_belum_verifikasi_dan_menunggu_tidak_bisa_login(): void
    {
        $this->companyTerbuka();
        $this->post(route('web.register.join.store'), $this->dataJoin());

        $this->login('sari@uji.test')->assertSessionHasErrors(['email' => 'Email Anda belum diverifikasi. Buka tautan verifikasi yang kami kirim ke email Anda, atau minta kirim ulang.']);
        $this->assertGuest('web');

        User::where('email', 'sari@uji.test')->update(['email_verified_at' => now()]);
        $this->login('sari@uji.test')->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->assertStringContainsString('menunggu persetujuan', session('errors')->first('email'));
    }

    public function test_pendaftar_menunggu_tidak_bisa_akses_route_tenant_walau_punya_sesi(): void
    {
        $c = $this->companyTerbuka();
        $m = $this->pendaftarTerverifikasi($c);
        $u = User::find($m->user_id);

        $this->as($u, $c)->get(route('web.dashboard'))->assertRedirect(route('web.login'));
        $this->assertGuest('web');
        $this->as($u, $c)->get(route('web.company.choose'))->assertRedirect(route('web.login'));
    }

    public function test_pendaftar_ditolak_tidak_bisa_login(): void
    {
        $c = $this->companyTerbuka();
        $m = $this->pendaftarTerverifikasi($c);

        $this->as($this->owner, $c)->post(route('web.settings.users.approvals.reject', $m->id), ['alasan' => 'Bukan karyawan'])->assertSessionHas('success');
        auth('web')->logout();

        $this->login('sari@uji.test')->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->assertDatabaseHas('company_users', ['id' => $m->id, 'persetujuan' => 'ditolak', 'status' => 'inactive']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $m->id, 'aksi' => 'reject_registration', 'alasan' => 'Bukan karyawan']);
        Bus::assertDispatched(SendRegistrasiMail::class, fn ($j) => $j->kodeTemplat === 'pendaftaran_ditolak');
    }

    public function test_verifikasi_email_lewat_tautan_bertanda_tangan_dan_memberi_tahu_owner(): void
    {
        $c = $this->companyTerbuka();
        $this->post(route('web.register.join.store'), $this->dataJoin());
        $u = User::where('email', 'sari@uji.test')->firstOrFail();

        $palsu = URL::temporarySignedRoute('web.registrasi.verify', now()->addHour(), ['id' => $u->id, 'hash' => sha1('lain@uji.test')]);
        $this->get($palsu)->assertOk()->assertSee('Tautan tidak valid');
        $this->get(route('web.registrasi.verify', ['id' => $u->id, 'hash' => sha1($u->email)]))->assertForbidden(); // tanpa tanda tangan
        $this->assertNull($u->fresh()->email_verified_at);

        [$url] = app(RegistrasiService::class)->urlVerifikasi($u);
        $this->get($url)->assertOk()->assertSee('Email terverifikasi');
        $this->assertNotNull($u->fresh()->email_verified_at);
        Bus::assertDispatched(SendRegistrasiMail::class, fn ($j) => $j->kodeTemplat === 'pendaftar_baru' && $j->email === $this->owner->email);

        $this->as($this->owner, $c)->get(route('web.settings.users.approvals.index'))->assertOk()->assertSee('sari@uji.test');
    }

    public function test_pendaftar_belum_verifikasi_tidak_tampil_dan_tidak_bisa_disetujui(): void
    {
        $c = $this->companyTerbuka();
        $this->post(route('web.register.join.store'), $this->dataJoin());
        $m = $this->membership($c, 'sari@uji.test');

        $this->as($this->owner, $c)->get(route('web.settings.users.approvals.index'))->assertOk()->assertDontSee('sari@uji.test');
        $this->as($this->owner, $c)->post(route('web.settings.users.approvals.approve', $m->id))->assertSessionHas('error');
        $this->assertSame('menunggu', $m->fresh()->persetujuan);
    }

    public function test_owner_menyetujui_dengan_ubah_role_lalu_pendaftar_bisa_login(): void
    {
        $c = $this->companyTerbuka();
        $m = $this->pendaftarTerverifikasi($c);

        $this->as($this->owner, $c)->post(route('web.settings.users.approvals.approve', $m->id), ['role_id' => $this->roleId('Gudang')])
            ->assertSessionHas('success');
        auth('web')->logout();

        $m->refresh();
        $this->assertSame('active', $m->status);
        $this->assertSame('disetujui', $m->persetujuan);
        $this->assertSame($this->roleId('Gudang'), (int) $m->role_id);
        $this->assertSame((int) $this->owner->id, (int) $m->disetujui_oleh);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $m->id, 'aksi' => 'approve_registration', 'company_id' => $c->id]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $m->id, 'aksi' => 'update', 'company_id' => $c->id]);
        Bus::assertDispatched(SendRegistrasiMail::class, fn ($j) => $j->kodeTemplat === 'pendaftaran_disetujui');

        $this->login('sari@uji.test')->assertSessionHasNoErrors();
        $this->assertAuthenticated('web');
    }

    public function test_persetujuan_tidak_bisa_memberi_owner_dan_admin_tidak_bisa_memberi_admin(): void
    {
        $c = $this->companyTerbuka();
        $m = $this->pendaftarTerverifikasi($c);
        $admin = $this->anggota($c, 'Admin');

        $this->as($this->owner, $c)->post(route('web.settings.users.approvals.approve', $m->id), ['role_id' => $this->roleId('Owner')])->assertSessionHas('error');
        $this->as($admin, $c)->post(route('web.settings.users.approvals.approve', $m->id), ['role_id' => $this->roleId('Admin')])->assertSessionHas('error');
        $this->assertSame('menunggu', $m->fresh()->persetujuan);

        // Admin boleh menyetujui untuk role biasa
        $this->as($admin, $c)->post(route('web.settings.users.approvals.approve', $m->id), ['role_id' => $this->roleId('Kasir')])->assertSessionHas('success');
        $this->assertSame('disetujui', $m->fresh()->persetujuan);
    }

    public function test_idor_owner_company_lain_tidak_bisa_melihat_atau_memutuskan(): void
    {
        $cA = $this->companyTerbuka(null, 'KODEAAAA22');
        $ownerB = User::factory()->create()->fresh();
        $cB = $this->company($ownerB);
        $m = $this->pendaftarTerverifikasi($cA, 'sari@uji.test', 'KODEAAAA22');

        $this->as($ownerB, $cB)->get(route('web.settings.users.approvals.index'))->assertOk()->assertDontSee('sari@uji.test')->assertDontSee('KODEAAAA22');
        $this->as($ownerB, $cB)->post(route('web.settings.users.approvals.approve', $m->id))->assertSessionHas('error');
        $this->as($ownerB, $cB)->post(route('web.settings.users.approvals.reject', $m->id))->assertSessionHas('error');
        // Lewat halaman pengguna lama juga tidak bisa (404 karena bukan anggota company B)
        $this->as($ownerB, $cB)->put(route('web.settings.users.status', $m->id), ['status' => 'active']);

        $m->refresh();
        $this->assertSame('menunggu', $m->persetujuan);
        $this->assertSame('inactive', $m->status);
    }

    public function test_peran_tanpa_kelola_pengguna_ditolak_403(): void
    {
        $c = $this->companyTerbuka();
        $kasir = $this->anggota($c, 'Kasir');

        $this->as($kasir, $c)->get(route('web.settings.users.approvals.index'))->assertForbidden();
    }

    public function test_pendaftar_menunggu_tidak_bisa_diaktifkan_lewat_jalur_lama(): void
    {
        $c = $this->companyTerbuka();
        $m = $this->pendaftarTerverifikasi($c);

        $this->as($this->owner, $c)->put(route('web.settings.users.status', $m->id), ['status' => 'active'])->assertSessionHas('error');
        $this->assertSame('inactive', $m->fresh()->status);
        // Tidak tampil di daftar anggota (hanya di halaman persetujuan)
        $this->as($this->owner, $c)->get(route('web.settings.users.index'))->assertOk()->assertDontSee('sari@uji.test');
    }

    public function test_pengaturan_kode_hanya_owner_dan_tercatat_audit(): void
    {
        $c = $this->companyTerbuka();
        $admin = $this->anggota($c, 'Admin');

        $this->as($admin, $c)->post(route('web.settings.users.approvals.regenerate'))->assertSessionHas('error');
        $this->as($admin, $c)->put(route('web.settings.users.approvals.toggle'), ['aktif' => 0])->assertSessionHas('error');
        $this->as($admin, $c)->get(route('web.settings.users.approvals.index'))->assertOk()->assertDontSee('KODEUJI234');
        $this->assertSame('KODEUJI234', DB::table('companies')->where('id', $c->id)->value('kode_pendaftaran'));

        $this->as($this->owner, $c)->post(route('web.settings.users.approvals.regenerate'))->assertSessionHas('success');
        $baru = DB::table('companies')->where('id', $c->id)->value('kode_pendaftaran');
        $this->assertNotSame('KODEUJI234', $baru);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{10}$/', $baru);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'company', 'entity_id' => $c->id, 'aksi' => 'regenerate_registration_code']);
        $this->assertStringNotContainsString($baru, (string) DB::table('audit_logs')->where('aksi', 'regenerate_registration_code')->value('after_json'));

        $this->as($this->owner, $c)->put(route('web.settings.users.approvals.toggle'), ['aktif' => 0])->assertSessionHas('success');
        $this->assertFalse((bool) DB::table('companies')->where('id', $c->id)->value('izinkan_daftar_mandiri'));
    }

    // ------------------------------------------------------------ Jalur C

    private function undang(Company $c, string $email, string $role = 'Kasir', ?User $oleh = null): array
    {
        return $this->in($c, fn () => app(CompanyUserService::class)->invite($email, $this->roleId($role), $oleh ?? $this->owner));
    }

    private function dataUndangan(array $o = []): array
    {
        return $o + ['name' => 'Rina Baru', 'email' => 'rina@uji.test', 'password' => self::SANDI, 'password_confirmation' => self::SANDI, 'setuju' => '1'];
    }

    public function test_jalur_c_daftar_lewat_undangan_memakai_company_dan_role_dari_undangan(): void
    {
        $c = $this->company();
        $inv = $this->undang($c, 'rina@uji.test', 'Gudang');
        $this->assertTrue(now()->addDays(3)->diffInMinutes($inv['kedaluwarsa_pada']) < 5, 'Masa berlaku undangan 3 hari');

        $this->get(route('web.invitation.show', ['token' => $inv['token']]))->assertOk()->assertSee('Buat akun baru');
        $this->post(route('web.invitation.register.store', ['token' => $inv['token']]),
            $this->dataUndangan(['role_id' => $this->roleId('Owner'), 'role' => 'Owner', 'company_id' => 999]))
            ->assertRedirect(route('web.dashboard'));

        $this->assertAuthenticated('web');
        $u = User::where('email', 'rina@uji.test')->firstOrFail();
        $this->assertNotNull($u->email_verified_at);
        $this->assertDatabaseHas('company_users', ['company_id' => $c->id, 'user_id' => $u->id, 'role_id' => $this->roleId('Gudang'), 'status' => 'active', 'persetujuan' => 'disetujui']);
        $this->assertSame(1, CompanyUser::where('user_id', $u->id)->count());
        $this->assertDatabaseHas('user_invitations', ['id' => $inv['id'], 'status' => 'accepted']);
    }

    public function test_jalur_c_token_kedaluwarsa_terpakai_dan_email_tidak_cocok_ditolak(): void
    {
        $c = $this->company();

        $kedaluwarsa = $this->undang($c, 'lama@uji.test');
        DB::table('user_invitations')->where('id', $kedaluwarsa['id'])->update(['kedaluwarsa_pada' => now()->subMinute()]);
        $this->post(route('web.invitation.register.store', ['token' => $kedaluwarsa['token']]), $this->dataUndangan(['email' => 'lama@uji.test']))
            ->assertSessionHasErrors('form');

        $inv = $this->undang($c, 'rina@uji.test');
        $this->post(route('web.invitation.register.store', ['token' => $inv['token']]), $this->dataUndangan(['email' => 'penyusup@uji.test']))
            ->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('users', ['email' => 'penyusup@uji.test']);

        $this->post(route('web.invitation.register.store', ['token' => $inv['token']]), $this->dataUndangan())->assertRedirect(route('web.dashboard'));
        auth('web')->logout();
        $this->post(route('web.invitation.register.store', ['token' => $inv['token']]), $this->dataUndangan(['email' => 'rina@uji.test', 'name' => 'Lagi']))
            ->assertSessionHasErrors('form'); // sekali pakai
        $this->post(route('web.invitation.register.store', ['token' => 'token-ngawur']), $this->dataUndangan())->assertSessionHasErrors('form');

        $this->assertDatabaseMissing('users', ['email' => 'lama@uji.test']);
    }

    public function test_owner_tunggal_owner_tidak_bisa_diundang_dan_admin_hanya_oleh_owner(): void
    {
        $c = $this->company();
        $admin = $this->anggota($c, 'Admin');

        $this->as($this->owner, $c)->post(route('web.settings.users.invite'), ['email' => 'o2@uji.test', 'role_id' => $this->roleId('Owner')])->assertSessionHasErrors('form');
        $this->as($admin, $c)->post(route('web.settings.users.invite'), ['email' => 'a2@uji.test', 'role_id' => $this->roleId('Admin')])->assertSessionHasErrors('form');
        $this->as($this->owner, $c)->post(route('web.settings.users.invite'), ['email' => 'a3@uji.test', 'role_id' => $this->roleId('Admin')])->assertSessionHas('invite');
        $this->as($admin, $c)->post(route('web.settings.users.invite'), ['email' => 'k@uji.test', 'role_id' => $this->roleId('Kasir')])->assertSessionHas('invite');

        // Admin tidak bisa mengubah akun Admin lain
        $admin2 = $this->anggota($c, 'Admin');
        $mid = (int) CompanyUser::where('company_id', $c->id)->where('user_id', $admin2->id)->value('id');
        $this->as($admin, $c)->put(route('web.settings.users.status', $mid), ['status' => 'inactive'])->assertSessionHas('error');

        // Undangan lama ber-role Owner (dibuat sebelum aturan ini) tidak bisa dipakai
        auth('web')->logout();
        $token = 'token-owner-lama-' . uniqid();
        DB::table('user_invitations')->insert([
            'company_id' => $c->id, 'email' => 'olama@uji.test', 'role_id' => $this->roleId('Owner'), 'token_hash' => hash('sha256', $token),
            'status' => 'pending', 'kedaluwarsa_pada' => now()->addDay(), 'diundang_oleh' => $this->owner->id, 'created_at' => now(),
        ]);
        $this->post(route('web.invitation.register.store', ['token' => $token]), $this->dataUndangan(['email' => 'olama@uji.test']))->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('users', ['email' => 'olama@uji.test']);
    }

    // ------------------------------------------------------------ Regresi & throttle

    public function test_regresi_user_lama_tetap_bisa_login_dan_jalur_a_tetap_owner(): void
    {
        $lama = User::factory()->create(['email' => 'lama@uji.test', 'password' => self::SANDI]);
        $c = $this->company($lama);
        $this->login('lama@uji.test')->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($lama, 'web');
        $this->assertSame('disetujui', CompanyUser::where('company_id', $c->id)->where('user_id', $lama->id)->value('persetujuan'));
        auth('web')->logout();

        $tanpaPerusahaan = User::factory()->create(['email' => 'kosong@uji.test', 'password' => self::SANDI]);
        $this->login('kosong@uji.test')->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($tanpaPerusahaan, 'web');
        auth('web')->logout();

        $this->post(route('web.register.store'), [
            'name' => 'Budi', 'email' => 'budi@uji.test', 'password' => self::SANDI, 'password_confirmation' => self::SANDI,
            'nama_perusahaan' => 'Toko Budi', 'template' => 'dagang', 'tanggal_mulai_pembukuan' => '2026-01-01', 'setuju' => '1',
        ])->assertRedirect(route('web.dashboard'));
        $role = DB::table('company_users as cu')->join('roles as r', 'r.id', '=', 'cu.role_id')
            ->where('cu.user_id', User::where('email', 'budi@uji.test')->value('id'))->value('r.nama');
        $this->assertSame('Owner', $role);
    }

    public function test_throttle_register_bergabung(): void
    {
        $this->companyTerbuka();
        config(['registrasi.throttle.bergabung_per_menit' => 3]);

        for ($i = 0; $i < 3; $i++) {
            $this->post(route('web.register.join.store'), $this->dataJoin(['kode_perusahaan' => 'SALAH' . $i . 'XYZ', 'email' => "t{$i}@uji.test"]))->assertStatus(302);
        }
        $this->post(route('web.register.join.store'), $this->dataJoin(['email' => 't9@uji.test']))->assertStatus(429);
        $this->assertDatabaseMissing('users', ['email' => 't9@uji.test']);
    }

    public function test_brute_force_kode_dibatasi_walau_throttle_permenit_longgar(): void
    {
        $this->companyTerbuka();
        config(['registrasi.throttle.bergabung_per_menit' => 100, 'registrasi.throttle.kode_per_jam' => 4]);

        for ($i = 0; $i < 4; $i++) {
            $this->post(route('web.register.join.store'), $this->dataJoin(['kode_perusahaan' => 'SALAH' . $i . 'XYZ']))->assertSessionHasErrors('kode_perusahaan');
        }
        // Kode BENAR pun tidak diproses setelah batas terlampaui
        $this->post(route('web.register.join.store'), $this->dataJoin())->assertStatus(429);
        $this->assertDatabaseMissing('users', ['email' => 'sari@uji.test']);
    }

    public function test_throttle_kirim_ulang_verifikasi(): void
    {
        config(['registrasi.throttle.verifikasi_ulang_per_jam' => 2]);

        $this->post(route('web.registrasi.resend.store'), ['email' => 'x@uji.test'])->assertSessionHas('success');
        $this->post(route('web.registrasi.resend.store'), ['email' => 'x@uji.test'])->assertSessionHas('success');
        $this->post(route('web.registrasi.resend.store'), ['email' => 'x@uji.test'])->assertStatus(429);
    }

    public function test_backfill_kode_idempotent(): void
    {
        $a = $this->company();
        $b = $this->company();
        DB::table('companies')->whereIn('id', [$a->id, $b->id])->update(['kode_pendaftaran' => null]);
        DB::table('companies')->where('id', $b->id)->update(['kode_pendaftaran' => 'TETAPSAMA2']);

        $this->artisan('registrasi:isi-kode')->assertSuccessful();
        $kodeA = DB::table('companies')->where('id', $a->id)->value('kode_pendaftaran');
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{10}$/', $kodeA);
        $this->assertSame('TETAPSAMA2', DB::table('companies')->where('id', $b->id)->value('kode_pendaftaran'));

        $this->artisan('registrasi:isi-kode')->assertSuccessful();
        $this->assertSame($kodeA, DB::table('companies')->where('id', $a->id)->value('kode_pendaftaran'));
        $this->assertFalse((bool) DB::table('companies')->where('id', $a->id)->value('izinkan_daftar_mandiri'), 'Backfill tidak menyalakan daftar mandiri');
    }
}
