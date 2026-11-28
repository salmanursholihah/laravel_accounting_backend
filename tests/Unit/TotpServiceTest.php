<?php

namespace Tests\Unit;

use App\Services\Platform\Auth\TotpService;
use PHPUnit\Framework\TestCase;

/** Batch 5b: uji TOTP dengan vektor resmi RFC 6238 (SHA-1). Jalankan: php artisan test --filter=TotpServiceTest */
class TotpServiceTest extends TestCase
{
    /** ASCII "12345678901234567890" dalam base32. */
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function test_vektor_rfc_6238(): void
    {
        $t = new TotpService();

        // Nilai 8 digit di RFC: 94287082, 07081804, 14050471, 69279037. Kode 6 digit = 6 digit terakhirnya.
        $this->assertSame('287082', $t->codeForStep(self::RFC_SECRET, $t->stepAt(59)));
        $this->assertSame('081804', $t->codeForStep(self::RFC_SECRET, $t->stepAt(1111111109)));
        $this->assertSame('050471', $t->codeForStep(self::RFC_SECRET, $t->stepAt(1111111111)));
        $this->assertSame('279037', $t->codeForStep(self::RFC_SECRET, $t->stepAt(2000000000)));
    }

    public function test_base32_bolak_balik(): void
    {
        $t = new TotpService();
        $raw = random_bytes(20);

        $this->assertSame($raw, $t->base32Decode($t->base32Encode($raw)));
        $this->assertSame(self::RFC_SECRET, $t->base32Encode('12345678901234567890'));
        $this->assertSame(32, strlen($t->generateSecret()));
    }

    public function test_verifikasi_menerima_jendela_dan_menolak_pakai_ulang(): void
    {
        $t = new TotpService();
        $now = 1111111109;
        $step = $t->stepAt($now);

        $this->assertSame($step, $t->verify(self::RFC_SECRET, '081804', null, 1, $now));
        $this->assertSame($step, $t->verify(self::RFC_SECRET, '081 804', null, 1, $now), 'spasi diabaikan');
        $this->assertNull($t->verify(self::RFC_SECRET, '081804', $step, 1, $now), 'langkah yang sudah dipakai ditolak');
        $this->assertNull($t->verify(self::RFC_SECRET, '000000', null, 1, $now));
        $this->assertNull($t->verify(self::RFC_SECRET, '12345', null, 1, $now), 'harus 6 digit');
        // Kode dari 30 detik sebelumnya masih diterima (jendela +/-1), dari 90 detik sebelumnya tidak.
        $this->assertSame($step - 1, $t->verify(self::RFC_SECRET, $t->codeForStep(self::RFC_SECRET, $step - 1), null, 1, $now));
        $this->assertNull($t->verify(self::RFC_SECRET, $t->codeForStep(self::RFC_SECRET, $step - 3), null, 1, $now));
    }

    public function test_alamat_otpauth(): void
    {
        $uri = (new TotpService())->otpauthUri(self::RFC_SECRET, 'a@b.test');

        $this->assertStringStartsWith('otpauth://totp/Kasira%3Aa%40b.test?secret=' . self::RFC_SECRET, $uri);
        $this->assertStringContainsString('issuer=Kasira', $uri);
    }
}
