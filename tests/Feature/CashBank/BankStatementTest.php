<?php

namespace Tests\Feature\CashBank;

use App\Models\User;
use App\Modules\Accounting\ChartOfAccounts\Account;
use App\Modules\CashBank\BankAccounts\BankAccountService;
use App\Modules\CashBank\CashBankException;
use App\Modules\CashBank\Models\BankAccount;
use App\Modules\CashBank\Reconciliation\BankReconciliationService;
use App\Modules\CashBank\Statements\BankStatementService;
use App\Modules\Platform\Actions\CreateCompany;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\CompanyUser;
use App\Modules\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Rekening Koran: simpan, validasi saldo/tanggal/sisi, tumpang tindih periode, hapus (ditolak bila dipakai rekonsiliasi). */
class BankStatementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private BankAccount $kas;
    private BankAccount $bca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create();
        $this->co = app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Koran ' . uniqid(), 'is_pkp' => false, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);
        $m = CompanyUser::where(['company_id' => $this->co->id, 'user_id' => $this->owner->id])->firstOrFail();
        app(CurrentCompany::class)->set($this->co, $m);
        app(\App\Modules\Platform\Access\PermissionChecker::class)->flush();

        $this->kas = app(BankAccountService::class)->create(['account_id' => $this->acc('1-1110'), 'nama_bank' => 'Kas Kecil', 'is_kas' => true], $this->owner);
        $this->bca = app(BankAccountService::class)->create(['account_id' => $this->acc('1-1120'), 'nama_bank' => 'BCA', 'no_rekening' => '123'], $this->owner);
    }

    private function acc(string $kode): int
    {
        return (int) Account::query()->where('kode', $kode)->value('id');
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'bank_account_id' => $this->bca->id, 'periode_mulai' => '2026-10-01', 'periode_selesai' => '2026-10-31',
            'saldo_awal' => '1000000', 'saldo_akhir' => '1300000', 'sumber' => 'impor',
            'baris' => [
                ['tanggal' => '2026-10-05', 'deskripsi' => 'Setoran', 'kredit' => '500000'],
                ['tanggal' => '2026-10-10', 'deskripsi' => 'Biaya admin', 'debit' => '200000'],
            ],
        ];
    }

    private function svc(): BankStatementService
    {
        return app(BankStatementService::class);
    }

    public function test_simpan_dan_baca_rekening_koran(): void
    {
        $r = $this->svc()->create($this->payload(), $this->owner);
        $this->assertSame(2, $r['jumlah_baris']);
        $this->assertSame('impor', $r['sumber']);
        $show = $this->svc()->show($r['id']);
        $this->assertCount(2, $show['baris']);
        $this->assertSame('belum', $show['baris'][0]['status_cocok']);
        $this->assertSame(1, $show['baris'][0]['line_no']);
        [$rows, $next] = $this->svc()->list(null, null, 50);
        $this->assertCount(1, $rows);
        $this->assertNull($next);
    }

    public function test_saldo_tidak_cocok_ditolak(): void
    {
        $this->expectException(CashBankException::class);
        $this->expectExceptionMessage('Saldo tidak cocok');
        $this->svc()->create($this->payload(['saldo_akhir' => '1400000']), $this->owner);
    }

    public function test_baris_dengan_dua_sisi_atau_nol_ditolak(): void
    {
        foreach ([['debit' => '10', 'kredit' => '10'], ['debit' => '0', 'kredit' => '0']] as $sisi) {
            try {
                $this->svc()->create($this->payload(['baris' => [['tanggal' => '2026-10-05'] + $sisi]]), $this->owner);
                $this->fail('Seharusnya ditolak');
            } catch (CashBankException $e) {
                $this->assertSame('statement_line_amount', $e->errorCode);
            }
        }
    }

    public function test_tanggal_di_luar_periode_ditolak(): void
    {
        try {
            $this->svc()->create($this->payload(['baris' => [['tanggal' => '2026-11-02', 'kredit' => '300000']]]), $this->owner);
            $this->fail('Seharusnya ditolak');
        } catch (CashBankException $e) {
            $this->assertSame('statement_line_date', $e->errorCode);
        }
    }

    public function test_kas_ditolak_dan_periode_tumpang_tindih_ditolak(): void
    {
        try {
            $this->svc()->create($this->payload(['bank_account_id' => $this->kas->id]), $this->owner);
            $this->fail('Seharusnya ditolak');
        } catch (CashBankException $e) {
            $this->assertSame('statement_cash_account', $e->errorCode);
        }

        $this->svc()->create($this->payload(), $this->owner);
        try {
            $this->svc()->create($this->payload(['periode_mulai' => '2026-10-31', 'periode_selesai' => '2026-11-30', 'baris' => [['tanggal' => '2026-11-02', 'kredit' => '300000']]]), $this->owner);
            $this->fail('Seharusnya ditolak');
        } catch (CashBankException $e) {
            $this->assertSame('statement_overlap', $e->errorCode);
            $this->assertSame(409, $e->status);
        }
    }

    public function test_hapus_ditolak_bila_dipakai_rekonsiliasi(): void
    {
        $id = $this->svc()->create($this->payload(), $this->owner)['id'];
        $rec = app(BankReconciliationService::class)->create($id, $this->owner);

        $this->assertSame($rec->id, $this->svc()->show($id)['rekonsiliasi_id']);
        try {
            $this->svc()->delete($id, $this->owner);
            $this->fail('Seharusnya ditolak');
        } catch (CashBankException $e) {
            $this->assertSame('statement_in_use', $e->errorCode);
        }

        app(BankReconciliationService::class)->delete($rec->id, $this->owner);
        $this->svc()->delete($id, $this->owner);
        $this->assertCount(0, $this->svc()->list(null, null, 50)[0]);
    }
}
