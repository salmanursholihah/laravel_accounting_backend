<?php

namespace Tests\Feature\Web;

use App\Services\Accounting\DocumentLinks\DocumentDetailService;
use App\Support\Web\Navigation;
use Tests\TestCase;

/**
 * Batch 1-2. Tes ringan yang tidak butuh data transaksi: menu Log Aktivitas, label Segera, dan kontrak layanan detail dokumen.
 * Tes alur lengkap (banner, tab, void ber-penghalang) ada di langkah uji manual README.
 */
class DocumentDetailWebTest extends TestCase
{
    public function test_navigation_punya_daftar_segera_dan_log_aktivitas_terdaftar(): void
    {
        $this->assertContains('SmartLink e-Banking', Navigation::SEGERA);
        $this->assertContains('Analisa AI', Navigation::SEGERA);
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('web.reports.activity-log'));
        $this->assertSame([], config('kasira.segera_aktif'));
    }

    public function test_layanan_detail_dokumen_menyediakan_method_yang_dipakai_view(): void
    {
        foreach (['detail', 'blockers', 'journals', 'related', 'payments', 'history', 'urlFor'] as $m) {
            $this->assertTrue(method_exists(DocumentDetailService::class, $m), "method {$m} hilang");
        }
    }

    public function test_view_batch2_dapat_dikompilasi(): void
    {
        foreach (['_doc_banner', '_doc_tabs', '_doc_panes', '_void_dialog'] as $v) {
            $this->assertTrue(view()->exists("pages.partials.{$v}"), "view {$v} hilang");
        }
        $this->assertTrue(view()->exists('pages.trade.documents.show'));
    }
}
