<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Plans\FeatureFlags;
use App\Services\Platform\Templates\TemplateRepository;
use App\Services\SuperAdmin\SubscriptionAdminService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-2 Menu 5 (feature flag) dan Menu 6 (template bawaan). */
class SuperAdminFlagTemplateTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    private function paket($c, string $kode): void
    {
        app(SubscriptionAdminService::class)->assign(User::query()->where('email', 'sa9@platform.test')->first() ?? $this->makeAdmin('sa9@platform.test'), $c, (int) DB::table('platform_plans')->where('kode', $kode)->value('id'), 'active', null, null, 'Pasang paket uji');
    }

    public function test_flag_mengikuti_paket_legacy_dan_override(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $f = app(FeatureFlags::class);

        $this->assertTrue($f->enabled($c->id, 'smartlink_e_commerce'), 'legacy: semua aktif');
        $this->assertTrue($f->enabled($c->id, 'kode_tidak_dikelola'), 'kode tanpa flag tidak dibatasi');

        $this->paket($c, 'free');
        $this->assertFalse($f->enabled($c->id, 'smartlink_e_commerce'));
        $this->assertSame('Tidak termasuk paket', $f->disabledLabel('smartlink_e_commerce'));
        $this->assertSame('Segera', $f->disabledLabel('smartlink_e_banking'));

        $this->asAdmin($a)->post(route('sa.companies.override', $c->public_id), ['flag' => 'smartlink_e_commerce', 'nilai' => 'aktif'])->assertSessionHasErrors('alasan');
        $this->assertFalse($f->enabled($c->id, 'smartlink_e_commerce'));

        $this->asAdmin($a)->post(route('sa.companies.override', $c->public_id), ['flag' => 'smartlink_e_commerce', 'nilai' => 'aktif', 'alasan' => 'Janji promo'])->assertSessionHas('success');
        $this->assertTrue($f->enabled($c->id, 'smartlink_e_commerce'));
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'flag.company_override', 'target_id' => $c->id, 'alasan' => 'Janji promo']);

        $this->asAdmin($a)->post(route('sa.companies.override', $c->public_id), ['flag' => 'smartlink_e_commerce', 'nilai' => 'ikuti_paket', 'alasan' => 'Promo selesai'])->assertSessionHas('success');
        $this->assertFalse($f->enabled($c->id, 'smartlink_e_commerce'));

        $this->paket($c, 'pro');
        $this->assertTrue($f->enabled($c->id, 'smartlink_e_commerce'));
        $this->asAdmin($a)->post(route('sa.companies.override', $c->public_id), ['flag' => 'smartlink_e_commerce', 'nilai' => 'nonaktif', 'alasan' => 'Disalahgunakan'])->assertSessionHas('success');
        $this->assertFalse($f->enabled($c->id, 'smartlink_e_commerce'));
    }

    public function test_flag_mengikuti_konteks_perusahaan_aktif(): void
    {
        $c = $this->company();
        $this->paket($c, 'free');
        $f = app(FeatureFlags::class);
        $this->assertFalse($this->in($c, fn () => $f->enabledForCurrent('analisa_ai')));
        $this->assertTrue($f->enabledForCurrent('analisa_ai'), 'tanpa konteks perusahaan tidak dibatasi (pemeriksaan hak yang menolak)');
    }

    public function test_ubah_label_rilis_flag_wajib_alasan(): void
    {
        [$a] = $this->duaAdmin();
        $u = route('sa.flags.update', 'smartlink_e_banking');
        $this->asAdmin($a)->put($u, ['nama' => 'SmartLink e-Banking', 'status_rilis' => 'tersedia'])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->put($u, ['nama' => 'SmartLink e-Banking', 'status_rilis' => 'tersedia', 'alasan' => 'Sudah dirilis'])->assertSessionHas('success');
        $this->assertSame('tersedia', DB::table('platform_feature_flags')->where('kode', 'smartlink_e_banking')->value('status_rilis'));
        $this->asAdmin($a)->get(route('sa.flags.index'))->assertOk()->assertSee('SmartLink e-Banking');
    }

    public function test_template_tanpa_override_memakai_config(): void
    {
        $this->assertSame(config('coa.accounts'), TemplateRepository::cfg('coa.accounts'));
        $this->assertSame(config('numbering.types.sales_invoice.prefix'), TemplateRepository::cfg('numbering.types.sales_invoice.prefix'));
        $this->assertSame(config('tax_defaults.payment_terms'), TemplateRepository::cfg('tax_defaults.payment_terms'));
        $this->assertSame(config('tax_defaults.seed_on_company_created'), TemplateRepository::cfg('tax_defaults.seed_on_company_created'));
    }

    public function test_editor_bawaan_disimpan_tanpa_diubah_lolos_validasi_dan_hasilnya_sama_dengan_config(): void
    {
        [$a] = $this->duaAdmin();
        foreach (TemplateRepository::KEYS as $k) {
            $json = json_encode(TemplateRepository::editable($k));
            $this->asAdmin($a)->put(route('sa.templates.update', $k), ['data' => $json, 'alasan' => 'Simpan apa adanya'])->assertSessionHas('success');
        }
        $this->assertEquals(config('coa.accounts'), TemplateRepository::cfg('coa.accounts'));
        $this->assertEquals(config('numbering.default_format'), TemplateRepository::cfg('numbering.default_format'));
        $this->assertEquals(config('tax_defaults.tax_codes'), TemplateRepository::cfg('tax_defaults.tax_codes'));
    }

    public function test_ubah_bagan_akun_berlaku_untuk_perusahaan_baru_dan_tidak_untuk_lama(): void
    {
        [$a] = $this->duaAdmin();
        $lama = $this->company();

        $d = TemplateRepository::editable('coa');
        foreach ($d['accounts'] as &$row) {
            if ($row['kode'] === '1-1110') {
                $row['nama'] = 'Kas Besar Kustom';
            }
        }
        unset($row);
        $this->asAdmin($a)->put(route('sa.templates.update', 'coa'), ['data' => json_encode($d), 'alasan' => 'Ganti nama kas'])->assertSessionHas('success');
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'template.update', 'target_label' => 'coa', 'alasan' => 'Ganti nama kas']);
        $this->assertSame(1, (int) DB::table('platform_templates')->where('kunci', 'coa')->value('versi'));

        $baru = $this->company();
        $nama = fn ($c) => DB::table('accounts')->where('company_id', $c->id)->where('kode', '1-1110')->value('nama');
        $this->assertSame('Kas Besar Kustom', $nama($baru));
        $this->assertSame('Kas', $nama($lama));
    }

    public function test_bagan_akun_ditolak_bila_akun_sistem_hilang_atau_induk_salah(): void
    {
        [$a] = $this->duaAdmin();
        $d = TemplateRepository::editable('coa');
        $tanpa = array_values(array_filter($d['accounts'], fn ($r) => ($r['key'] ?? null) !== 'piutang_usaha'));
        $this->asAdmin($a)->put(route('sa.templates.update', 'coa'), ['data' => json_encode(['accounts' => $tanpa]), 'alasan' => 'Hapus piutang'])->assertSessionHasErrors('form');

        $salahInduk = $d['accounts'];
        foreach ($salahInduk as &$r) {
            if ($r['kode'] === '1-1110') {
                $r['induk'] = '4-0000'; // induk bertipe revenue
            }
        }
        unset($r);
        $this->asAdmin($a)->put(route('sa.templates.update', 'coa'), ['data' => json_encode(['accounts' => $salahInduk]), 'alasan' => 'Induk salah'])->assertSessionHasErrors('form');

        $this->asAdmin($a)->put(route('sa.templates.update', 'coa'), ['data' => '{bukan json', 'alasan' => 'Rusak'])->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('platform_templates', ['kunci' => 'coa']);
    }

    public function test_pajak_dan_penomoran_divalidasi_dan_berlaku(): void
    {
        [$a] = $this->duaAdmin();
        $tax = TemplateRepository::editable('tax_defaults');
        $buruk = $tax;
        $buruk['tax_codes'][0]['versi'][0]['tarif'] = '2';
        $this->asAdmin($a)->put(route('sa.templates.update', 'tax_defaults'), ['data' => json_encode($buruk), 'alasan' => 'Tarif keliru'])->assertSessionHasErrors('form');

        $num = TemplateRepository::editable('numbering');
        $num['prefixes']['sales_invoice'] = 'fj-1'; // huruf kecil ditolak
        $this->asAdmin($a)->put(route('sa.templates.update', 'numbering'), ['data' => json_encode($num), 'alasan' => 'Prefix keliru'])->assertSessionHasErrors('form');
        $num['prefixes']['sales_invoice'] = 'FJ';
        $this->asAdmin($a)->put(route('sa.templates.update', 'numbering'), ['data' => json_encode($num), 'alasan' => 'Prefix faktur FJ'])->assertSessionHas('success');
        $this->assertSame('FJ', TemplateRepository::cfg('numbering.types.sales_invoice.prefix'));

        $c = $this->company();
        $this->assertSame('FJ', DB::table('number_sequences')->where('company_id', $c->id)->where('doc_type', 'sales_invoice')->value('prefix'));
    }

    public function test_kembalikan_ke_bawaan_config_dan_riwayat(): void
    {
        [$a] = $this->duaAdmin();
        $num = TemplateRepository::editable('numbering');
        $num['prefixes']['sales_invoice'] = 'FJ';
        $this->asAdmin($a)->put(route('sa.templates.update', 'numbering'), ['data' => json_encode($num), 'alasan' => 'Prefix faktur FJ'])->assertSessionHas('success');

        $this->asAdmin($a)->post(route('sa.templates.reset', 'numbering'), [])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.templates.reset', 'numbering'), ['alasan' => 'Kembali ke bawaan'])->assertSessionHas('success');
        $this->assertSame(config('numbering.types.sales_invoice.prefix'), TemplateRepository::cfg('numbering.types.sales_invoice.prefix'));
        $this->assertSame(2, DB::table('platform_template_revisions')->where('kunci', 'numbering')->count());
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'template.reset', 'target_label' => 'numbering']);
        $this->asAdmin($a)->post(route('sa.templates.reset', 'numbering'), ['alasan' => 'Sekali lagi'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->get(route('sa.templates.show', 'numbering'))->assertOk()->assertSee('kembali ke bawaan');
    }
}
