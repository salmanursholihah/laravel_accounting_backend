<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Platform\Templates\RbacTemplate;
use App\Services\SuperAdmin\RoleOverviewService;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-8: hak akses role bawaan sebagai data. Jalankan: php artisan test --filter=SuperAdminRbacTemplateTest */
class SuperAdminRbacTemplateTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    private function payload(string $role, array $ubah = [], array $extra = []): array
    {
        $lv = app(RbacTemplate::class)->levels($role);
        foreach ($ubah as $f => $v) {
            $lv[$f] = $v;
        }

        return ['levels' => array_map(fn ($v) => $v ?? '', $lv)] + $extra + ['alasan' => 'ubah hak uji'];
    }

    private function punya(string $role, string $fitur, string $aksi): ?object
    {
        return DB::table('role_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')->join('roles as r', 'r.id', '=', 'rp.role_id')
            ->whereNull('r.company_id')->where('r.nama', $role)->where('p.fitur', $fitur)->where('p.aksi', $aksi)->first(['rp.hanya_miliknya', 'rp.nilai_batas']);
    }

    public function test_menu_ditolak_untuk_tamu_dan_pengguna_tenant(): void
    {
        foreach (['/platform/hak-akses-bawaan', '/platform/hak-akses-bawaan/Kasir', '/platform/akun-sistem'] as $u) {
            $this->get($u)->assertRedirect(route('sa.login'));
        }
        foreach (['/platform/hak-akses-bawaan', '/platform/hak-akses-bawaan/Kasir', '/platform/akun-sistem'] as $u) {
            $this->actingAs($this->owner, 'web')->get($u)->assertForbidden();
        }
        $this->actingAs($this->owner, 'web')->put('/platform/hak-akses-bawaan/Kasir', ['alasan' => 'coba saja'])->assertForbidden();
    }

    public function test_owner_dan_role_tak_dikenal_tidak_bisa_diubah(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->get('/platform/hak-akses-bawaan/Owner')->assertNotFound();
        $this->asAdmin($a)->put('/platform/hak-akses-bawaan/Owner', ['alasan' => 'coba saja'])->assertNotFound();
        $this->asAdmin($a)->get('/platform/hak-akses-bawaan/Hantu')->assertNotFound();
        $this->asAdmin($a)->get(route('sa.rbac.index'))->assertOk()->assertSee('Berlaku langsung untuk SEMUA perusahaan')->assertSee('Tetap');
        $this->asAdmin($a)->get(route('sa.rbac.edit', 'Kasir'))->assertOk()->assertSee('Berlaku langsung')->assertSee('Penuh');
    }

    public function test_ubah_role_berlaku_langsung_tercatat_dan_tidak_menyentuh_role_lain(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->anggota($c, 'Kasir');
        $this->assertNotNull($this->punya('Kasir', 'faktur_penjualan', 'create')); // bawaan: Kelola

        $this->asAdmin($a)->put(route('sa.rbac.update', 'Kasir'), $this->payload('Kasir', ['faktur_penjualan' => 'V']))->assertSessionHas('success');

        $this->assertNull($this->punya('Kasir', 'faktur_penjualan', 'create'));
        $this->assertNotNull($this->punya('Kasir', 'faktur_penjualan', 'view'));
        $this->assertNotNull($this->punya('Akuntan', 'faktur_penjualan', 'create')); // role lain utuh
        $this->assertSame('V', app(RoleOverviewService::class)->levelFor('Kasir', 'penjualan', 'faktur_penjualan')); // menu Peran ikut

        $log = PlatformAuditLog::query()->where('aksi', 'rbac.update')->firstOrFail();
        $this->assertSame('Kasir', $log->target_label);
        $this->assertGreaterThan(0, $log->detail_json['dicabut']);
        $this->assertSame(1, $log->detail_json['anggota_terdampak']);
        $this->assertSame(1, (int) DB::table('platform_templates')->where('kunci', 'rbac')->value('versi'));
        $this->assertStringContainsString('[Kasir]', (string) DB::table('platform_template_revisions')->where('kunci', 'rbac')->value('alasan'));
    }

    public function test_menjalankan_ulang_seeder_tidak_membatalkan_perubahan(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->put(route('sa.rbac.update', 'Kasir'), $this->payload('Kasir', ['faktur_penjualan' => 'V']));
        $this->seed(RbacSeeder::class);
        $this->assertNull($this->punya('Kasir', 'faktur_penjualan', 'create'));
        $this->assertNotNull($this->punya('Owner', 'faktur_penjualan', 'create'));
    }

    public function test_kembalikan_ke_bawaan(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->put(route('sa.rbac.update', 'Kasir'), $this->payload('Kasir', ['faktur_penjualan' => 'V']));
        $this->asAdmin($a)->post(route('sa.rbac.reset', 'Kasir'), ['alasan' => 'salah ubah'])->assertSessionHas('success');
        $this->assertNotNull($this->punya('Kasir', 'faktur_penjualan', 'create'));
        $this->assertSame(0, DB::table('platform_templates')->where('kunci', 'rbac')->count());
        $this->assertSame(0, (int) DB::table('platform_template_revisions')->where('kunci', 'rbac')->orderByDesc('id')->value('versi'));
        $this->assertTrue(PlatformAuditLog::query()->where('aksi', 'rbac.reset')->exists());
        $this->asAdmin($a)->post(route('sa.rbac.reset', 'Kasir'), ['alasan' => 'ulang lagi'])->assertSessionHasErrors('form');
    }

    public function test_validasi_menolak_dan_tidak_menulis_apa_pun(): void
    {
        [$a] = $this->duaAdmin();
        $put = fn (array $d) => $this->asAdmin($a)->put(route('sa.rbac.update', 'Kasir'), $d);
        $base = $this->payload('Kasir');
        $put(['levels' => $base['levels']])->assertSessionHasErrors('alasan');
        $put($this->payload('Kasir', ['faktur_penjualan' => 'X']))->assertSessionHasErrors('form');
        $put($this->payload('Kasir', ['fitur_gaib' => 'F']))->assertSessionHasErrors('form');
        $put($base + ['khusus' => ['sihir' => 1]])->assertSessionHasErrors('form');
        $put($base + ['khusus' => ['hapus_perusahaan' => 1]])->assertSessionHasErrors('form');
        $put($base + ['khusus' => ['lihat_hpp' => 1], 'batas' => ['lihat_hpp' => 5]])->assertSessionHasErrors('form');
        $put($base + ['khusus' => ['ubah_harga_diskon' => 1], 'batas' => ['ubah_harga_diskon' => 150]])->assertSessionHasErrors('form');
        $this->assertSame(0, DB::table('platform_templates')->where('kunci', 'rbac')->count());
        $this->assertNotNull($this->punya('Kasir', 'faktur_penjualan', 'create'));
    }

    public function test_hak_khusus_batas_dan_hanya_miliknya(): void
    {
        [$a] = $this->duaAdmin();
        $this->assertSame(1, (int) $this->punya('Kasir', 'faktur_penjualan', 'post')->hanya_miliknya); // bawaan
        $this->asAdmin($a)->put(route('sa.rbac.update', 'Kasir'), $this->payload('Kasir', [], ['khusus' => ['ubah_harga_diskon' => 1], 'batas' => ['ubah_harga_diskon' => 10]]))->assertSessionHas('success');
        $this->assertSame(0, (int) $this->punya('Kasir', 'faktur_penjualan', 'post')->hanya_miliknya); // kotak "own" tidak dikirim
        $this->assertEquals(10, $this->punya('Kasir', 'khusus', 'ubah_harga_diskon')->nilai_batas);
        $this->assertNull($this->punya('Kasir', 'khusus', 'lihat_hpp'));
    }

    public function test_peta_akun_sistem_baca_saja(): void
    {
        [$a] = $this->duaAdmin();
        $this->company();
        $this->asAdmin($a)->get(route('sa.sysaccounts.index'))->assertOk()->assertSee('Piutang Usaha')->assertSee('Perusahaan yang sudah memetakan');
        $this->asAdmin($a)->put('/platform/akun-sistem', [])->assertStatus(405);
        $this->asAdmin($a)->post('/platform/akun-sistem', [])->assertStatus(405);
    }
}
