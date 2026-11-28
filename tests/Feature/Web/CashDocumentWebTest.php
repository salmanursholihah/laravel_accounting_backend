<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankTransfer;
use App\Models\CashReceipt;
use App\Models\Company;
use App\Models\Expense;
use App\Models\User;
use App\Services\CashBank\BankAccounts\BankAccountService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel Web dokumen Kas & Bank: Penerimaan, Pembayaran, Pencatatan Beban, Transfer Bank (/panel/kas-bank/*, /panel/buku-besar/beban).
 * Memerlukan MySQL asli. Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=CashDocumentWebTest
 */
class CashDocumentWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private BankAccount $kas;
    private BankAccount $bca;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Dokumen ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
        $akunKas = $this->acc('1-1110');
        $akunBca = $this->acc('1-1120');
        $this->kas = $this->in(fn () => app(BankAccountService::class)->create(['account_id' => $akunKas, 'nama_bank' => 'Kas Kecil', 'is_kas' => true], $this->owner));
        $this->bca = $this->in(fn () => app(BankAccountService::class)->create(['account_id' => $akunBca, 'nama_bank' => 'BCA', 'no_rekening' => '123'], $this->owner));
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentCompany::class)->runAs($this->co, $fn);
    }

    /** Muat ulang model di dalam konteks perusahaan (model ber-scope perusahaan). */
    private function reload(\Illuminate\Database\Eloquent\Model $m): \Illuminate\Database\Eloquent\Model
    {
        return $this->in(fn () => $m->newQuery()->findOrFail($m->getKey()));
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    private function acc(string $kode): int
    {
        return (int) $this->in(fn () => Account::query()->where('kode', $kode)->value('id'));
    }

    private function receiptPayload(array $over = []): array
    {
        return $over + [
            'tanggal' => '2026-11-17', 'rekening_id' => $this->bca->id, 'memo' => 'Setoran',
            'lines' => [
                ['account_id' => $this->acc('7-2000'), 'deskripsi' => 'Pendapatan lain', 'nominal' => '5000000', 'tax_code_id' => ''],
                ['account_id' => '', 'deskripsi' => '', 'nominal' => '', 'tax_code_id' => ''], // baris kosong harus dibuang
            ],
        ];
    }

    private function storeReceipt(array $over = []): CashReceipt
    {
        $this->web()->post('/panel/kas-bank/penerimaan', $this->receiptPayload($over))->assertSessionHasNoErrors();

        return $this->in(fn () => CashReceipt::query()->orderByDesc('id')->firstOrFail());
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/kas-bank/penerimaan')->assertRedirect(route('web.login'));
    }

    public function test_halaman_daftar_dan_form_tampil_dengan_komponen_baris(): void
    {
        foreach (['/panel/kas-bank/penerimaan', '/panel/kas-bank/pembayaran', '/panel/buku-besar/beban', '/panel/kas-bank/transfer'] as $url) {
            $this->web()->get($url)->assertOk();
            $this->web()->get("{$url}/baru")->assertOk();
        }
        $this->web()->get('/panel/kas-bank/penerimaan/baru')->assertSee('data-lines', false)->assertSee('Setor ke rekening');
        $this->web()->get('/panel/kas-bank/transfer/baru')->assertDontSee('data-lines', false);
    }

    public function test_penerimaan_disimpan_sebagai_draft_lalu_diposting(): void
    {
        $r = $this->storeReceipt();

        $this->assertSame('draft', $r->status);
        $this->assertSame('5000000.0000', (string) $r->total);
        $this->assertSame(1, $this->in(fn () => DB::table('cash_receipts_lines')->where('cash_receipt_id', $r->id)->count()));

        $this->web()->post("/panel/kas-bank/penerimaan/{$r->id}/posting")->assertRedirect("/panel/kas-bank/penerimaan/{$r->id}");

        $r = $this->reload($r);
        $this->assertSame('posted', $r->status);
        $this->assertNotNull($r->nomor);
        $this->assertNotNull($r->journal_id);
        $this->web()->get("/panel/kas-bank/penerimaan/{$r->id}")->assertOk()->assertSee($r->nomor);
    }

    public function test_akun_baris_sama_dengan_akun_rekening_ditolak_dengan_pesan_formulir(): void
    {
        $payload = $this->receiptPayload();
        $payload['lines'][0]['account_id'] = $this->acc('1-1120');

        $this->web()->post('/panel/kas-bank/penerimaan', $payload)->assertSessionHasErrors('form');
        $this->assertSame(0, $this->in(fn () => CashReceipt::query()->count()));
    }

    public function test_tanpa_satu_pun_baris_terisi_ditolak(): void
    {
        $payload = $this->receiptPayload(['lines' => [['account_id' => '', 'nominal' => '']]]);

        $this->web()->post('/panel/kas-bank/penerimaan', $payload)->assertSessionHasErrors('lines');
    }

    public function test_draft_bisa_diubah_dan_dihapus_tetapi_posted_tidak(): void
    {
        $r = $this->storeReceipt();

        $this->web()->get("/panel/kas-bank/penerimaan/{$r->id}/ubah")->assertOk();
        $payload = $this->receiptPayload(['version' => $r->version]);
        $payload['lines'][0]['nominal'] = '7500000';
        $this->web()->put("/panel/kas-bank/penerimaan/{$r->id}", $payload)->assertSessionHasNoErrors();
        $this->assertSame('7500000.0000', (string) $this->reload($r)->total);

        $this->web()->delete("/panel/kas-bank/penerimaan/{$r->id}")->assertRedirect('/panel/kas-bank/penerimaan');
        $this->assertNull(CashReceipt::withoutGlobalScopes()->find($r->id));

        $posted = $this->storeReceipt();
        $this->web()->post("/panel/kas-bank/penerimaan/{$posted->id}/posting");
        $this->web()->delete("/panel/kas-bank/penerimaan/{$posted->id}")->assertSessionHas('error');
        $this->assertNotNull(CashReceipt::withoutGlobalScopes()->find($posted->id));
        $this->web()->get("/panel/kas-bank/penerimaan/{$posted->id}/ubah")->assertRedirect("/panel/kas-bank/penerimaan/{$posted->id}");
    }

    public function test_void_wajib_alasan_dan_membatalkan_dokumen_terposting(): void
    {
        $r = $this->storeReceipt();
        $this->web()->post("/panel/kas-bank/penerimaan/{$r->id}/posting");

        $this->web()->post("/panel/kas-bank/penerimaan/{$r->id}/void", ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->assertSame('posted', $this->reload($r)->status);

        $this->web()->post("/panel/kas-bank/penerimaan/{$r->id}/void", ['alasan' => 'Salah input'])->assertSessionHas('success');
        $this->assertSame('void', $this->reload($r)->status);
    }

    public function test_pembayaran_dibuat_dan_diposting(): void
    {
        $this->web()->post('/panel/kas-bank/pembayaran', [
            'tanggal' => '2026-11-17', 'rekening_id' => $this->bca->id,
            'lines' => [['account_id' => $this->acc('6-2000'), 'nominal' => '2000000', 'tax_code_id' => '']],
        ])->assertSessionHasNoErrors();

        $id = (int) DB::table('cash_payments')->value('id');
        $this->web()->post("/panel/kas-bank/pembayaran/{$id}/posting")->assertSessionHas('success');
        $this->assertSame('posted', DB::table('cash_payments')->where('id', $id)->value('status'));
    }

    public function test_beban_utang_wajib_kontak_dan_beban_kas_wajib_rekening(): void
    {
        $line = [['account_id' => $this->acc('6-2000'), 'nominal' => '300000', 'tax_code_id' => '']];

        $this->web()->post('/panel/buku-besar/beban', ['tanggal' => '2026-11-17', 'jenis_pembayaran' => 'utang', 'lines' => $line])
            ->assertSessionHasErrors('form');
        $this->web()->post('/panel/buku-besar/beban', ['tanggal' => '2026-11-17', 'jenis_pembayaran' => 'kas_bank', 'lines' => $line])
            ->assertSessionHasErrors('form');

        $this->web()->post('/panel/buku-besar/beban', ['tanggal' => '2026-11-17', 'jenis_pembayaran' => 'kas_bank', 'rekening_id' => $this->kas->id, 'lines' => $line])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $this->in(fn () => Expense::query()->count()));
    }

    public function test_transfer_bank_dibuat_diposting_dan_rekening_sama_ditolak(): void
    {
        $this->web()->post('/panel/kas-bank/transfer', [
            'tanggal' => '2026-11-17', 'rekening_asal_id' => $this->bca->id, 'rekening_tujuan_id' => $this->bca->id, 'nominal' => '1000000',
        ])->assertSessionHasErrors('rekening_tujuan_id');

        $this->web()->post('/panel/kas-bank/transfer', [
            'tanggal' => '2026-11-17', 'rekening_asal_id' => $this->bca->id, 'rekening_tujuan_id' => $this->kas->id, 'nominal' => '1000000', 'biaya_admin' => '2500',
        ])->assertSessionHasNoErrors();

        $t = $this->in(fn () => BankTransfer::query()->firstOrFail());
        $this->assertSame('draft', $t->status);
        $this->web()->post("/panel/kas-bank/transfer/{$t->id}/posting")->assertSessionHas('success');
        $this->assertSame('posted', $this->reload($t)->status);
    }

    public function test_dokumen_perusahaan_lain_tidak_bisa_dibuka(): void
    {
        $r = $this->storeReceipt();
        $other = User::factory()->create()->fresh();
        $c2 = app(CreateCompany::class)->handle($other, ['nama' => 'PT Lain ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01']);

        $this->actingAs($other, 'web')->withSession(['active_company' => $c2->public_id])
            ->get("/panel/kas-bank/penerimaan/{$r->id}")->assertNotFound();
    }
}
