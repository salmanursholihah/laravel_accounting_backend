<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\Company;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts\AccountService;
use App\Services\CashBank\BankAccounts\BankAccountService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel Web Rekening Kas/Bank (/panel/kas-bank/rekening). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=BankAccountWebTest
 */
class BankAccountWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function company(?User $owner = null): Company
    {
        return app(CreateCompany::class)->handle($owner ?? $this->owner, [
            'nama' => 'PT Bank ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01',
        ]);
    }

    private function as(User $u, Company $c): static
    {
        return $this->actingAs($u, 'web')->withSession(['active_company' => $c->public_id]);
    }

    private function in(Company $c, callable $fn): mixed
    {
        return app(CurrentCompany::class)->runAs($c, $fn);
    }

    private function kasAccount(Company $c, string $kode): Account
    {
        return $this->in($c, fn () => app(AccountService::class)->create(['kode' => $kode, 'nama' => 'Kas ' . $kode, 'tipe' => 'asset', 'sub_tipe' => 'cash_bank'], $this->owner));
    }

    private function bank(Company $c, string $kode): BankAccount
    {
        $a = $this->kasAccount($c, $kode);

        return $this->in($c, fn () => app(BankAccountService::class)->create(['account_id' => $a->id, 'nama_bank' => 'Bank Uji', 'no_rekening' => '123'], $this->owner));
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/kas-bank/rekening')->assertRedirect(route('web.login'));
    }

    public function test_tambah_rekening_dengan_akun_baru_membuat_akun_kas_bank(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.cashbank.accounts.store'), [
            'akun_baru_kode' => 'T-BCA1', 'akun_baru_nama' => 'Bank BCA Uji', 'nama_bank' => 'BCA', 'no_rekening' => '0011', 'atas_nama' => 'PT Uji', 'is_kas' => 0,
        ])->assertRedirect(route('web.cashbank.accounts.index'))->assertSessionHas('success');

        $a = $this->in($c, fn () => Account::query()->where('kode', 'T-BCA1')->first());
        $this->assertSame('cash_bank', $a->sub_tipe);
        $this->assertSame('asset', $a->tipe);
        $this->assertDatabaseHas('bank_accounts', ['account_id' => $a->id, 'nama_bank' => 'BCA', 'no_rekening' => '0011', 'is_aktif' => 1]);
        $this->as($this->owner, $c)->get(route('web.cashbank.accounts.index'))->assertOk()->assertSee('Bank BCA Uji')->assertSee('0011');
    }

    public function test_tambah_rekening_dengan_akun_kas_bank_yang_ada(): void
    {
        $c = $this->company();
        $a = $this->kasAccount($c, 'T-KAS1');

        $this->as($this->owner, $c)->post(route('web.cashbank.accounts.store'), ['account_id' => $a->id, 'nama_bank' => 'Kas Kecil', 'is_kas' => 1])
            ->assertRedirect(route('web.cashbank.accounts.index'));
        $this->assertDatabaseHas('bank_accounts', ['account_id' => $a->id, 'is_kas' => 1]);

        // akun yang sama tidak bisa didaftarkan dua kali
        $this->as($this->owner, $c)->post(route('web.cashbank.accounts.store'), ['account_id' => $a->id])->assertSessionHasErrors('form');
    }

    public function test_akun_bukan_kas_bank_ditolak(): void
    {
        $c = $this->company();
        $beban = $this->in($c, fn () => app(AccountService::class)->create(['kode' => 'T-BEB', 'nama' => 'Beban', 'tipe' => 'expense'], $this->owner));

        $this->as($this->owner, $c)->post(route('web.cashbank.accounts.store'), ['account_id' => $beban->id])->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('bank_accounts', ['account_id' => $beban->id]);
    }

    public function test_validasi_wajib_pilih_akun_atau_isi_akun_baru(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.cashbank.accounts.store'), ['nama_bank' => 'X'])
            ->assertSessionHasErrors(['account_id', 'akun_baru_kode']);
        $this->as($this->owner, $c)->post(route('web.cashbank.accounts.store'), ['akun_baru_kode' => 'T-X'])
            ->assertSessionHasErrors(['akun_baru_nama']);
    }

    public function test_ubah_data_rekening_dan_nonaktifkan_tanpa_mengganti_akun(): void
    {
        $c = $this->company();
        $b = $this->bank($c, 'T-UBH');

        $this->as($this->owner, $c)->put(route('web.cashbank.accounts.update', $b->id), ['nama_bank' => 'Bank Baru', 'no_rekening' => '999', 'is_kas' => 0, 'is_aktif' => 0])
            ->assertRedirect(route('web.cashbank.accounts.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('bank_accounts', ['id' => $b->id, 'account_id' => $b->account_id, 'nama_bank' => 'Bank Baru', 'is_aktif' => 0]);

        // mengganti akun lewat formulir tidak diizinkan
        $lain = $this->kasAccount($c, 'T-LAIN');
        $this->as($this->owner, $c)->put(route('web.cashbank.accounts.update', $b->id), ['account_id' => $lain->id, 'nama_bank' => 'X'])->assertSessionHasErrors('account_id');
        $this->assertDatabaseHas('bank_accounts', ['id' => $b->id, 'account_id' => $b->account_id]);
    }

    public function test_hapus_rekening_belum_dipakai_berhasil(): void
    {
        $c = $this->company();
        $b = $this->bank($c, 'T-DEL');

        $this->as($this->owner, $c)->delete(route('web.cashbank.accounts.destroy', $b->id))->assertSessionHas('success');
        $this->assertDatabaseMissing('bank_accounts', ['id' => $b->id]);
    }

    public function test_rekening_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $acc = $this->in($b, fn () => app(AccountService::class)->create(['kode' => 'RHS-K', 'nama' => 'Kas Rahasia B', 'tipe' => 'asset', 'sub_tipe' => 'cash_bank'], $other));
        $bb = $this->in($b, fn () => app(BankAccountService::class)->create(['account_id' => $acc->id, 'nama_bank' => 'Bank Rahasia'], $other));

        $this->as($this->owner, $a)->get(route('web.cashbank.accounts.index'))->assertDontSee('Bank Rahasia');
        $this->as($this->owner, $a)->get(route('web.cashbank.accounts.edit', $bb->id))->assertNotFound();
        $this->as($this->owner, $a)->delete(route('web.cashbank.accounts.destroy', $bb->id))->assertNotFound();
        $this->assertDatabaseHas('bank_accounts', ['id' => $bb->id]);
    }

    public function test_menu_menampilkan_rekening_kas_bank(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Rekening Kas/Bank');
    }
}
