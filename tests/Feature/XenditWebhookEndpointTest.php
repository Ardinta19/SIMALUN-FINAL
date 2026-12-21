<?php

namespace Tests\Feature;

use App\Models\RentalXenditWebhookEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\InMemorySqliteGuard;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

/** Endpoint hanya diuji dalam salinan SQLite; tidak ada provider sungguhan. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class XenditWebhookEndpointTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = DB::connection('sqlite');
        if (config('database.default') !== 'sqlite' || $connection->getDriverName() !== 'sqlite'
            || $connection->getDatabaseName() !== ':memory:' || $connection->transactionLevel() !== 1) {
            throw new LogicException('Transaksi tes bukan SQLite in-memory.');
        }
        InMemorySqliteGuard::assertSafe($connection->getPdo());
        $connection->commit();
        if ($connection->transactionLevel() !== 0 || $connection->getPdo()->inTransaction()) {
            throw new LogicException('Transaksi luar belum selesai.');
        }
        config(['app.key' => 'base64:'.base64_encode(str_repeat('K', 32)), 'app.cipher' => 'AES-256-CBC']);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
    }

    private function sendWebhook(string $body, ?string $token = 'token-test')
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($token !== null) {
            $server['HTTP_X_CALLBACK_TOKEN'] = $token;
        }

        return $this->call('POST', '/api/webhooks/xendit', [], [], [], $server, $body);
    }

    private function enableForTest(): void
    {
        config(['xendit.internal_webhook_enabled' => true, 'xendit.internal_business_id' => 'biz-test', 'xendit.internal_callback_token' => 'token-test']);
    }

    private function body(): string
    {
        return "{ \"event\": \"payment.capture\", \"business_id\": \"biz-test\", \"data\": {\"payment_id\":\"py-1\",\"customer_email\":\"private@example.test\"} }";
    }

    public function test_endpoint_is_closed_by_default_without_writing(): void
    {
        $this->sendWebhook($this->body())->assertStatus(503)->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseCount('rental_xendit_webhook_events', 0);
    }

    public function test_enabled_test_endpoint_commits_exact_encrypted_body_and_deduplicates_retry(): void
    {
        $this->enableForTest();
        $body = $this->body();
        $this->sendWebhook($body)->assertNoContent();
        $this->assertSame(0, DB::transactionLevel());
        $this->assertFalse(DB::connection()->getPdo()->inTransaction());
        $this->sendWebhook($body)->assertNoContent();
        $this->assertDatabaseCount('rental_xendit_webhook_events', 1);
        $event = RentalXenditWebhookEvent::firstOrFail();
        $this->assertSame($body, $event->payload);
        $this->assertSame('py-1', $event->provider_payment_id);
        $raw = DB::table('rental_xendit_webhook_events')->value('payload');
        $this->assertStringNotContainsString('private@example.test', $raw);
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_invalid_token_or_oversized_body_is_not_acknowledged(): void
    {
        $this->enableForTest();
        $this->sendWebhook($this->body(), null)->assertUnauthorized();
        $this->sendWebhook($this->body(), 'wrong-token')->assertUnauthorized();
        $this->sendWebhook(str_repeat('x', 65537))->assertBadRequest();
        $this->assertDatabaseCount('rental_xendit_webhook_events', 0);
    }

    public function test_authenticated_unrecognized_bodies_are_quarantined_before_acknowledgment(): void
    {
        $this->enableForTest();
        $this->sendWebhook(str_replace('biz-test', 'biz-other', $this->body()))->assertNoContent();
        $this->sendWebhook('{')->assertNoContent();
        $this->assertDatabaseCount('rental_xendit_webhook_events', 2);
        foreach (RentalXenditWebhookEvent::all() as $event) {
            $this->assertSame('__unclassified__', $event->event_name);
            $this->assertNull($event->provider_payment_id);
            $this->assertSame('received', $event->state);
        }
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_missing_configuration_fails_closed_without_disclosing_body(): void
    {
        config(['xendit.internal_webhook_enabled' => true]);
        $response = $this->sendWebhook($this->body());
        $response->assertStatus(503);
        $this->assertSame('', $response->getContent());
        $this->assertDatabaseCount('rental_xendit_webhook_events', 0);
    }

    public function test_database_failure_is_not_acknowledged(): void
    {
        $this->enableForTest();
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        DB::statement("CREATE TEMP TRIGGER reject_webhook_endpoint BEFORE INSERT ON rental_xendit_webhook_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $this->withoutExceptionHandling();
        try {
            $this->sendWebhook($this->body());
            $this->fail('Galat penyimpanan tidak boleh dianggap diterima.');
        } catch (QueryException) {
            $this->assertDatabaseCount('rental_xendit_webhook_events', 0);
            $this->assertSame(0, DB::transactionLevel());
        }
    }
}
