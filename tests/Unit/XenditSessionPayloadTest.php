<?php

namespace Tests\Unit;

use App\Support\XenditSessionPayload;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class XenditSessionPayloadTest extends TestCase
{
    public function test_payload_uses_hosted_one_time_idr_payment_without_extra_fee_or_customer_data(): void
    {
        $this->assertSame([
            'reference_id' => 'rent_123-test',
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'amount' => 150000,
            'currency' => 'IDR',
            'country' => 'ID',
            'capture_method' => 'AUTOMATIC',
            'allow_save_payment_method' => 'DISABLED',
        ], XenditSessionPayload::make('rent_123-test', 150000));
    }

    public function test_boundary_values_are_accepted(): void
    {
        $this->assertSame(1, XenditSessionPayload::make('x', 1)['amount']);
        $this->assertSame(100000000, XenditSessionPayload::make(str_repeat('a', 64), 100000000)['amount']);
    }

    #[DataProvider('invalidReferences')]
    public function test_invalid_reference_is_rejected(string $reference): void
    {
        $this->expectException(InvalidArgumentException::class);
        XenditSessionPayload::make($reference, 10000);
    }

    public static function invalidReferences(): array
    {
        return [
            'empty' => [''], 'too long' => [str_repeat('a', 65)], 'whitespace' => ['ref 1'],
            'newline' => ["ref\n"], 'email' => ['customer@example.com'], 'unicode' => ['pelanggané'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_invalid_amount_is_rejected(int $amount): void
    {
        $this->expectException(InvalidArgumentException::class);
        XenditSessionPayload::make('ref-1', $amount);
    }

    public static function invalidAmounts(): array
    {
        return ['negative' => [-1], 'zero' => [0], 'over limit' => [100000001]];
    }
}
