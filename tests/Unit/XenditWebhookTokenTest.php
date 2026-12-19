<?php

namespace Tests\Unit;

use App\Support\XenditWebhookToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class XenditWebhookTokenTest extends TestCase
{
    public function test_accepts_exactly_one_matching_nonempty_token(): void
    {
        $this->assertTrue(XenditWebhookToken::matches('test-token-123', ['test-token-123']));
        $this->assertTrue(XenditWebhookToken::matches('test-token-123', [4 => 'test-token-123']));
    }

    #[DataProvider('invalidTokens')]
    public function test_rejects_missing_incorrect_or_ambiguous_tokens(?string $expected, array $headers): void
    {
        $this->assertFalse(XenditWebhookToken::matches($expected, $headers));
    }

    public static function invalidTokens(): array
    {
        return [
            'no configured token' => [null, ['test-token-123']],
            'empty configured token' => ['', ['']],
            'missing header' => ['test-token-123', []],
            'empty header' => ['test-token-123', ['']],
            'wrong token' => ['test-token-123', ['other-token']],
            'different case' => ['test-token-123', ['TEST-token-123']],
            'whitespace' => ['test-token-123', [' test-token-123']],
            'comma merged headers' => ['test-token-123', ['test-token-123,test-token-123']],
            'multiple headers' => ['test-token-123', ['test-token-123', 'test-token-123']],
            'non-string header' => ['test-token-123', [123]],
            'nested header' => ['test-token-123', [['test-token-123']]],
            'oversized expected' => [str_repeat('a', 4097), [str_repeat('a', 4097)]],
            'oversized received' => ['test-token-123', [str_repeat('a', 4097)]],
        ];
    }
}
