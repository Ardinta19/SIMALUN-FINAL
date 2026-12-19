<?php

namespace Tests\Unit;

use App\Support\ProtectedVoucherAllocation;
use DomainException;
use PHPUnit\Framework\TestCase;

class ProtectedVoucherAllocationTest extends TestCase
{
    private function unit(int $rental, int $transport = 0, int $addon = 0, int $allocated = 0, int $oldRental = 0, int $oldTransport = 0): array
    {
        return ['rental' => $rental, 'transport' => $transport, 'addon' => $addon,
            'allocated' => $allocated, 'old_rental' => $oldRental, 'old_transport' => $oldTransport];
    }

    public function test_without_payments_uses_existing_rental_first_proportional_policy(): void
    {
        $result = ProtectedVoucherAllocation::make(30000, [
            1 => $this->unit(100000), 2 => $this->unit(100000, 100000),
        ]);
        $this->assertSame([1 => 15000, 2 => 15000], $result['rental']);
        $this->assertSame([1 => 0, 2 => 0], $result['transport']);
    }

    public function test_paid_unit_keeps_its_discount_and_excess_moves_to_other_unit(): void
    {
        $result = ProtectedVoucherAllocation::make(30000, [
            1 => $this->unit(100000, 0, 0, 90000, 10000),
            2 => $this->unit(100000, 100000),
        ]);
        $this->assertSame([1 => 10000, 2 => 20000], $result['rental']);
        $this->assertSame([1 => 0, 2 => 0], $result['transport']);
    }

    public function test_addons_provide_payment_coverage_but_are_not_discounted(): void
    {
        $result = ProtectedVoucherAllocation::make(30000, [
            1 => $this->unit(100000, 0, 50000, 120000),
        ]);
        $this->assertSame([1 => 30000], $result['rental']);
        $this->assertSame([1 => 0], $result['transport']);
    }

    public function test_rental_then_transport_are_both_limited_by_same_unit_capacity(): void
    {
        $result = ProtectedVoucherAllocation::make(80, [
            1 => $this->unit(40, 40, 0, 30),
            2 => $this->unit(40, 40, 0, 0),
        ]);
        $this->assertSame(80, array_sum($result['rental']) + array_sum($result['transport']));
        $this->assertLessThanOrEqual(50, $result['rental'][1] + $result['transport'][1]);
        $this->assertLessThanOrEqual(80, $result['rental'][2] + $result['transport'][2]);
    }

    public function test_insufficient_room_refuses_to_silently_reduce_total_discount(): void
    {
        $this->expectException(DomainException::class);
        ProtectedVoucherAllocation::make(1, [
            1 => $this->unit(100000, 0, 0, 100000),
            2 => $this->unit(100000, 0, 0, 100000),
        ]);
    }

    public function test_existing_paid_discount_cannot_be_removed_to_meet_a_smaller_total(): void
    {
        $this->expectException(DomainException::class);
        ProtectedVoucherAllocation::make(5000, [1 => $this->unit(100000, 0, 0, 1000, 10000)]);
    }

    public function test_existing_overallocation_needs_review(): void
    {
        $this->expectException(DomainException::class);
        ProtectedVoucherAllocation::make(0, [1 => $this->unit(100000, 0, 0, 100001)]);
    }

    public function test_result_is_deterministic_when_input_order_changes(): void
    {
        $units = [3 => $this->unit(7), 1 => $this->unit(7), 2 => $this->unit(7)];
        $this->assertSame(
            ProtectedVoucherAllocation::make(5, $units),
            ProtectedVoucherAllocation::make(5, array_reverse($units, true))
        );
    }
}
