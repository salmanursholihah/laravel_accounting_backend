<?php

namespace Tests\Unit;

use App\Support\Web\Navigation;
use App\Support\Web\TradeDocScreens;
use PHPUnit\Framework\TestCase;

/** Tanpa database. Jalankan: php artisan test --filter=PenjualanFieldsConfigTest */
class PenjualanFieldsConfigTest extends TestCase
{
    public function test_form_faktur_punya_field_penjualan(): void
    {
        $names = array_column(TradeDocScreens::get('sales_invoice')['fields'], 'name');
        foreach (['jatuh_tempo', 'salesperson_id', 'sales_category_id', 'shipping_method_id', 'fob_id'] as $n) {
            $this->assertContains($n, $names);
        }
        $this->assertContains('salesperson_id', array_column(TradeDocScreens::get('sales_order')['fields'], 'name'));
    }

    public function test_email_faktur_pajak_berjenis_laporan(): void
    {
        $peta = (new \ReflectionClass(Navigation::class))->getConstant('PETA');
        $this->assertSame('l', $peta['Email Faktur Pajak'][1]);
    }
}
