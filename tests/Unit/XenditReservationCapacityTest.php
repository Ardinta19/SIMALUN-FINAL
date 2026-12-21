<?php

namespace Tests\Unit;

use App\Support\XenditReservationCapacity;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class XenditReservationCapacityTest extends TestCase
{
    public static function validCases(): array
    {
        return [
            'first payment at minimum' => [30000, 100000, 0, 0, 70000],
            'first payment full' => [100000, 100000, 0, 0, 0],
            'small bill can be paid in full' => [5000, 5000, 0, 0, 0],
            'later instalment can be small' => [1, 100000, 30000, 0, 69999],
            'later instalment covers remainder' => [70000, 100000, 30000, 0, 0],
            'maximum amount' => [100000000, 100000000, 0, 0, 0],
        ];
    }

    #[DataProvider('validCases')]
    public function test_accepts_safe_amounts(int $requested, ?int $payable, int $manual, int $attempts, int $remaining): void
    {
        $this->assertSame($remaining, XenditReservationCapacity::remainingAfterReservation($requested, $payable, $manual, $attempts));
    }

    public static function invalidCases(): array
    {
        return [
            'zero requested' => [0, 100000, 0, 0],
            'negative requested' => [-1, 100000, 0, 0],
            'above client limit' => [100000001, 200000000, 0, 0],
            'unknown total' => [30000, null, 0, 0],
            'zero total' => [1, 0, 0, 0],
            'negative total' => [1, -1, 0, 0],
            'negative manual allocation' => [1, 100000, -1, 0],
            'overallocated historical payment' => [1, 100000, 100001, 0],
            'invalid attempt count' => [30000, 100000, 0, -1],
            'prior attempt even if closed' => [30000, 100000, 0, 1],
            'first below minimum' => [29999, 100000, 0, 0],
            'below minimum for small bill' => [4999, 5000, 0, 0],
            'beyond remaining' => [70001, 100000, 30000, 0],
            'fully allocated' => [1, 100000, 100000, 0],
        ];
    }

    #[DataProvider('invalidCases')]
    public function test_rejects_unsafe_amounts_and_unresolved_history(int $requested, ?int $payable, int $manual, int $attempts): void
    {
        $this->expectException(DomainException::class);
        XenditReservationCapacity::remainingAfterReservation($requested, $payable, $manual, $attempts);
    }
}
