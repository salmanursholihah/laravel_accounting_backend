<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel Web Proses Akhir Bulan dan Tutup Tahun Buku (/panel/akuntansi/akhir-bulan).
 * Jalankan: php artisan test --filter=PeriodCloseWebTest
 */
class PeriodCloseWebTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/panel/akuntansi/akhir-bulan';

    private User $owner;
    private Company $co;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Tutup ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    private function periodId(int $bulan, int $tahun = 2026): int
    {
        return (int) DB::table('accounting_periods')->where('company_id', $this->co->id)->where('bulan', $bulan)
            ->whereYear('tanggal_mulai', $tahun)->value('id');
    }

    private function periodStatus(int $bulan): string
    {
        return (string) DB::table('accounting_periods')->where('id', $this->periodId($bulan))->value('status');
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(self::PATH)->assertRedirect(route('web.login'));
    }

    public function test_daftar_dan_checklist_tampil(): void
    {
        $this->web()->get(self::PATH)->assertOk()->assertSee('Tahun buku 2026')->assertSee('Januari 2026');
        $this->web()->get(self::PATH . '/periode/' . $this->periodId(1))->assertOk()->assertSee('Neraca saldo seimbang')->assertSee('Tutup periode');
    }

    public function test_tutup_periode_berurutan_dan_riwayat(): void
    {
        $jan = $this->periodId(1);
        $this->web()->post(self::PATH . "/periode/{$jan}/tutup")->assertSessionHas('success');
        $this->assertSame('closed', $this->periodStatus(1));
        $this->web()->get(self::PATH . "/periode/{$jan}")->assertOk()->assertSee('sudah dikunci')->assertSee('Ditutup');

        // sudah dikunci: tidak bisa ditutup lagi
        $this->web()->post(self::PATH . "/periode/{$jan}/tutup")->assertSessionHas('error');
    }

    public function test_tutup_melompati_periode_ditolak(): void
    {
        $mar = $this->periodId(3);
        $this->web()->post(self::PATH . "/periode/{$mar}/tutup")->assertSessionHas('error');
        $this->assertSame('open', $this->periodStatus(3));
        $this->web()->get(self::PATH . "/periode/{$mar}")->assertOk()->assertSee('Gagal');
    }

    public function test_periode_terakhir_hanya_lewat_tutup_tahun(): void
    {
        $des = $this->periodId(12);
        $this->web()->get(self::PATH . "/periode/{$des}")->assertOk()->assertSee('Tutup Tahun Buku');
        $this->web()->post(self::PATH . "/periode/{$des}/tutup")->assertSessionHas('error');
        $this->assertSame('open', $this->periodStatus(12));
    }

    public function test_tutup_tahun_ditolak_bila_periode_belum_tertutup(): void
    {
        $fy = (int) DB::table('fiscal_years')->where('company_id', $this->co->id)->value('id');
        $this->web()->get(self::PATH . "/tahun/{$fy}")->assertOk()->assertSee('Tutup Tahun Buku 2026');
        $this->web()->post(self::PATH . "/tahun/{$fy}/tutup")->assertSessionHas('error');
    }

    public function test_tutup_tahun_buka_kembali(): void
    {
        for ($b = 1; $b <= 11; $b++) {
            $this->web()->post(self::PATH . '/periode/' . $this->periodId($b) . '/tutup')->assertSessionHas('success');
        }
        $fy = (int) DB::table('fiscal_years')->where('company_id', $this->co->id)->value('id');

        $this->web()->post(self::PATH . "/tahun/{$fy}/tutup")->assertSessionHas('success');
        $this->assertSame('closed', (string) DB::table('fiscal_years')->where('id', $fy)->value('status'));
        $this->assertSame('closed', $this->periodStatus(12));

        $this->web()->post(self::PATH . "/tahun/{$fy}/buka-kembali", ['alasan' => 'koreksi'])->assertSessionHas('success');
        $this->assertSame('open', (string) DB::table('fiscal_years')->where('id', $fy)->value('status'));
    }
}
