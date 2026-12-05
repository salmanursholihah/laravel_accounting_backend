<?php

namespace Tests\Feature\Seeders;

use App\Models\Company;
use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use Database\Seeders\BackfillSystemAccountsSeeder;
use Database\Seeders\ManufacturingDemoSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Seeder perbaikan akun default + data demo manufaktur. Memerlukan MySQL asli. Jalankan: php artisan test --filter=ManufacturingSeedersTest */
class ManufacturingSeedersTest extends TestCase
{
    use RefreshDatabase;

    private function perusahaanDagang(): Company
    {
        $this->seed(RbacSeeder::class);
        $owner = User::factory()->create()->fresh();

        return app(CreateCompany::class)->handle($owner, [
            'nama' => 'PT Maju Jaya', 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
    }

    private function terpetakan(int $companyId, string $key): bool
    {
        return DB::table('system_accounts')->where(['company_id' => $companyId, 'kunci_akun' => $key])->exists();
    }

    public function test_backfill_memetakan_akun_manufaktur_pada_perusahaan_dagang(): void
    {
        $c = $this->perusahaanDagang();
        $this->assertFalse($this->terpetakan($c->id, 'barang_dalam_proses'));

        $this->seed(BackfillSystemAccountsSeeder::class);

        $this->assertTrue($this->terpetakan($c->id, 'barang_dalam_proses'));
        $this->assertTrue($this->terpetakan($c->id, 'persediaan_barang_jadi'));
        $this->assertDatabaseHas('accounts', ['company_id' => $c->id, 'kode' => '1-1320', 'nama' => 'Barang Dalam Proses']);
    }

    public function test_data_demo_manufaktur_lengkap_dan_idempoten(): void
    {
        $c = $this->perusahaanDagang();

        $this->seed(ManufacturingDemoSeeder::class);
        $this->seed(ManufacturingDemoSeeder::class); // diulang: tidak boleh ganda atau error

        foreach (['BB-001', 'BB-002', 'BJ-001'] as $kode) {
            $this->assertSame(1, DB::table('items')->where(['company_id' => $c->id, 'kode' => $kode])->count());
        }
        $this->assertSame(1, DB::table('contacts')->where(['company_id' => $c->id, 'kode' => 'CUST-001'])->count());
        $this->assertSame(1, DB::table('journals')->where(['company_id' => $c->id, 'is_opening' => true])->count());
        $this->assertEquals(150, DB::table('stock_balances')->where('company_id', $c->id)->sum('qty_saldo'));
    }
}
