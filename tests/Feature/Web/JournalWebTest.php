<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Company;
use App\Models\Journal;
use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel Web Jurnal Umum (/panel/buku-besar/jurnal-umum). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=JournalWebTest
 */
class JournalWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Jurnal ' . uniqid(), 'is_pkp' => false, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    private function acc(string $kode): int
    {
        return (int) app(CurrentCompany::class)->runAs($this->co, fn () => Account::query()->where('kode', $kode)->value('id'));
    }

    private function payload(string $debit = '1000000', string $kredit = '1000000'): array
    {
        return [
            'tanggal' => '2026-11-17', 'memo' => 'Penyesuaian',
            'lines' => [
                ['account_id' => $this->acc('1-1110'), 'debit' => $debit, 'kredit' => '', 'memo' => '', 'contact_id' => ''],
                ['account_id' => $this->acc('7-2000'), 'debit' => '', 'kredit' => $kredit, 'memo' => '', 'contact_id' => ''],
                ['account_id' => '', 'debit' => '', 'kredit' => '', 'memo' => '', 'contact_id' => ''], // baris kosong dibuang
            ],
        ];
    }

    private function firstJournal(): Journal
    {
        return app(CurrentCompany::class)->runAs($this->co, fn () => Journal::query()->where('tipe', 'general')->orderByDesc('id')->firstOrFail());
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/buku-besar/jurnal-umum')->assertRedirect(route('web.login'));
    }

    public function test_daftar_dan_form_tampil(): void
    {
        $this->web()->get('/panel/buku-besar/jurnal-umum')->assertOk();
        $this->web()->get('/panel/buku-besar/jurnal-umum/baru')->assertOk()->assertSee('data-lines', false)->assertSee('Debit');
    }

    public function test_jurnal_seimbang_langsung_diposting(): void
    {
        $this->web()->post('/panel/buku-besar/jurnal-umum', $this->payload())->assertSessionHasNoErrors();

        $j = $this->firstJournal();
        $this->assertNotNull($j->nomor);
        $this->web()->get("/panel/buku-besar/jurnal-umum/{$j->id}")->assertOk()->assertSee($j->nomor);
        $this->web()->get('/panel/buku-besar/jurnal-umum')->assertOk()->assertSee($j->nomor);
    }

    public function test_jurnal_tidak_seimbang_ditolak_dengan_pesan_formulir(): void
    {
        $this->web()->post('/panel/buku-besar/jurnal-umum', $this->payload('1000000', '900000'))->assertSessionHasErrors('form');
        $this->assertSame(0, app(CurrentCompany::class)->runAs($this->co, fn () => Journal::query()->count()));
    }

    public function test_kurang_dari_dua_baris_ditolak(): void
    {
        $p = $this->payload();
        $p['lines'] = [$p['lines'][0]];

        $this->web()->post('/panel/buku-besar/jurnal-umum', $p)->assertSessionHasErrors('lines');
    }

    public function test_void_wajib_alasan_lalu_membuat_jurnal_pembalik(): void
    {
        $this->web()->post('/panel/buku-besar/jurnal-umum', $this->payload());
        $j = $this->firstJournal();

        $this->web()->post("/panel/buku-besar/jurnal-umum/{$j->id}/void", ['alasan' => ''])->assertSessionHasErrors('alasan');

        $this->web()->post("/panel/buku-besar/jurnal-umum/{$j->id}/void", ['alasan' => 'Salah akun'])->assertSessionHas('success');
        $this->assertSame(1, app(CurrentCompany::class)->runAs($this->co, fn () => Journal::query()->where('reversed_of_id', $j->id)->count()));
        $this->web()->get("/panel/buku-besar/jurnal-umum/{$j->id}")->assertOk()->assertSee('Void');
    }
}
