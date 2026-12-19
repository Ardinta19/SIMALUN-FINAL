<?php

namespace Tests\Feature;

use App\Support\XenditSessionClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class XenditSessionClientTest extends TestCase
{
    private const KEY = 'dummy-test-key';
    private const BUSINESS = 'business-test';
    private const REFERENCE = 'attempt_123';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function client(): XenditSessionClient
    {
        return new XenditSessionClient(self::KEY, self::BUSINESS);
    }

    private function responseBody(): array
    {
        return [
            'payment_session_id' => 'ps-661f87c614802d6c402cd82d',
            'reference_id' => self::REFERENCE,
            'business_id' => self::BUSINESS,
            'amount' => 150000,
            'currency' => 'IDR',
            'country' => 'ID',
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'status' => 'ACTIVE',
            'payment_link_url' => 'https://checkout-staging.xendit.co/sessions/test',
        ];
    }

    public function test_one_request_has_expected_payload_and_returns_a_candidate_not_payment_success(): void
    {
        $optionsSeen = [];
        Http::fake(function (Request $request, array $options) use (&$optionsSeen) {
            $optionsSeen = $options;
            return Http::response($this->responseBody(), 201);
        });

        $result = $this->client()->create(self::REFERENCE, 150000);

        $this->assertSame([
            'outcome' => 'candidate',
            'session_id' => 'ps-661f87c614802d6c402cd82d',
            'checkout_url' => 'https://checkout-staging.xendit.co/sessions/test',
        ], $result);
        $this->assertFalse($optionsSeen['allow_redirects']);
        $this->assertTrue($optionsSeen['verify']);
        $this->assertSame(15, $optionsSeen['timeout']);
        $this->assertSame(5, $optionsSeen['connect_timeout']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.xendit.co/sessions'
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode(self::KEY.':'))
            && $request->data() === [
                'reference_id' => self::REFERENCE, 'session_type' => 'PAY', 'mode' => 'PAYMENT_LINK',
                'amount' => 150000, 'currency' => 'IDR', 'country' => 'ID',
                'capture_method' => 'AUTOMATIC', 'allow_save_payment_method' => 'DISABLED',
            ]);
    }

    public function test_documented_checkout_hosts_can_be_candidates(): void
    {
        $body = $this->responseBody();
        Http::fake(function () use (&$body) {
            return Http::response($body, 201);
        });
        foreach (['checkout.xendit.co', 'checkout-staging.xendit.co', 'xen.to', 'dev.xen.to'] as $host) {
            $body['payment_link_url'] = 'https://'.$host.'/session';
            $this->assertSame('candidate', $this->client()->create(self::REFERENCE, 150000)['outcome']);
        }
    }

    public function test_non_201_including_redirects_and_errors_are_unknown_and_never_retried(): void
    {
        $calls = 0;
        $status = 200;
        Http::fake(function () use (&$calls, &$status) {
            $calls++;
            return Http::response(['message' => 'sensitive provider response'], $status);
        });
        foreach ([200, 302, 400, 401, 409, 429, 500] as $status) {
            $calls = 0;
            $this->assertSame(['outcome' => 'unknown'], $this->client()->create(self::REFERENCE, 150000));
            $this->assertSame(1, $calls, 'Tidak boleh otomatis mengulang POST.');
        }
    }

    public function test_connection_exception_is_ambiguous_and_does_not_leak_exception_text(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('sensitive diagnostic');
        });

        $this->assertSame(['outcome' => 'unknown'], $this->client()->create(self::REFERENCE, 150000));
        $this->assertSame(1, $calls);
    }

    public function test_mismatched_or_malformed_response_never_becomes_a_candidate(): void
    {
        $invalid = [
            ['business_id' => 'other-business'], ['reference_id' => 'another'], ['amount' => 150001],
            ['amount' => '150000'], ['currency' => 'USD'], ['country' => 'PH'], ['status' => 'COMPLETED'],
            ['session_type' => 'SAVE'], ['mode' => 'COMPONENTS'], ['payment_session_id' => ''],
            ['payment_link_url' => 'http://checkout.xendit.co/unsafe'],
            ['payment_link_url' => 'https://checkout.xendit.co.attacker.example/'],
            ['payment_link_url' => 'https://checkout.xendit.co@attacker.example/'],
            ['payment_link_url' => 'https://checkout.xendit.co:444/'],
            ['payment_link_url' => 'https://checkout.xendit.co/#fragment'],
            ['payment_link_url' => ['https://xen.to/test']],
        ];

        $body = $this->responseBody();
        Http::fake(function () use (&$body) {
            return Http::response($body, 201);
        });
        foreach ($invalid as $change) {
            $body = array_replace($this->responseBody(), $change);
            $this->assertSame(['outcome' => 'unknown'], $this->client()->create(self::REFERENCE, 150000));
        }
    }

    public function test_non_json_success_response_is_unknown(): void
    {
        Http::fake(['api.xendit.co/sessions' => Http::response('invalid-json', 201)]);
        $this->assertSame(['outcome' => 'unknown'], $this->client()->create(self::REFERENCE, 150000));
        Http::assertSentCount(1);
    }

    public function test_invalid_configuration_and_payload_fail_before_a_request(): void
    {
        Http::fake();
        try {
            new XenditSessionClient("bad\nkey", self::BUSINESS);
            $this->fail('Konfigurasi tidak valid harus ditolak.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringNotContainsString('bad', $e->getMessage());
        }
        try {
            $this->client()->create('invalid reference', 150000);
            $this->fail('Referensi tidak valid harus ditolak.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    public function test_debug_and_serialization_do_not_disclose_credentials(): void
    {
        $client = $this->client();
        $this->assertSame([], $client->__debugInfo());
        $this->expectException(\LogicException::class);
        serialize($client);
    }
}
