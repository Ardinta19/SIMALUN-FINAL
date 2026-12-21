<?php

namespace Tests\Unit;

use App\Support\DemoPaymentCapability;
use PHPUnit\Framework\TestCase;

class DemoPaymentCapabilityTest extends TestCase
{
    public function test_token_dapat_dibuat_dan_hanya_digest_yang_diperlukan_untuk_pencarian(): void
    {
        $first = DemoPaymentCapability::generate();
        $second = DemoPaymentCapability::generate();

        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $first);
        $this->assertNotSame($first, $second);
        $this->assertSame(hash('sha256', $first), DemoPaymentCapability::digest($first));
        $this->assertNotSame($first, DemoPaymentCapability::digest($first));
    }

    public function test_token_yang_bukan_bentuk_kanonis_ditolak(): void
    {
        foreach (['', str_repeat('a', 63), str_repeat('a', 65), str_repeat('G', 64), str_repeat('A', 64), str_repeat('a', 64)."\n", ' '.str_repeat('a', 64)] as $invalid) {
            $this->assertNull(DemoPaymentCapability::digest($invalid));
        }
    }
}
