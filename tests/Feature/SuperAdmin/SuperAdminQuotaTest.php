<?php

namespace Tests\Feature\SuperAdmin;

use App\Exceptions\QuotaException;
use App\Models\User;
use App\Services\Platform\Access\CompanyUserService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Plans\QuotaService;
use App\Services\SuperAdmin\SubscriptionAdminService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-2: penegakan kuota (pengguna, transaksi, perusahaan per akun, berkas) dan paket bawaan perusahaan baru. */
class SuperAdminQuotaTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    private function pasangPaket($company, string $kode, array $batas = []): void
    {
        [$a] = [User::query()->where('is_admin_platform', true)->first() ?? $this->makeAdmin('sa9@platform.test')];
        $id = (int) DB::table('platform_plans')->where('kode', $kode)->value('id');
        if ($batas) {
            DB::table('platform_plans')->where('id', $id)->update($batas);
        }
        app(SubscriptionAdminService::class)->assign($a, $company, $id, 'active', null, null, 'Pasang paket uji');
    }

    public function test_perusahaan_baru_mendapat_paket_bawaan(): void
    {
        config(['plans.assign_default_on_create' => true]);
        $c = $this->company();
        $s = DB::table('company_subscriptions')->where('company_id', $c->id)->first();
        $this->assertNotNull($s);
        $this->assertSame('awal', $s->jenis);
        $this->assertSame((int) DB::table('platform_plans')->where('kode', 'free')->value('id'), (int) $s->plan_id);
    }

    public function test_kuota_pengguna_menolak_undangan_dan_aktivasi_ulang(): void
    {
        $c = $this->company();
        $this->pasangPaket($c, 'free', ['max_users' => 1]); // owner sudah 1
        $kasir = $this->roleId('Kasir');

        $this->expectException(QuotaException::class);
        $this->in($c, fn () => app(CompanyUserService::class)->invite('baru@contoh.test', $kasir, $this->owner));
    }

    public function test_kuota_pengguna_longgar_atau_tanpa_batas_boleh(): void
    {
        $c = $this->company();
        $q = app(QuotaService::class);
        $q->assertCanAddUser($c->id); // legacy: tanpa batas
        $this->pasangPaket($c, 'free', ['max_users' => 3]);
        $q->assertCanAddUser($c->id);
        $this->in($c, fn () => app(CompanyUserService::class)->invite('baru@contoh.test', $this->roleId('Kasir'), $this->owner));
        $this->assertSame(2, $q->usersUsed($c->id)); // owner + undangan menunggu
    }

    public function test_kuota_transaksi_per_bulan(): void
    {
        $c = $this->company();
        $q = app(QuotaService::class);
        $q->assertCanPost($c->id); // legacy
        $this->pasangPaket($c, 'free', ['max_tx_month' => 0]);
        $this->assertSame(0, $q->txUsed($c->id));
        $this->expectException(QuotaException::class);
        $q->assertCanPost($c->id);
    }

    public function test_kuota_transaksi_null_berarti_tanpa_batas(): void
    {
        $c = $this->company();
        $this->pasangPaket($c, 'free', ['max_tx_month' => null]);
        app(QuotaService::class)->assertCanPost($c->id);
        $this->assertTrue(true);
    }

    public function test_batas_perusahaan_per_akun_pemilik(): void
    {
        $c = $this->company();
        $this->pasangPaket($c, 'free', ['max_companies' => 1]);

        $this->expectException(QuotaException::class);
        app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Kedua', 'is_pkp' => false, 'tanggal_mulai_pembukuan' => '2026-01-01']);
    }

    public function test_pemilik_baru_tanpa_perusahaan_boleh_membuat_pertama(): void
    {
        $lain = User::factory()->create(['email' => 'lain@contoh.test'])->fresh();
        $c = app(CreateCompany::class)->handle($lain, ['nama' => 'PT Pertama', 'is_pkp' => false, 'tanggal_mulai_pembukuan' => '2026-01-01']);
        $this->assertNotNull($c->id);
    }

    public function test_batas_ukuran_berkas(): void
    {
        $c = $this->company();
        $q = app(QuotaService::class);
        $q->assertFileSize($c->id, 999 * 1024 * 1024); // legacy
        $this->pasangPaket($c, 'free', ['max_file_mb' => 5]);
        $q->assertFileSize($c->id, 5 * 1024 * 1024);
        $this->expectException(QuotaException::class);
        $q->assertFileSize($c->id, 5 * 1024 * 1024 + 1);
    }

    public function test_dashboard_menampilkan_perusahaan_mendekati_kuota(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->pasangPaket($c, 'free', ['max_users' => 1, 'max_tx_month' => null]);
        $near = app(QuotaService::class)->nearLimit();
        $this->assertSame([$c->id], array_column($near, 'company_id'));
        $this->asAdmin($a)->get(route('sa.dashboard'))->assertOk()->assertSee($c->nama);
    }
}
