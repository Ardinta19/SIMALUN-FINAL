<?php

namespace Tests\Unit;

use App\Support\XenditEvidenceMatcher;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class XenditEvidenceMatcherTest extends TestCase
{
    private static function fixture(): array
    {
        $attempt = [
            'business_id' => 'business-test', 'reference_id' => 'attempt-123',
            'session_id' => 'ps-123', 'environment' => 'test', 'currency' => 'IDR', 'amount' => 100000,
        ];
        $session = ['event' => 'payment_session.completed', 'business_id' => 'business-test', 'data' => [
            'business_id' => 'business-test', 'reference_id' => 'attempt-123',
            'payment_session_id' => 'ps-123', 'session_type' => 'PAY', 'mode' => 'PAYMENT_LINK',
            'status' => 'COMPLETED', 'currency' => 'IDR', 'country' => 'ID', 'amount' => 100000,
            'payment_id' => 'py-123', 'payment_request_id' => 'pr-123',
        ]];
        $payment = ['event' => 'payment.capture', 'business_id' => 'business-test', 'data' => [
            'business_id' => 'business-test', 'payment_id' => 'py-123', 'payment_request_id' => 'pr-123',
            'type' => 'PAY', 'status' => 'SUCCEEDED', 'country' => 'ID', 'currency' => 'IDR',
            'request_amount' => 100000, 'capture_method' => 'AUTOMATIC',
            'captures' => [['capture_id' => 'cap-1', 'capture_amount' => 100000]],
        ]];

        return [$attempt, $session, $payment];
    }

    public function test_correlates_matching_session_and_payment_but_does_not_allocate_money(): void
    {
        [$attempt, $session, $payment] = self::fixture();
        $this->assertSame([
            'payment_id' => 'py-123', 'payment_request_id' => 'pr-123',
            'capture_ids' => ['cap-1'], 'amount' => 100000,
        ], XenditEvidenceMatcher::match($attempt, $session, $payment));
    }

    public function test_accepts_integral_json_amounts_and_orders_unique_capture_ids(): void
    {
        [$attempt, $session, $payment] = self::fixture();
        $attempt['amount'] = '100000';
        $session['data']['amount'] = 100000.0;
        $payment['data']['request_amount'] = '100000';
        $payment['data']['captures'] = [
            ['capture_id' => 'z', 'capture_amount' => 60000.0],
            ['capture_id' => '123', 'capture_amount' => '40000'],
        ];
        $result = XenditEvidenceMatcher::match($attempt, $session, $payment);
        $this->assertSame(['123', 'z'], $result['capture_ids']);
        $this->assertSame(100000, $result['amount']);
    }

    public static function mismatches(): array
    {
        return [
            'different account local' => ['attempt', 'business_id', 'other'],
            'empty account' => ['attempt', 'business_id', ''],
            'ambiguous account' => ['attempt', 'business_id', 'business-test '],
            'live environment' => ['attempt', 'environment', 'live'],
            'unexpected local currency' => ['attempt', 'currency', 'USD'],
            'different local amount' => ['attempt', 'amount', 100001],
            'zero local amount' => ['attempt', 'amount', 0],
            'excessive amount' => ['attempt', 'amount', 100000001],
            'string with leading zero' => ['attempt', 'amount', '0100000'],
            'float fraction' => ['attempt', 'amount', 100000.1],
            'float infinity' => ['attempt', 'amount', INF],
            'float NaN' => ['attempt', 'amount', NAN],
            'boolean amount' => ['attempt', 'amount', true],
            'session event' => ['session', 'event', 'payment_session.expired'],
            'session business' => ['session', 'business_id', 'other'],
            'session nested business' => ['session.data', 'business_id', 'other'],
            'session reference' => ['session.data', 'reference_id', 'other'],
            'session identity' => ['session.data', 'payment_session_id', 'other'],
            'session not paid' => ['session.data', 'status', 'ACTIVE'],
            'session save' => ['session.data', 'session_type', 'SAVE'],
            'session mode' => ['session.data', 'mode', 'COMPONENTS'],
            'session amount' => ['session.data', 'amount', 99999],
            'session currency' => ['session.data', 'currency', 'PHP'],
            'session country' => ['session.data', 'country', 'PH'],
            'missing payment id' => ['session.data', 'payment_id', null],
            'ambiguous payment id' => ['session.data', 'payment_id', 'py-123 '],
            'different request' => ['session.data', 'payment_request_id', 'pr-other'],
            'payment event' => ['payment', 'event', 'payment.failure'],
            'payment business' => ['payment', 'business_id', 'other'],
            'payment nested business' => ['payment.data', 'business_id', 'other'],
            'payment type' => ['payment.data', 'type', 'PAY_AND_SAVE'],
            'payment status' => ['payment.data', 'status', 'PENDING'],
            'payment amount' => ['payment.data', 'request_amount', 100001],
            'payment currency' => ['payment.data', 'currency', 'USD'],
            'payment country' => ['payment.data', 'country', 'PH'],
            'manual capture' => ['payment.data', 'capture_method', 'MANUAL'],
            'payment id' => ['payment.data', 'payment_id', 'py-other'],
            'payment request id' => ['payment.data', 'payment_request_id', 'pr-other'],
            'missing captures' => ['payment.data', 'captures', null],
            'empty captures' => ['payment.data', 'captures', []],
            'not list' => ['payment.data', 'captures', ['x' => ['capture_id' => 'cap-1', 'capture_amount' => 100000]]],
            'bad capture' => ['payment.data', 'captures', [null]],
            'zero capture' => ['payment.data', 'captures', [['capture_id' => 'cap-1', 'capture_amount' => 0]]],
            'bad capture identity' => ['payment.data', 'captures', [['capture_id' => 'cap 1', 'capture_amount' => 100000]]],
            'partial capture' => ['payment.data', 'captures', [['capture_id' => 'cap-1', 'capture_amount' => 99999]]],
            'overcapture' => ['payment.data', 'captures', [['capture_id' => 'cap-1', 'capture_amount' => 100001]]],
            'duplicate capture' => ['payment.data', 'captures', [['capture_id' => 'cap-1', 'capture_amount' => 50000], ['capture_id' => 'cap-1', 'capture_amount' => 50000]]],
            'too many captures' => ['payment.data', 'captures', array_fill(0, 101, ['capture_id' => 'cap-1', 'capture_amount' => 1])],
        ];
    }

    #[DataProvider('mismatches')]
    public function test_incomplete_or_conflicting_evidence_is_held(string $target, string $key, mixed $value): void
    {
        [$attempt, $session, $payment] = self::fixture();
        switch ($target) {
            case 'attempt': $attempt[$key] = $value; break;
            case 'session': $session[$key] = $value; break;
            case 'session.data': $session['data'][$key] = $value; break;
            case 'payment': $payment[$key] = $value; break;
            case 'payment.data': $payment['data'][$key] = $value; break;
        }
        $this->expectException(DomainException::class);
        XenditEvidenceMatcher::match($attempt, $session, $payment);
    }

    public function test_malformed_event_data_and_missing_fields_fail_closed(): void
    {
        [$attempt, $session, $payment] = self::fixture();
        unset($session['data']['business_id']);
        try {
            XenditEvidenceMatcher::match($attempt, $session, $payment);
            $this->fail('Event tanpa identitas akun tidak boleh lolos.');
        } catch (DomainException $error) {
            $this->assertSame('Bukti pembayaran memerlukan pemeriksaan.', $error->getMessage());
        }
        $session['data'] = 'not-an-object';
        $this->expectException(DomainException::class);
        XenditEvidenceMatcher::match($attempt, $session, $payment);
    }
}
