<?php

namespace Tests\Unit;

use App\Services\Stock\Reservations\StockReservationService;
use PHPUnit\Framework\TestCase;

/** Tanpa database. Jalankan: php artisan test --filter=StockReservationConfigTest */
class StockReservationConfigTest extends TestCase
{
    public function test_service_punya_api_tahan_dan_lepas(): void
    {
        $this->assertTrue(method_exists(StockReservationService::class, 'reserve'));
        $this->assertTrue(method_exists(StockReservationService::class, 'release'));
        $this->assertTrue(method_exists(StockReservationService::class, 'reservedByOthers'));
    }
}
