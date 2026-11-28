<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Company;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts\AccountService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel Web Akun Perkiraan (/panel/buku-besar/akun). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=AccountWebTest
 */
class AccountWebTest extends TestCase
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
            'nama' => 'PT Akun ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01',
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

    /** Buat akun langsung lewat service (di dalam perusahaan $c). */
    private function makeAccount(Company $c, array $o = []): Account
    {
        return $this->in($c, fn () => app(AccountService::class)->create($o + ['kode' => 'T-' . uniqid(), 'nama' => 'Akun Uji', 'tipe' => 'expense'], $this->owner));
    }

    private function payload(array $o = []): array
    {
        return $o + ['kode' => 'T-9001', 'nama' => 'Beban Uji', 'tipe' => 'expense', 'is_header' => 0];
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/buku-besar/akun')->assertRedirect(route('web.login'));
    }

    public function test_tambah_akun_lalu_tampil_di_daftar(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.ledger.accounts.store'), $this->payload())
            ->assertRedirect(route('web.ledger.accounts.index'))->assertSessionHas('success');

        $a = $this->in($c, fn () => Account::query()->where('kode', 'T-9001')->first());
        $this->assertSame('debit', $a->saldo_normal);   // otomatis menurut tipe
        $this->as($this->owner, $c)->get(route('web.ledger.accounts.index'))->assertOk()->assertSee('T-9001')->assertSee('Beban Uji');
    }

    public function test_validasi_wajib_isi_dan_format_kode(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.ledger.accounts.store'), ['kode' => 'a b', 'tipe' => 'ngawur'])
            ->assertSessionHasErrors(['kode', 'nama', 'tipe']);
    }

    public function test_kode_ganda_ditolak_dengan_pesan_service(): void
    {
        $c = $this->company();
        $this->makeAccount($c, ['kode' => 'T-DUP']);

        $this->as($this->owner, $c)->post(route('web.ledger.accounts.store'), $this->payload(['kode' => 'T-DUP']))
            ->assertSessionHasErrors('form');
        $this->assertSame(1, $this->in($c, fn () => Account::query()->where('kode', 'T-DUP')->count()));
    }

    public function test_anak_harus_bertipe_sama_dengan_induk_dan_induk_harus_header(): void
    {
        $c = $this->company();
        $induk = $this->makeAccount($c, ['kode' => 'T-IND', 'tipe' => 'expense', 'is_header' => true]);
        $biasa = $this->makeAccount($c, ['kode' => 'T-BIA', 'tipe' => 'expense']);

        $this->as($this->owner, $c)->post(route('web.ledger.accounts.store'), $this->payload(['kode' => 'T-A1', 'tipe' => 'asset', 'parent_id' => $induk->id]))
            ->assertSessionHasErrors('form');
        $this->as($this->owner, $c)->post(route('web.ledger.accounts.store'), $this->payload(['kode' => 'T-A2', 'parent_id' => $biasa->id]))
            ->assertSessionHasErrors('form');
        $this->as($this->owner, $c)->post(route('web.ledger.accounts.store'), $this->payload(['kode' => 'T-A3', 'parent_id' => $induk->id]))
            ->assertRedirect(route('web.ledger.accounts.index'));
        $this->assertDatabaseHas('accounts', ['kode' => 'T-A3', 'parent_id' => $induk->id]);
    }

    public function test_ubah_nama_dan_nonaktifkan(): void
    {
        $c = $this->company();
        $a = $this->makeAccount($c, ['kode' => 'T-UBH']);

        $this->as($this->owner, $c)->put(route('web.ledger.accounts.update', $a->id), $this->payload(['kode' => 'T-UBH', 'nama' => 'Nama Baru', 'is_aktif' => 0]))
            ->assertRedirect(route('web.ledger.accounts.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('accounts', ['id' => $a->id, 'nama' => 'Nama Baru', 'is_aktif' => 0]);
    }

    public function test_hapus_akun_biasa_berhasil_tetapi_induk_yang_punya_anak_ditolak(): void
    {
        $c = $this->company();
        $induk = $this->makeAccount($c, ['kode' => 'T-P', 'is_header' => true]);
        $anak = $this->makeAccount($c, ['kode' => 'T-C', 'parent_id' => $induk->id]);

        $this->as($this->owner, $c)->delete(route('web.ledger.accounts.destroy', $induk->id))->assertSessionHas('error');
        $this->assertDatabaseHas('accounts', ['id' => $induk->id]);

        $this->as($this->owner, $c)->delete(route('web.ledger.accounts.destroy', $anak->id))->assertSessionHas('success');
        $this->assertDatabaseMissing('accounts', ['id' => $anak->id]);
    }

    public function test_akun_sistem_tidak_bisa_dihapus(): void
    {
        $c = $this->company();
        $id = DB::table('system_accounts')->where('company_id', $c->id)->value('account_id');
        if (! $id) {
            $this->markTestSkipped('Perusahaan uji tidak punya akun sistem terpetakan.');
        }

        $this->as($this->owner, $c)->delete(route('web.ledger.accounts.destroy', $id))->assertSessionHas('error');
        $this->assertDatabaseHas('accounts', ['id' => $id]);
    }

    public function test_filter_cari_menampilkan_hanya_yang_cocok(): void
    {
        $c = $this->company();
        $this->makeAccount($c, ['kode' => 'T-CARI1', 'nama' => 'Zebra Unik']);
        $this->makeAccount($c, ['kode' => 'T-CARI2', 'nama' => 'Kuda Lain']);

        $this->as($this->owner, $c)->get(route('web.ledger.accounts.index', ['q' => 'zebra']))
            ->assertOk()->assertSee('T-CARI1')->assertDontSee('T-CARI2');
    }

    public function test_akun_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $ab = $this->in($b, fn () => app(AccountService::class)->create(['kode' => 'RHS-B', 'nama' => 'Rahasia B', 'tipe' => 'expense'], $other));

        $this->as($this->owner, $a)->get(route('web.ledger.accounts.index'))->assertDontSee('RHS-B');
        $this->as($this->owner, $a)->get(route('web.ledger.accounts.edit', $ab->id))->assertNotFound();
        $this->as($this->owner, $a)->delete(route('web.ledger.accounts.destroy', $ab->id))->assertNotFound();
        $this->assertDatabaseHas('accounts', ['id' => $ab->id]);
    }

    public function test_menu_menampilkan_akun_perkiraan(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Akun Perkiraan');
    }
}
