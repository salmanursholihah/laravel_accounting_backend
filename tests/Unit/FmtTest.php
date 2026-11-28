<?php

namespace Tests\Unit;

use App\Support\Web\Fmt;
use PHPUnit\Framework\TestCase;

/** Format tampilan panel. Jalankan: php artisan test --filter=FmtTest */
class FmtTest extends TestCase
{
    public function test_rupiah_tanpa_desimal_dengan_titik_ribuan(): void
    {
        $this->assertSame('Rp 11.100.000', Fmt::rp('11100000.0000'));
        $this->assertSame('Rp 11.100.000', Fmt::rp(11100000));
        $this->assertSame('-Rp 1.500', Fmt::rp('-1500.4000'));
        $this->assertSame('Rp 0', Fmt::rp('0.0000'));
        $this->assertSame('Rp 0', Fmt::rp('-0.2000'));
        $this->assertSame('Rp 0', Fmt::rp(null));
    }

    public function test_tanggal_dd_mm_yyyy(): void
    {
        $this->assertSame('16/11/2026', Fmt::tgl('2026-11-16'));
        $this->assertSame('-', Fmt::tgl(null));
    }

    public function test_qty_dan_persen(): void
    {
        $this->assertSame('10', Fmt::qty('10.0000'));
        $this->assertSame('2,5', Fmt::qty('2.5000'));
        $this->assertSame('1.250', Fmt::qty('1250.0000'));
        $this->assertSame('8,0%', Fmt::persen('8'));
        $this->assertSame('-', Fmt::persen(null));
    }
}
