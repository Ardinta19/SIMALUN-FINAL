<?php

namespace Tests\Unit;

use App\Support\ProtectedVoucherAllocation;
use App\Support\XenditReservationExposure;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class XenditReservationExposureTest extends TestCase
{
    private static function attempt(int $id, int $amount, string $state = 'reserved'): array
    {
        return ['id' => $id, 'amount' => $amount, 'state' => $state, 'environment' => 'test', 'currency' => 'IDR'];
    }

    public static function heldStates(): array
    {
        return array_map(static fn (string $state) => [$state], [
            'reserved', 'submitting', 'unknown', 'open', 'review', 'closed',
        ]);
    }

    #[DataProvider('heldStates')]
    public function test_every_known_state_retains_its_full_amount(string $state): void
    {
        $this->assertSame(90000, XenditReservationExposure::protectedTotal(100000, 30000, [self::attempt(1, 60000, $state)]));
    }

    public function test_multiple_attempts_and_manual_are_added_without_assuming_any_are_paid(): void
    {
        $attempts = [self::attempt(9, 30000, 'unknown'), self::attempt(4, 20000, 'open')];
        $this->assertSame(100000, XenditReservationExposure::protectedTotal(100000, 50000, $attempts));
        $this->assertSame(100000, XenditReservationExposure::protectedTotal(100000, 50000, array_reverse($attempts)));
        $this->assertSame(0, XenditReservationExposure::protectedTotal(0, 0, []));
    }

    public static function invalidCases(): array
    {
        $valid = self::attempt(1, 30000);
        return [
            'unsettled bill' => [null, 0, []],
            'negative bill' => [-1, 0, []],
            'negative manual' => [100000, -1, []],
            'manual exceeds bill' => [100000, 100001, []],
            'combined exceeds bill' => [100000, 70001, [$valid]],
            'all closed still over bill' => [100000, 80000, [self::attempt(1, 30000, 'closed')]],
            'duplicate id' => [100000, 0, [$valid, $valid]],
            'missing data' => [100000, 0, [['id' => 1]]],
            'invalid record' => [100000, 0, [null]],
            'zero id' => [100000, 0, [self::attempt(0, 30000)]],
            'string id' => [100000, 0, [array_replace($valid, ['id' => '1'])]],
            'zero amount' => [100000, 0, [self::attempt(1, 0)]],
            'negative amount' => [100000, 0, [self::attempt(1, -1)]],
            'oversized amount' => [200000000, 0, [self::attempt(1, 100000001)]],
            'string amount' => [100000, 0, [array_replace($valid, ['amount' => '30000'])]],
            'unknown state' => [100000, 0, [self::attempt(1, 30000, 'completed')]],
            'different case state' => [100000, 0, [self::attempt(1, 30000, 'OPEN')]],
            'unexpected live environment' => [100000, 0, [array_replace($valid, ['environment' => 'live'])]],
            'unexpected currency' => [100000, 0, [array_replace($valid, ['currency' => 'USD'])]],
        ];
    }

    #[DataProvider('invalidCases')]
    public function test_rejects_inconsistent_input_without_releasing_exposure(?int $payable, int $manual, array $attempts): void
    {
        $this->expectException(DomainException::class);
        XenditReservationExposure::protectedTotal($payable, $manual, $attempts);
    }

    public function test_calculation_handles_integer_boundary_without_overflow(): void
    {
        $this->assertSame(PHP_INT_MAX, XenditReservationExposure::protectedTotal(
            PHP_INT_MAX, PHP_INT_MAX - 1, [self::attempt(1, 1)]
        ));
        $this->expectException(DomainException::class);
        XenditReservationExposure::protectedTotal(PHP_INT_MAX, PHP_INT_MAX, [self::attempt(1, 1)]);
    }

    public function test_exposure_is_monotonic_over_a_range_of_valid_combinations(): void
    {
        // Deterministik dan tidak mengubah global RNG tes lain.
        $seed = 137;
        $next = static function () use (&$seed): int {
            $seed = ($seed * 48271) % 2147483647;

            return $seed;
        };
        for ($i = 0; $i < 300; $i++) {
            $payable = 100000 + ($next() % 900001);
            $manual = $next() % ($payable + 1);
            $room = min(100000000, $payable - $manual);
            if ($room === 0) {
                $this->assertSame($manual, XenditReservationExposure::protectedTotal($payable, $manual, []));
                continue;
            }
            $amount = 1 + ($next() % $room);
            $before = XenditReservationExposure::protectedTotal($payable, $manual, []);
            $after = XenditReservationExposure::protectedTotal($payable, $manual, [self::attempt(1, $amount, 'unknown')]);
            $this->assertSame($before + $amount, $after);
            $this->assertLessThanOrEqual($payable, $after);
        }
    }

    public function test_voucher_example_can_preserve_gateway_exposure_and_move_the_discount(): void
    {
        $protected = XenditReservationExposure::protectedTotal(90000, 0, [self::attempt(1, 90000, 'unknown')]);
        $unit = static fn (int $rental, int $transport, int $allocated, int $oldRental) => [
            'rental' => $rental, 'transport' => $transport, 'addon' => 0,
            'allocated' => $allocated, 'old_rental' => $oldRental, 'old_transport' => 0,
        ];
        $result = ProtectedVoucherAllocation::make(30000, [
            1 => $unit(100000, 0, $protected, 10000),
            2 => $unit(100000, 100000, 0, 0),
        ]);
        $this->assertSame([1 => 10000, 2 => 20000], $result['rental']);
        $this->assertSame(30000, array_sum($result['rental']) + array_sum($result['transport']));
        $this->assertGreaterThanOrEqual($protected, 100000 - $result['rental'][1]);
    }

    public function test_voucher_refuses_if_whole_discount_cannot_be_retained_safely(): void
    {
        $protected = XenditReservationExposure::protectedTotal(100000, 0, [self::attempt(1, 100000, 'closed')]);
        $this->expectException(DomainException::class);
        ProtectedVoucherAllocation::make(1, [1 => [
            'rental' => 100000, 'transport' => 0, 'addon' => 0,
            'allocated' => $protected, 'old_rental' => 0, 'old_transport' => 0,
        ]]);
    }
}
