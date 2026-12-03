<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\TestMemoryLimit;

class TestMemoryLimitTest extends TestCase
{
    public function test_batas_yang_terlalu_kecil_dinaikkan_tanpa_menurunkan_batas_lain(): void
    {
        $this->assertTrue(TestMemoryLimit::needsIncrease('128M'));
        $this->assertTrue(TestMemoryLimit::needsIncrease('536870911'));
        $this->assertFalse(TestMemoryLimit::needsIncrease('512M'));
        $this->assertFalse(TestMemoryLimit::needsIncrease('1G'));
        $this->assertFalse(TestMemoryLimit::needsIncrease('-1'));
    }

    public function test_phpunit_memakai_bootstrap_pengujian(): void
    {
        $configuration = (string) file_get_contents(dirname(__DIR__, 2).'/phpunit.xml');
        $this->assertStringContainsString('bootstrap="tests/bootstrap.php"', $configuration);
    }
}
