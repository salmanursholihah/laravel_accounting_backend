<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Analisa AI (/panel/laporan/analisa-ai). Panggilan ke penyedia AI dipalsukan (Http::fake). Memerlukan MySQL asli. Jalankan: php artisan test --filter=AiAnalysisWebTest */
class AiAnalysisWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    private const KUNCI = 'sk-ant-uji-rahasia-1234';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function aktifkan($c, bool $kirimNama = false): void
    {
        $this->as($this->owner, $c)->put(route('web.reports.ai.config'), [
            'api_key' => self::KUNCI, 'model' => 'claude-sonnet-5-5', 'status' => 'aktif', 'kirim_nama' => $kirimNama ? '1' : '0',
        ])->assertRedirect(route('web.reports.ai.index'));
    }

    private function jawabanPalsu(string $teks = 'Penjualan bulan ini naik.'): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => $teks]]], 200)]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/laporan/analisa-ai')->assertRedirect(route('web.login'));
    }

    public function test_simpan_pengaturan_mengenkripsi_kunci_dan_tidak_menampilkannya_utuh(): void
    {
        $c = $this->company();
        $this->aktifkan($c);

        $this->assertDatabaseHas('ai_configs', ['company_id' => $c->id, 'status' => 'aktif', 'model' => 'claude-sonnet-5-5']);
        $tersimpan = (string) DB::table('ai_configs')->where('company_id', $c->id)->value('api_key_terenkripsi');
        $this->assertNotSame('', $tersimpan);
        $this->assertStringNotContainsString(self::KUNCI, $tersimpan);
        $this->as($this->owner, $c)->get(route('web.reports.ai.index'))->assertOk()->assertSee('1234')->assertDontSee(self::KUNCI);
    }

    public function test_aktif_tanpa_kunci_ditolak_dan_model_tidak_valid_ditolak(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->put(route('web.reports.ai.config'), ['model' => 'claude-sonnet-5-5', 'status' => 'aktif'])->assertSessionHasErrors('form');
        $this->as($this->owner, $c)->put(route('web.reports.ai.config'), ['api_key' => 'k', 'model' => 'model salah!', 'status' => 'aktif'])->assertSessionHasErrors('model');
        $this->assertDatabaseCount('ai_configs', 0);
    }

    public function test_tanya_mengirim_ringkasan_dan_menyimpan_jawaban(): void
    {
        $this->jawabanPalsu('Penjualan bulan ini naik 10 persen.');
        $c = $this->company();
        $this->aktifkan($c);

        $this->as($this->owner, $c)->post(route('web.reports.ai.ask'), ['pertanyaan' => 'Bagaimana penjualan bulan ini?'])
            ->assertRedirect(route('web.reports.ai.index'))->assertSessionHas('success');

        Http::assertSent(fn (Request $r) => $r->hasHeader('x-api-key', self::KUNCI)
            && $r['model'] === 'claude-sonnet-5-5'
            && str_contains($r['messages'][0]['content'], 'Data usaha')
            && str_contains($r['messages'][0]['content'], 'Bagaimana penjualan bulan ini?'));
        $this->assertDatabaseHas('ai_queries', ['company_id' => $c->id, 'status' => 'berhasil', 'pertanyaan' => 'Bagaimana penjualan bulan ini?']);
        $this->as($this->owner, $c)->get(route('web.reports.ai.index'))->assertOk()->assertSee('Penjualan bulan ini naik 10 persen.');
    }

    public function test_nama_pelanggan_dianonimkan_kecuali_diizinkan(): void
    {
        $this->jawabanPalsu();
        $c = $this->company();
        $k = (int) DB::table('contacts')->insertGetId([
            'company_id' => $c->id, 'kode' => 'C-1', 'nama' => 'PT Rahasia Abadi', 'is_pelanggan' => 1, 'is_aktif' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('sales_invoices')->insert([
            'public_id' => (string) Str::ulid(), 'company_id' => $c->id, 'nomor' => 'SI-1', 'tanggal' => now('Asia/Jakarta')->toDateString(), 'status' => 'posted', 'contact_id' => $k,
            'dpp' => '5000000', 'total_pajak' => '550000', 'total' => '5550000', 'sisa_tagihan' => '5550000', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->aktifkan($c, false);

        $this->as($this->owner, $c)->post(route('web.reports.ai.ask'), ['pertanyaan' => 'Siapa pelanggan terbesar?'])->assertSessionHas('success');
        Http::assertSent(fn (Request $r) => ! str_contains($r['messages'][0]['content'], 'Rahasia Abadi') && str_contains($r['messages'][0]['content'], 'Pelanggan A'));

        $this->aktifkan($c, true);
        $this->as($this->owner, $c)->post(route('web.reports.ai.ask'), ['pertanyaan' => 'Siapa pelanggan terbesar?'])->assertSessionHas('success');
        Http::assertSent(fn (Request $r) => str_contains($r['messages'][0]['content'], 'PT Rahasia Abadi'));
    }

    public function test_galat_penyedia_dicatat_sebagai_gagal(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'invalid x-api-key']], 401)]);
        $c = $this->company();
        $this->aktifkan($c);

        $this->as($this->owner, $c)->post(route('web.reports.ai.ask'), ['pertanyaan' => 'Bagaimana kas saya?'])
            ->assertRedirect(route('web.reports.ai.index'))->assertSessionHas('error');
        $this->assertDatabaseHas('ai_queries', ['company_id' => $c->id, 'status' => 'gagal']);
        $this->assertStringContainsString('401', (string) DB::table('ai_queries')->where('company_id', $c->id)->value('galat'));
    }

    public function test_tanya_saat_nonaktif_atau_pertanyaan_pendek_ditolak(): void
    {
        Http::fake();
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.reports.ai.ask'), ['pertanyaan' => 'Bagaimana kas saya?'])->assertSessionHasErrors('form');
        $this->as($this->owner, $c)->post(route('web.reports.ai.ask'), ['pertanyaan' => 'ab'])->assertSessionHasErrors('pertanyaan');
        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_queries', 0);
    }

    public function test_riwayat_tidak_bocor_antar_perusahaan(): void
    {
        $this->jawabanPalsu();
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        DB::table('ai_queries')->insert(['company_id' => $b->id, 'user_id' => $other->id, 'pertanyaan' => 'PERTANYAAN-RAHASIA-B', 'jawaban' => 'x', 'status' => 'berhasil', 'created_at' => now()]);

        $this->as($this->owner, $a)->get(route('web.reports.ai.index'))->assertOk()->assertDontSee('PERTANYAAN-RAHASIA-B');
    }

    public function test_hak_akses_akuntan_boleh_tanya_admin_hanya_lihat_kasir_ditolak(): void
    {
        $this->jawabanPalsu();
        $c = $this->company();
        $this->aktifkan($c);
        $akuntan = $this->anggota($c, 'Akuntan');
        $admin = $this->anggota($c, 'Admin');
        $kasir = $this->anggota($c, 'Kasir');

        $this->as($akuntan, $c)->post(route('web.reports.ai.ask'), ['pertanyaan' => 'Bagaimana piutang saya?'])->assertSessionHas('success');
        $this->as($admin, $c)->get(route('web.reports.ai.index'))->assertOk();
        $this->as($admin, $c)->post(route('web.reports.ai.ask'), ['pertanyaan' => 'Bagaimana piutang saya?'])->assertForbidden();
        $this->as($admin, $c)->put(route('web.reports.ai.config'), ['model' => 'x', 'status' => 'nonaktif'])->assertForbidden();
        $this->as($kasir, $c)->get(route('web.reports.ai.index'))->assertForbidden();
    }

    public function test_menu_menampilkan_analisa_ai(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Analisa AI');
    }
}
