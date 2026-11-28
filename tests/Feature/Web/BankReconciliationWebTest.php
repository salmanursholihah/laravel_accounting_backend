<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Company;
use App\Models\User;
use App\Services\CashBank\BankAccounts\BankAccountService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\StatementImport;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel Web Rekening Koran (wizard impor CSV) dan Rekonsiliasi Bank.
 * Jalankan: php artisan test --filter=BankReconciliationWebTest
 */
class BankReconciliationWebTest extends TestCase
{
    use RefreshDatabase;

    private const STM = '/panel/kas-bank/rekening-koran';
    private const REC = '/panel/kas-bank/rekonsiliasi';

    private const CSV_ID = "Tanggal,Keterangan,Debit,Kredit,Saldo\n05/11/2026,Biaya admin,15.000,,-15.000\n10/11/2026,Bunga,,50.000,35.000";

    private User $owner;
    private Company $co;
    private int $bank;
    private int $akunPendapatan;
    private int $akunBeban;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Rekon ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
        app(CurrentCompany::class)->runAs($this->co, function () {
            $acc = fn (string $kode) => (int) Account::query()->where('kode', $kode)->value('id');
            $this->bank = (int) app(BankAccountService::class)->create(['account_id' => $acc('1-1120'), 'nama_bank' => 'BCA', 'no_rekening' => '123'], $this->owner)->id;
            $this->akunPendapatan = (int) Account::query()->where('tipe', 'revenue')->where('is_header', false)->where('is_aktif', true)->orderBy('kode')->value('id');
            $this->akunBeban = (int) Account::query()->where('tipe', 'expense')->where('is_header', false)->where('is_aktif', true)->orderBy('kode')->value('id');
        });
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    /** Langkah 1 wizard dengan teks CSV yang ditempel. */
    private function langkah1(string $csv, string $akhir = '35000'): void
    {
        $this->web()->post(self::STM . '/baru', [
            'bank_account_id' => $this->bank, 'periode_mulai' => '2026-11-01', 'periode_selesai' => '2026-11-30',
            'saldo_awal' => '0', 'saldo_akhir' => $akhir, 'tempel' => $csv, 'ada_judul' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('web.cashbank.statements.map'));
    }

    private function langkah2Id(): \Illuminate\Testing\TestResponse
    {
        return $this->web()->post(self::STM . '/petakan', [
            'map' => ['tanggal' => '0', 'deskripsi' => '1', 'debit' => '2', 'kredit' => '3', 'saldo' => '4', 'jumlah' => ''],
            'mode' => 'dua_kolom', 'format_tanggal' => 'd/m/Y', 'format_angka' => 'id',
        ]);
    }

    private function buatStatement(): int
    {
        $this->langkah1(self::CSV_ID);
        $this->langkah2Id()->assertSessionHasNoErrors();

        return (int) DB::table('bank_statements')->where('company_id', $this->co->id)->value('id');
    }

    public function test_pembaca_csv_mengenali_pemisah_dan_format(): void
    {
        $rows = StatementImport::parse("tanggal;jumlah\n2026-11-05;-15000\n");
        $this->assertSame([['tanggal', 'jumlah'], ['2026-11-05', '-15000']], $rows);
        $this->assertSame(['1234567.89', false], StatementImport::toNumber('1.234.567,89', 'id'));
        $this->assertSame(['1234567.89', true], StatementImport::toNumber('(1,234,567.89)', 'en'));
        $this->assertSame('2026-11-05', StatementImport::toDate('05/11/2026', 'd/m/Y'));
        $this->expectException(\InvalidArgumentException::class);
        StatementImport::toDate('31/02/2026', 'd/m/Y');
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(self::STM)->assertRedirect(route('web.login'));
        $this->get(self::REC)->assertRedirect(route('web.login'));
    }

    public function test_halaman_daftar_dan_form_tampil(): void
    {
        $this->web()->get(self::STM)->assertOk()->assertSee('Rekening Koran');
        $this->web()->get(self::STM . '/baru')->assertOk()->assertSee('langkah 1');
        $this->web()->get(self::REC)->assertOk()->assertSee('Rekonsiliasi Bank');
    }

    public function test_impor_csv_dua_langkah_dan_tampil(): void
    {
        $this->langkah1(self::CSV_ID);
        $this->web()->get(self::STM . '/petakan')->assertOk()->assertSee('langkah 2')->assertSee('Biaya admin');
        $this->langkah2Id()->assertSessionHasNoErrors();

        $id = (int) DB::table('bank_statements')->where('company_id', $this->co->id)->value('id');
        $this->assertGreaterThan(0, $id);
        $this->assertSame(2, DB::table('bank_statement_lines')->where('bank_statement_id', $id)->count());
        $this->web()->get(self::STM . "/{$id}")->assertOk()->assertSee('Bunga')->assertSee('Impor CSV');
        $this->web()->get(self::STM)->assertOk()->assertSee('BCA');
    }

    public function test_impor_satu_kolom_jumlah_bertanda(): void
    {
        $this->langkah1("tanggal;jumlah\n2026-11-05;-15000\n2026-11-10;50000");
        $this->web()->post(self::STM . '/petakan', [
            'map' => ['tanggal' => '0', 'deskripsi' => '', 'debit' => '', 'kredit' => '', 'saldo' => '', 'jumlah' => '1'],
            'mode' => 'satu_kolom', 'format_tanggal' => 'Y-m-d', 'format_angka' => 'en',
        ])->assertSessionHasNoErrors();
        $id = (int) DB::table('bank_statements')->where('company_id', $this->co->id)->value('id');
        $this->assertSame('15000.0000', (string) DB::table('bank_statement_lines')->where('bank_statement_id', $id)->where('line_no', 1)->value('debit'));
        $this->assertSame('50000.0000', (string) DB::table('bank_statement_lines')->where('bank_statement_id', $id)->where('line_no', 2)->value('kredit'));
    }

    public function test_saldo_tidak_cocok_dan_tanggal_salah_ditolak(): void
    {
        $this->langkah1(self::CSV_ID, '99999');
        $this->langkah2Id()->assertSessionHasErrors('form');
        $this->assertSame(0, DB::table('bank_statements')->where('company_id', $this->co->id)->count());

        $this->web()->post(self::STM . '/petakan', [
            'map' => ['tanggal' => '0', 'deskripsi' => '1', 'debit' => '2', 'kredit' => '3', 'saldo' => '', 'jumlah' => ''],
            'mode' => 'dua_kolom', 'format_tanggal' => 'Y-m-d', 'format_angka' => 'id',
        ])->assertSessionHasErrors('form');
    }

    public function test_langkah_dua_tanpa_sesi_kembali_ke_langkah_satu(): void
    {
        $this->web()->get(self::STM . '/petakan')->assertRedirect(route('web.cashbank.statements.create'));
    }

    public function test_rekonsiliasi_buat_transaksi_selesai_dan_buka_kembali(): void
    {
        $st = $this->buatStatement();
        $this->web()->post(self::REC, ['bank_statement_id' => $st])->assertSessionHasNoErrors();
        $rid = (int) DB::table('bank_reconciliations')->where('company_id', $this->co->id)->value('id');
        $this->assertGreaterThan(0, $rid);
        $this->web()->get(self::REC . "/{$rid}")->assertOk()->assertSee('Bunga')->assertSee('Biaya admin');

        // rekonsiliasi kedua untuk rekening koran yang sama ditolak
        $this->web()->post(self::REC, ['bank_statement_id' => $st])->assertSessionHasErrors('form');

        $kredit = (int) DB::table('bank_statement_lines')->where('bank_statement_id', $st)->where('line_no', 2)->value('id');
        $debit = (int) DB::table('bank_statement_lines')->where('bank_statement_id', $st)->where('line_no', 1)->value('id');

        // selesai sebelum cocok ditolak
        $this->web()->post(self::REC . "/{$rid}/selesai")->assertSessionHas('error');

        $this->web()->post(self::REC . "/{$rid}/transaksi", ['bank_statement_line_id' => $kredit, 'account_id' => $this->akunPendapatan, 'memo' => 'Bunga bank'])->assertSessionHas('success');
        $this->web()->post(self::REC . "/{$rid}/transaksi", ['bank_statement_line_id' => $debit, 'account_id' => $this->akunBeban])->assertSessionHas('success');
        $this->assertSame(2, DB::table('reconciliation_items')->where('bank_reconciliation_id', $rid)->count());

        $this->web()->post(self::REC . "/{$rid}/selesai")->assertSessionHas('success');
        $this->assertSame('selesai', DB::table('bank_reconciliations')->where('id', $rid)->value('status'));

        $this->web()->post(self::REC . "/{$rid}/buka-kembali", ['alasan' => 'koreksi'])->assertSessionHas('success');
        $this->assertSame('dibuka_kembali', DB::table('bank_reconciliations')->where('id', $rid)->value('status'));
    }

    public function test_batalkan_pasangan_dan_hapus_sesi(): void
    {
        $st = $this->buatStatement();
        $this->web()->post(self::REC, ['bank_statement_id' => $st])->assertSessionHasNoErrors();
        $rid = (int) DB::table('bank_reconciliations')->where('company_id', $this->co->id)->value('id');
        $kredit = (int) DB::table('bank_statement_lines')->where('bank_statement_id', $st)->where('line_no', 2)->value('id');

        $this->web()->post(self::REC . "/{$rid}/transaksi", ['bank_statement_line_id' => $kredit, 'account_id' => $this->akunPendapatan])->assertSessionHas('success');
        $item = (int) DB::table('reconciliation_items')->where('bank_reconciliation_id', $rid)->value('id');

        $this->web()->delete(self::REC . "/{$rid}/cocok/{$item}")->assertSessionHas('success');
        $this->assertSame(0, DB::table('reconciliation_items')->where('bank_reconciliation_id', $rid)->count());

        $this->web()->post(self::REC . "/{$rid}/otomatis", ['toleransi' => 3])->assertSessionHas('success');

        // rekening koran yang dipakai sesi tidak bisa dihapus; setelah sesi dihapus baru bisa
        $this->web()->delete(self::STM . "/{$st}")->assertSessionHas('error');
        $this->web()->delete(self::REC . "/{$rid}")->assertSessionHas('success');
        $this->web()->delete(self::STM . "/{$st}")->assertSessionHas('success');
        $this->assertSame(0, DB::table('bank_statements')->where('company_id', $this->co->id)->count());
    }
}
