<?php

namespace Tests\Feature\FixedAssets;

use App\Models\User;
use App\Modules\Accounting\ChartOfAccounts\Account;
use App\Modules\Accounting\Periods\AccountingPeriod;
use App\Modules\Accounting\Posting\PostingOrchestrator;
use App\Modules\FixedAssets\Assets\FixedAssetService;
use App\Modules\FixedAssets\Categories\AssetCategoryService;
use App\Modules\FixedAssets\Changes\AssetChangeCalculator;
use App\Modules\FixedAssets\Changes\AssetChangeService;
use App\Modules\FixedAssets\Depreciation\DepreciationService;
use App\Modules\FixedAssets\FixedAssetException;
use App\Modules\FixedAssets\Locations\AssetLocationService;
use App\Modules\FixedAssets\Models\AssetCategory;
use App\Modules\FixedAssets\Models\FixedAsset;
use App\Modules\Platform\Actions\CreateCompany;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\CompanyUser;
use App\Modules\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Migrasi aset lama dengan akumulasi awal (7D-3b3). BELUM pernah dijalankan oleh penulisnya: jalankan di MySQL 8 asli.
 * Mulai pembukuan 2026-01-01; aturan awal penyusutan bawaan = bulan perolehan, jadi aset 2025-07-15 mulai disusutkan 2025-07-01
 * dan sudah 6 bulan lewat (Jul-Des 2025) saat pembukuan dimulai; bulan pertama di sistem (Jan 2026) = bulan ke-7.
 */
class LegacyAssetTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private AssetCategory $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->owner = User::factory()->create();
        $this->co = app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Lama ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);
        app(CurrentCompany::class)->set($this->co, CompanyUser::where(['company_id' => $this->co->id, 'user_id' => $this->owner->id])->firstOrFail());
        app(\App\Modules\Platform\Access\PermissionChecker::class)->flush();

        $this->cat = app(AssetCategoryService::class)->create([
            'kode' => 'KAT-L', 'nama' => 'Kategori L', 'akun_aset_id' => $this->acc('1-2100'), 'akun_akumulasi_id' => $this->acc('1-2900'), 'akun_beban_id' => $this->acc('6-3000'),
        ], $this->owner);
    }

    // ------------------------------------------------------------------------------------------ pembantu

    private function acc(string $kode): int
    {
        return (int) Account::query()->where('kode', $kode)->value('id');
    }

    /** Aset lama: diperoleh 2025-07-15, harga 12 juta, umur 24 bulan, akumulasi awal 3,5 juta (BUKAN 3 juta hasil garis lurus murni). */
    private function legacy(string $kode, string $harga = '12000000', int $umur = 24, mixed $akum = '3500000', string $tgl = '2025-07-15'): FixedAsset
    {
        $data = ['kode' => $kode, 'nama' => "Aset {$kode}", 'category_id' => $this->cat->id, 'tanggal_perolehan' => $tgl, 'harga_perolehan' => $harga, 'nilai_residu' => '0', 'umur_bulan' => $umur];
        if ($akum !== false) {
            $data['akumulasi_awal'] = $akum;
        }

        return app(FixedAssetService::class)->create($data, $this->owner);
    }

    private function baru(string $kode, mixed $akum = null): FixedAsset
    {
        $data = ['kode' => $kode, 'nama' => "Aset {$kode}", 'category_id' => $this->cat->id, 'tanggal_perolehan' => '2026-01-10', 'harga_perolehan' => '12000000', 'nilai_residu' => '0', 'umur_bulan' => 12];
        if ($akum !== null) {
            $data['akumulasi_awal'] = $akum;
        }

        return app(FixedAssetService::class)->create($data, $this->owner);
    }

    private function periodId(int $bulan): int
    {
        return (int) AccountingPeriod::query()->where('bulan', $bulan)->value('id');
    }

    private function run(int $bulan): array
    {
        return app(DepreciationService::class)->run($this->periodId($bulan), $this->owner);
    }

    private function nilaiBulan(FixedAsset $a, int $bulanKe): string
    {
        return (string) DB::table('depreciation_schedules')->where('asset_id', $a->id)->where('bulan_ke', $bulanKe)->value('nilai_penyusutan');
    }

    private function sched(FixedAsset $a, int $bulanKe): object
    {
        return DB::table('depreciation_schedules')->where('asset_id', $a->id)->where('bulan_ke', $bulanKe)->first();
    }

    private function assertMoney(string $expected, mixed $actual): void
    {
        $this->assertSame(0, bccomp($expected, (string) $actual, 4), "Diharapkan {$expected}, didapat {$actual}");
    }

    private function assertErr(string $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Seharusnya ditolak: {$code}");
        } catch (FixedAssetException $e) {
            $this->assertSame($code, $e->errorCode);
        }
    }

    // ------------------------------------------------------------------------------------------ tes

    public function test_aset_lama_wajib_akumulasi_awal(): void
    {
        $this->assertErr('opening_required', fn () => $this->legacy('L0', '12000000', 24, false));
        $this->assertSame(0, FixedAsset::query()->where('kode', 'L0')->count());
    }

    public function test_aset_baru_menolak_akumulasi_awal_positif(): void
    {
        $this->assertErr('opening_not_allowed', fn () => $this->baru('B1', '1000'));

        $a = $this->baru('B2', '0'); // nol diabaikan
        $a = $a->fresh();
        $this->assertNull($a->akumulasi_awal);
        $this->assertSame(0, (int) $a->bulan_susut_awal);
        $this->assertNull($a->susut_rebase_bulan);
    }

    public function test_aset_lama_menyimpan_bulan_awal_dan_penanda_hitung_ulang(): void
    {
        $a = $this->legacy('L1')->fresh();

        $this->assertSame(6, (int) $a->bulan_susut_awal);
        $this->assertSame(7, (int) $a->susut_rebase_bulan);
        $this->assertMoney('3500000', $a->akumulasi_awal);
        $this->assertSame('2025-07-01', $a->tanggal_mulai_susut->toDateString());
    }

    public function test_validasi_akumulasi_awal(): void
    {
        $this->assertErr('opening_exceeds_base', fn () => $this->legacy('V1', '12000000', 24, '13000000'));
        $this->assertErr('validation', fn () => $this->legacy('V2', '12000000', 24, '-5'));
        // sudah lewat umur manfaat sebelum pembukuan (6 bulan lewat, umur 6): akumulasi harus = dasar
        $this->assertErr('opening_invalid', fn () => $this->legacy('V3', '12000000', 6, '5000000'));
        $ok = $this->legacy('V4', '12000000', 6, '12000000');
        $this->assertSame(6, (int) $ok->fresh()->bulan_susut_awal);
    }

    public function test_penyusutan_pertama_memakai_akumulasi_awal_dan_sisa_umur(): void
    {
        $a = $this->legacy('P1');
        $r = $this->run(1);

        $this->assertSame(1, $r['jumlah_aset']);
        // (12.000.000 - 3.500.000) / (24 - 6) = 472.222,2222
        $this->assertMoney('472222.2222', $this->nilaiBulan($a, 7));
        $s = $this->sched($a, 7);
        $this->assertMoney('3972222.2222', $s->akumulasi);
        $this->assertMoney('8027777.7778', $s->nilai_buku);
        $this->assertSame(0, DB::table('depreciation_schedules')->where('asset_id', $a->id)->where('bulan_ke', '<=', 6)->count());

        $beban = (string) DB::table('journal_lines as jl')->join('journals as j', 'j.id', '=', 'jl.journal_id')
            ->where('jl.company_id', $this->co->id)->where('jl.account_id', $this->acc('6-3000'))->where('j.source_type', 'depreciation_run')
            ->selectRaw('COALESCE(SUM(jl.debit - jl.kredit), 0) AS s')->value('s');
        $this->assertMoney('472222.2222', $beban);
    }

    public function test_bulan_berurutan_dan_tidak_boleh_loncat(): void
    {
        $a = $this->legacy('S1');
        $this->assertErr('previous_period_not_run', fn () => $this->run(2));

        $this->run(1);
        $this->run(2);
        $this->assertMoney('472222.2222', $this->nilaiBulan($a, 8)); // 8.027.777,7778 / 17
        $this->assertSame(8, (int) $this->sched($a, 8)->bulan_ke);
    }

    public function test_bulan_terakhir_menutup_sisa_sampai_residu(): void
    {
        // umur 8, sudah 6 bulan: tersisa 2 bulan (Jan, Feb 2026) untuk dasar 8 juta - akumulasi 6 juta
        $a = $this->legacy('T1', '8000000', 8, '6000000');
        $this->run(1);
        $this->run(2);

        $this->assertMoney('1000000', $this->nilaiBulan($a, 7));
        $this->assertMoney('1000000', $this->nilaiBulan($a, 8));
        $s = $this->sched($a, 8);
        $this->assertMoney('8000000', $s->akumulasi);
        $this->assertMoney('0', $s->nilai_buku);
    }

    public function test_aset_yang_sudah_habis_sebelum_pembukuan_tidak_ikut_disusutkan(): void
    {
        $a = $this->legacy('H1', '12000000', 6, '12000000');
        $r = $this->run(1);

        $this->assertSame(0, $r['jumlah_aset']);
        $this->assertSame(0, DB::table('depreciation_schedules')->where('asset_id', $a->id)->count());
    }

    public function test_perubahan_aset_pada_aset_lama_memakai_akumulasi_awal(): void
    {
        $a = $this->legacy('C1');
        $this->run(1);

        $c = app(AssetChangeService::class)->create(['tanggal' => '2026-01-20', 'asset_id' => $a->id, 'umur_baru' => 30, 'alasan' => 'Koreksi umur'], $this->owner);
        app(PostingOrchestrator::class)->post('asset_change', (int) $c->id, $this->owner);

        $a = $a->fresh();
        $this->assertSame(30, (int) $a->umur_bulan);
        $this->assertSame(8, (int) $a->susut_rebase_bulan);
        $this->assertMoney('3972222.2222', $c->fresh()->akumulasi_saat_ubah);

        $this->run(2);
        // (12.000.000 - 3.972.222,2222) / (30 - 7) = 349.033,8164
        $this->assertMoney('349033.8164', $this->nilaiBulan($a, 8));

        // void memulihkan penanda aset lama (rebase 7), bukan null
        app(DepreciationService::class)->void($this->periodId(2), 'Salah', $this->owner);
        app(PostingOrchestrator::class)->void('asset_change', (int) $c->id, 'Salah', $this->owner);
        $a = $a->fresh();
        $this->assertSame(24, (int) $a->umur_bulan);
        $this->assertSame(7, (int) $a->susut_rebase_bulan);
    }

    public function test_perubahan_aset_sebelum_bulan_pertama_pembukuan_ditolak(): void
    {
        $a = $this->legacy('C2');

        $this->assertErr('change_before_books_start', fn () => app(AssetChangeCalculator::class)->figures($a->fresh(), '2025-12-15', '0', 30, null));
    }

    public function test_perubahan_pertama_pada_aset_lama_wajib_menunggu_penyusutan_bulan_pertama(): void
    {
        $a = $this->legacy('C3');

        // Jan 2026 = bulan ke-7 belum disusutkan: 0 dari 1 bulan
        $this->assertErr('depreciation_not_run', fn () => app(AssetChangeCalculator::class)->figures($a->fresh(), '2026-01-20', '0', 30, null));
    }

    public function test_ubah_aset_lama_menghitung_ulang_bulan_awal_dan_status_aset_lama(): void
    {
        $a = $this->legacy('U1');
        $svc = app(FixedAssetService::class);

        $a = $svc->update($a->id, ['tanggal_perolehan' => '2025-10-05', 'akumulasi_awal' => '1500000'], $this->owner)->fresh();
        $this->assertSame(3, (int) $a->bulan_susut_awal); // Okt, Nov, Des 2025
        $this->assertSame(4, (int) $a->susut_rebase_bulan);
        $this->assertMoney('1500000', $a->akumulasi_awal);

        // dipindah ke sesudah pembukuan tanpa menyebut akumulasi: tidak lagi aset lama, nilai lama diabaikan
        $a = $svc->update($a->id, ['tanggal_perolehan' => '2026-02-01'], $this->owner)->fresh();
        $this->assertNull($a->akumulasi_awal);
        $this->assertSame(0, (int) $a->bulan_susut_awal);
        $this->assertNull($a->susut_rebase_bulan);

        // dan sebaliknya: kembali ke tanggal lama tanpa akumulasi ditolak
        $this->assertErr('opening_required', fn () => $svc->update($a->id, ['tanggal_perolehan' => '2025-10-05'], $this->owner));
    }

    public function test_field_keuangan_terkunci_bila_ada_perubahan_aset_terposting_walau_penyusutan_dibatalkan(): void
    {
        $a = $this->legacy('K1');
        $this->run(1);
        $c = app(AssetChangeService::class)->create(['tanggal' => '2026-01-20', 'asset_id' => $a->id, 'umur_baru' => 30, 'alasan' => 'Koreksi umur'], $this->owner);
        app(PostingOrchestrator::class)->post('asset_change', (int) $c->id, $this->owner);
        app(DepreciationService::class)->void($this->periodId(1), 'Ulang', $this->owner);

        $this->assertErr('asset_locked', fn () => app(FixedAssetService::class)->update($a->id, ['harga_perolehan' => '13000000'], $this->owner));
    }

    public function test_ringkasan_aset_lama_per_kategori(): void
    {
        $this->legacy('R1');                                        // 12 jt, akumulasi 3,5 jt
        $this->legacy('R2', '8000000', 24, '6000000', '2025-03-10'); // 8 jt, akumulasi 6 jt (10 bulan Mar-Des 2025 lewat; 6 jt dalam batas dasar)
        $this->baru('R3');                                          // bukan aset lama: tidak ikut

        $r = app(FixedAssetService::class)->openingSummary();
        $this->assertCount(1, $r['data']);
        $this->assertSame(2, $r['total']['jumlah_aset']);
        $this->assertMoney('20000000', $r['total']['harga_perolehan']);
        $this->assertMoney('9500000', $r['total']['akumulasi_awal']);
        $this->assertMoney('10500000', $r['total']['nilai_buku_awal']);
        $this->assertSame($this->acc('1-2100'), (int) $r['data'][0]['akun_aset_id']);
    }

    public function test_laporan_per_lokasi_memakai_akumulasi_awal_sebelum_ada_jadwal(): void
    {
        $this->legacy('Q1');
        $svc = app(AssetLocationService::class);

        $this->assertMoney('8500000', $svc->report()['total']['nilai_buku']);

        $this->run(1);
        $this->assertMoney('8027777.7778', $svc->report()['total']['nilai_buku']);
    }
}
