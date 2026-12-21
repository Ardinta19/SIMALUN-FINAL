<?php

namespace Tests\Feature;

use App\Models\RentalXenditWebhookEvent;
use App\Services\XenditWebhookInbox;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\InMemorySqliteGuard;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

/** Menguji commit nyata hanya pada PDO SQLite in-memory terisolasi. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class XenditWebhookInboxTest extends TestCase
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

    private function body(string $event = 'payment_session.completed'): string
    {
        return json_encode([
            'event' => $event, 'business_id' => 'biz-test',
            'data' => ['reference_id' => 'test-reference', 'customer_email' => 'private@example.test'],
        ], JSON_THROW_ON_ERROR);
    }

    private function receive(string $body): array
    {
        return app(XenditWebhookInbox::class)->receive($body, 'biz-test', 'test-token', ['test-token']);
    }

    public function test_authenticated_event_is_committed_encrypted_and_not_a_payment(): void
    {
        $body = $this->body();
        $result = $this->receive($body);
        $this->assertFalse($result['duplicate']);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertFalse(DB::connection()->getPdo()->inTransaction());
        $event = RentalXenditWebhookEvent::findOrFail($result['id']);
        $raw = DB::table('rental_xendit_webhook_events')->where('id', $event->id)->value('payload');
        $this->assertIsString($raw);
        $this->assertStringNotContainsString('private@example.test', $raw);
        $this->assertNotSame($body, $raw);
        $this->assertSame($body, $event->payload);
        $this->assertSame('received', $event->state);
        $this->assertArrayNotHasKey('payload', $event->toArray());
        $this->assertArrayNotHasKey('business_id', $event->toArray());
        $this->assertArrayNotHasKey('body_sha256', $event->toArray());
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_identical_retry_is_deduplicated_without_resetting_review_state(): void
    {
        $first = $this->receive($this->body());
        RentalXenditWebhookEvent::whereKey($first['id'])->update(['state' => 'review']);
        $again = $this->receive($this->body());
        $this->assertSame(['id' => $first['id'], 'duplicate' => true], $again);
        $this->assertSame('review', RentalXenditWebhookEvent::findOrFail($first['id'])->state);
        $this->assertDatabaseCount('rental_xendit_webhook_events', 1);
    }

    public function test_changed_delivery_is_retained_separately_not_claimed_as_new_payment(): void
    {
        $first = $this->receive($this->body());
        $second = $this->receive($this->body().' ');
        $this->assertNotSame($first['id'], $second['id']);
        $this->assertFalse($second['duplicate']);
        $this->assertDatabaseCount('rental_xendit_webhook_events', 2);
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_invalid_authentication_never_writes_an_event(): void
    {
        foreach ([[], ['wrong'], ['test-token', 'test-token'], ['test-token, test-token']] as $headers) {
            try {
                app(XenditWebhookInbox::class)->receive($this->body(), 'biz-test', 'test-token', $headers);
                $this->fail('Token yang salah atau ambigu harus ditolak.');
            } catch (DomainException $error) {
                $this->assertStringNotContainsString('test-token', $error->getMessage());
            }
        }
        $this->assertDatabaseCount('rental_xendit_webhook_events', 0);
    }

    public function test_authenticated_unrecognized_payloads_are_quarantined_not_lost(): void
    {
        $bodies = ['', '{', '[]', '{}', '{"event":"payment.capture","business_id":"other","data":{"payment_id":"py-1"}}',
            '{"event":"BAD NAME","business_id":"biz-test"}', "\xffinvalid-utf8"];
        foreach ($bodies as $body) {
            $result = $this->receive($body);
            $event = RentalXenditWebhookEvent::findOrFail($result['id']);
            $this->assertSame($body, $event->payload);
            $this->assertSame('__unclassified__', $event->event_name);
            $this->assertNull($event->provider_payment_id);
            $this->assertNull($event->session_reference_id);
            $this->assertSame('received', $event->state);
        }
        $this->assertDatabaseCount('rental_xendit_webhook_events', count($bodies));
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_oversized_body_or_invalid_expected_account_is_rejected_without_writing(): void
    {
        foreach ([[str_repeat('x', XenditWebhookInbox::MAX_BODY_BYTES + 1), 'biz-test'], [$this->body(), 'invalid account']] as [$body, $business]) {
            try {
                app(XenditWebhookInbox::class)->receive($body, $business, 'test-token', ['test-token']);
                $this->fail('Ukuran atau akun konfigurasi tidak valid harus ditolak.');
            } catch (DomainException) {
                $this->assertDatabaseCount('rental_xendit_webhook_events', 0);
            }
        }
    }

    public function test_inbox_refuses_outer_transaction_before_writing(): void
    {
        try {
            DB::transaction(fn () => $this->receive($this->body()));
            $this->fail('Tidak boleh melaporkan sukses sebelum transaksi luar commit.');
        } catch (LogicException) {
            $this->assertDatabaseCount('rental_xendit_webhook_events', 0);
        }
    }

    public function test_database_insert_error_rolls_back_and_is_not_acknowledged(): void
    {
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        DB::statement("CREATE TEMP TRIGGER reject_xendit_event BEFORE INSERT ON rental_xendit_webhook_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            $this->receive($this->body());
            $this->fail('Kegagalan penyimpanan harus diteruskan.');
        } catch (QueryException) {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertDatabaseCount('rental_xendit_webhook_events', 0);
        }
    }

    public function test_fingerprint_pointing_to_different_body_is_not_accepted_as_duplicate(): void
    {
        $first = $this->receive($this->body('payment.capture'));
        $target = $this->body();
        DB::table('rental_xendit_webhook_events')->where('id', $first['id'])->update(['body_sha256' => hash('sha256', $target)]);
        try {
            $this->receive($target);
            $this->fail('Data fingerprint yang rusak tidak boleh dianggap duplikat.');
        } catch (QueryException) {
            $this->assertSame($this->body('payment.capture'), RentalXenditWebhookEvent::findOrFail($first['id'])->payload);
            $this->assertDatabaseCount('rental_xendit_webhook_events', 1);
        }
    }

    public function test_migration_rollback_rethrows_permission_error_instead_of_dropping(): void
    {
        DB::connection()->beforeExecuting(static function (string $query): void {
            if (str_contains(strtolower($query), 'select exists(select * from "rental_xendit_webhook_events"')) {
                $previous = new PDOException('access denied');
                $previous->errorInfo = ['42000', 1142, 'SELECT denied'];
                throw new QueryException('sqlite', $query, [], $previous);
            }
        });
        $migration = require database_path('migrations/2026_12_05_000001_create_rental_xendit_webhook_events_table.php');
        try {
            $migration->down();
            $this->fail('Kegagalan akses tidak boleh dianggap tabel hilang.');
        } catch (QueryException) {
            $this->assertTrue(Schema::hasTable('rental_xendit_webhook_events'));
        }
    }

    public function test_migration_rollback_of_missing_table_is_safe_only_in_isolated_sqlite(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        Schema::dropIfExists('rental_xendit_webhook_events');
        $migration = require database_path('migrations/2026_12_05_000001_create_rental_xendit_webhook_events_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('rental_xendit_webhook_events'));
    }

    public function test_migration_rollback_refuses_to_discard_recorded_events(): void
    {
        $this->receive($this->body());
        $migration = require database_path('migrations/2026_12_05_000001_create_rental_xendit_webhook_events_table.php');
        try {
            $migration->down();
            $this->fail('Riwayat event tidak boleh hilang oleh rollback.');
        } catch (\RuntimeException) {
            $this->assertDatabaseCount('rental_xendit_webhook_events', 1);
        }
    }
}
