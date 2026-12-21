<?php

namespace Tests\Feature;

use App\Support\XenditSessionClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

/** HTTP palsu; tidak memanggil provider atau memakai kredensial sungguhan. */
class XenditSessionInspectTest extends TestCase
{
    private const ID = 'ps-123';
    private const REFERENCE = 'attempt-123';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function client(): XenditSessionClient
    {
        return new XenditSessionClient('dummy-test-key', 'biz-test');
    }

    private function body(): array
    {
        return [
            'payment_session_id' => self::ID, 'reference_id' => self::REFERENCE,
            'business_id' => 'biz-test', 'amount' => 100000, 'currency' => 'IDR',
            'country' => 'ID', 'session_type' => 'PAY', 'mode' => 'PAYMENT_LINK',
            'status' => 'ACTIVE', 'payment_id' => null, 'payment_request_id' => null,
            'payment_link_url' => 'https://example.invalid/not-returned',
        ];
    }

    public function test_one_read_only_request_returns_only_a_limited_observation(): void
    {
        $options = [];
        Http::fake(function (Request $request, array $given) use (&$options) {
            $options = $given;
            return Http::response($this->body(), 200);
        });
        $this->assertSame(['outcome' => 'observed', 'status' => 'ACTIVE', 'payment_id' => null, 'payment_request_id' => null],
            $this->client()->inspect(self::ID, self::REFERENCE, 100000));
        $this->assertFalse($options['allow_redirects']);
        $this->assertTrue($options['verify']);
        $this->assertSame(5, $options['connect_timeout']);
        $this->assertSame(15, $options['timeout']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === 'https://api.xendit.co/sessions/'.self::ID
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('dummy-test-key:')));
    }

    public function test_complete_observation_requires_both_payment_identifiers_but_is_not_a_receipt(): void
    {
        $body = $this->body();
        Http::fake(function () use (&$body) { return Http::response($body, 200); });
        $body['status'] = 'COMPLETED';
        $this->assertSame(['outcome' => 'unknown'], $this->client()->inspect(self::ID, self::REFERENCE, 100000));
        $body['payment_id'] = 'py-123';
        $body['payment_request_id'] = 'pr-123';
        $this->assertSame(['outcome' => 'observed', 'status' => 'COMPLETED', 'payment_id' => 'py-123', 'payment_request_id' => 'pr-123'],
            $this->client()->inspect(self::ID, self::REFERENCE, 100000));
        $body['payment_id'] = ['not a string'];
        $this->assertSame(['outcome' => 'unknown'], $this->client()->inspect(self::ID, self::REFERENCE, 100000));
    }

    public function test_expiry_or_cancellation_is_only_an_observation(): void
    {
        $body = $this->body();
        Http::fake(function () use (&$body) { return Http::response($body, 200); });
        foreach (['EXPIRED', 'CANCELED'] as $status) {
            $body['status'] = $status;
            $this->assertSame(['outcome' => 'observed', 'status' => $status, 'payment_id' => null, 'payment_request_id' => null],
                $this->client()->inspect(self::ID, self::REFERENCE, 100000));
        }
    }

    public function test_malformed_and_mismatching_provider_data_are_unknown(): void
    {
        $body = $this->body();
        Http::fake(function () use (&$body) { return Http::response($body, 200); });
        foreach ([
            ['business_id' => 'other'], ['payment_session_id' => 'ps-other'], ['reference_id' => 'other'],
            ['amount' => 100001], ['amount' => '100000'], ['currency' => 'USD'], ['country' => 'PH'],
            ['session_type' => 'SAVE'], ['mode' => 'COMPONENTS'], ['status' => 'NEW'],
            ['payment_request_id' => "pr-123\n"], ['payment_id' => 'py 123'],
        ] as $change) {
            $body = array_replace($this->body(), $change);
            $this->assertSame(['outcome' => 'unknown'], $this->client()->inspect(self::ID, self::REFERENCE, 100000));
        }
    }

    public function test_http_error_or_exception_is_unknown_without_retry_or_response_leak(): void
    {
        $calls = 0;
        $status = 500;
        Http::fake(function () use (&$calls, &$status) {
            $calls++;
            if ($status === 0) throw new ConnectionException('private diagnostic');
            return Http::response(['error' => 'private response'], $status);
        });
        foreach ([302, 401, 404, 429, 500, 0] as $status) {
            $calls = 0;
            $this->assertSame(['outcome' => 'unknown'], $this->client()->inspect(self::ID, self::REFERENCE, 100000));
            $this->assertSame(1, $calls);
        }
    }

    public function test_rejects_path_injection_before_http(): void
    {
        Http::fake();
        try {
            $this->client()->inspect('../other?x=1', self::REFERENCE, 100000);
            $this->fail('ID sesi tidak valid harus ditolak.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
        $this->expectException(InvalidArgumentException::class);
        $this->client()->inspect(self::ID, self::REFERENCE, 0);
    }
}
