<?php

namespace Tests\Unit;

use App\Support\ManualAllocationDraft;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ManualAllocationDraftTest extends TestCase
{
    private static function payment(int $id, int $amount, string $status = 'verified'): array
    {
        return ['id' => $id, 'amount' => $amount, 'status' => $status];
    }

    private static function refund(int $id, int $paymentId, int $amount): array
    {
        return ['id' => $id, 'payment_id' => $paymentId, 'amount' => $amount];
    }

    public function test_net_counts_pending_and_verified_but_not_rejected_and_subtracts_refunds(): void
    {
        $payments = [self::payment(1, 60000), self::payment(2, 40000, 'pending'), self::payment(3, 90000, 'rejected')];
        $refunds = [self::refund(1, 1, 15000), self::refund(2, 1, 5000)];
        $this->assertSame(80000, ManualAllocationDraft::net($payments, $refunds));
        $this->assertSame(80000, ManualAllocationDraft::net(array_reverse($payments), array_reverse($refunds)));
        $this->assertSame(0, ManualAllocationDraft::net([], []));
    }

    public function test_fully_refunded_verified_payment_has_zero_net(): void
    {
        $this->assertSame(0, ManualAllocationDraft::net([self::payment(1, 10000)], [self::refund(1, 1, 10000)]));
    }

    public static function invalidCases(): array
    {
        $p = self::payment(1, 10000);
        $r = self::refund(1, 1, 5000);
        return [
            'malformed payment' => [[null], []],
            'missing payment field' => [[['id' => 1]], []],
            'zero payment id' => [[self::payment(0, 10000)], []],
            'duplicate payment' => [[$p, $p], []],
            'zero payment amount' => [[self::payment(1, 0)], []],
            'negative payment amount' => [[self::payment(1, -1)], []],
            'oversized payment amount' => [[self::payment(1, 100000001)], []],
            'string payment amount' => [[array_replace($p, ['amount' => '10000'])], []],
            'unknown payment status' => [[self::payment(1, 10000, 'done')], []],
            'malformed refund' => [[$p], [null]],
            'missing refund field' => [[$p], [['id' => 1]]],
            'zero refund id' => [[$p], [self::refund(0, 1, 1000)]],
            'zero payment reference' => [[$p], [self::refund(1, 0, 1000)]],
            'unknown payment reference' => [[$p], [self::refund(1, 2, 1000)]],
            'duplicate refund' => [[$p], [$r, $r]],
            'zero refund amount' => [[$p], [self::refund(1, 1, 0)]],
            'negative refund amount' => [[$p], [self::refund(1, 1, -1)]],
            'oversized refund amount' => [[$p], [self::refund(1, 1, 100000001)]],
            'string refund amount' => [[$p], [array_replace($r, ['amount' => '5000'])]],
            'refund beyond payment' => [[$p], [self::refund(1, 1, 10001)]],
            'multiple refunds beyond payment' => [[$p], [self::refund(1, 1, 6000), self::refund(2, 1, 4001)]],
            'refund pending payment' => [[self::payment(1, 10000, 'pending')], [$r]],
            'refund rejected payment' => [[self::payment(1, 10000, 'rejected')], [$r]],
        ];
    }

    #[DataProvider('invalidCases')]
    public function test_rejects_inconsistent_histories(array $payments, array $refunds): void
    {
        $this->expectException(DomainException::class);
        ManualAllocationDraft::net($payments, $refunds);
    }
}
