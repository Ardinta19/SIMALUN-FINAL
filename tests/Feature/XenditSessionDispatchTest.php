<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Models\RentalXenditAttempt;
use App\Models\User;
use App\Services\XenditSessionDispatch;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\InMemorySqliteGuard;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

/** Fake HTTP dan SQLite serial saja; bukan Xendit nyata atau lock MariaDB. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class XenditSessionDispatchTest extends TestCase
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
        Http::preventStrayRequests();
    }

    private function attempt(): RentalXenditAttempt
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $category = RentalCategory::create(['name' => 'Uji-'.Str::uuid()]);
        $product = RentalProduct::create(['rental_category_id' => $category->id, 'name' => 'Papan', 'base_price' => 100000, 'price_unit' => 'day', 'stock' => 1]);
        $order = RentalOrder::create(['reference' => (string) Str::uuid(), 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay()]);
        $unit = $order->units()->create([
            'rental_product_id' => $product->id, 'product_name' => 'Papan', 'unit_price' => 100000,
            'price_unit' => 'day', 'rental_amount' => 100000, 'starts_on' => now()->addDays(5),
            'event_on' => now()->addDays(5), 'ends_on' => now()->addDays(5), 'recipient_name' => 'Penerima',
            'greeting' => 'Selamat', 'delivery_method' => 'pickup', 'return_method' => 'dropoff', 'status' => 'confirmed',
        ]);
        $attempt = new RentalXenditAttempt;
        $attempt->forceFill([
            'rental_order_unit_id' => $unit->id, 'reference_id' => 'attempt-test',
            'business_id' => 'biz-test', 'provider_session_id' => null,
            'environment' => 'test', 'currency' => 'IDR', 'amount' => 30000, 'state' => 'reserved',
        ])->save();

        return $attempt;
    }

    private function clientResponse(): array
    {
        return [
            'payment_session_id' => 'ps-test', 'reference_id' => 'attempt-test', 'business_id' => 'biz-test',
            'amount' => 30000, 'currency' => 'IDR', 'country' => 'ID', 'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK', 'status' => 'ACTIVE',
            'payment_link_url' => 'https://checkout-staging.xendit.co/sessions/test',
        ];
    }

    public function test_flag_is_off_by_default_and_does_not_write_or_send(): void
    {
        $attempt = $this->attempt();
        Http::fake();
        try {
            app(XenditSessionDispatch::class)->dispatch($attempt->id, 'biz-test', 'dummy-test-key');
            $this->fail('Dispatch tidak boleh aktif secara default.');
        } catch (LogicException) {
            $this->assertSame('reserved', $attempt->fresh()->state);
            Http::assertNothingSent();
        }
    }

    public function test_claim_commits_before_single_request_and_stores_encrypted_candidate(): void
    {
        config(['xendit.internal_dispatch_enabled' => true]);
        $attempt = $this->attempt();
        $inside = null;
        Http::fake(function (Request $request) use ($attempt, &$inside) {
            $inside = [DB::transactionLevel(), DB::connection()->getPdo()->inTransaction(), $attempt->fresh()->state];
            return Http::response($this->clientResponse(), 201);
        });
        $service = app(XenditSessionDispatch::class);
        $this->assertSame('open', $service->dispatch($attempt->id, 'biz-test', 'dummy-test-key'));
        $this->assertSame([0, false, 'submitting'], $inside);
        $attempt->refresh();
        $this->assertSame('open', $attempt->state);
        $this->assertSame('ps-test', $attempt->provider_session_id);
        $this->assertSame('https://checkout-staging.xendit.co/sessions/test', $attempt->checkout_url);
        $this->assertNotSame($attempt->checkout_url, DB::table('rental_xendit_attempts')->where('id', $attempt->id)->value('checkout_url'));
        $this->assertSame('held', $service->dispatch($attempt->id, 'biz-test', 'dummy-test-key'));
        Http::assertSentCount(1);
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_overlapping_dispatch_while_first_request_is_in_flight_does_not_send_a_second_post(): void
    {
        config(['xendit.internal_dispatch_enabled' => true]);
        $attempt = $this->attempt();
        $second = null;
        Http::fake(function () use ($attempt, &$second) {
            $second = app(XenditSessionDispatch::class)->dispatch($attempt->id, 'biz-test', 'dummy-test-key');
            return Http::response($this->clientResponse(), 201);
        });
        $this->assertSame('open', app(XenditSessionDispatch::class)->dispatch($attempt->id, 'biz-test', 'dummy-test-key'));
        $this->assertSame('held', $second);
        Http::assertSentCount(1);
    }

    public function test_unknown_response_is_held_and_never_automatically_retried(): void
    {
        config(['xendit.internal_dispatch_enabled' => true]);
        $attempt = $this->attempt();
        Http::fake(['api.xendit.co/sessions' => Http::response(['error' => 'ambiguous'], 500)]);
        $service = app(XenditSessionDispatch::class);
        $this->assertSame('unknown', $service->dispatch($attempt->id, 'biz-test', 'dummy-test-key'));
        $this->assertSame('unknown', $attempt->fresh()->state);
        $this->assertSame('held', $service->dispatch($attempt->id, 'biz-test', 'dummy-test-key'));
        Http::assertSentCount(1);
    }

    public function test_response_persistence_failure_leaves_submitting_and_never_retries(): void
    {
        config(['xendit.internal_dispatch_enabled' => true]);
        $attempt = $this->attempt();
        Http::fake(fn () => Http::response($this->clientResponse(), 201));
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        DB::statement("CREATE TEMP TRIGGER reject_xendit_open BEFORE UPDATE ON rental_xendit_attempts WHEN NEW.state = 'open' BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $service = app(XenditSessionDispatch::class);
        try {
            $service->dispatch($attempt->id, 'biz-test', 'dummy-test-key');
            $this->fail('Kegagalan simpan harus dilaporkan.');
        } catch (QueryException) {
            $this->assertSame('submitting', $attempt->fresh()->state);
            $this->assertSame('held', $service->dispatch($attempt->id, 'biz-test', 'dummy-test-key'));
            Http::assertSentCount(1);
        }
    }

    public function test_unit_changed_during_request_keeps_session_in_review_not_open(): void
    {
        config(['xendit.internal_dispatch_enabled' => true]);
        $attempt = $this->attempt();
        Http::fake(function () use ($attempt) {
            RentalOrderUnit::whereKey($attempt->rental_order_unit_id)->update(['status' => 'cancelled']);
            return Http::response($this->clientResponse(), 201);
        });
        $this->assertSame('held', app(XenditSessionDispatch::class)->dispatch($attempt->id, 'biz-test', 'dummy-test-key'));
        $this->assertSame('review', $attempt->fresh()->state);
        $this->assertSame('ps-test', $attempt->fresh()->provider_session_id);
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_customer_deactivated_during_request_holds_candidate_for_review(): void
    {
        config(['xendit.internal_dispatch_enabled' => true]);
        $attempt = $this->attempt();
        $ownerId = RentalOrderUnit::findOrFail($attempt->rental_order_unit_id)->order->customer_id;
        Http::fake(function () use ($ownerId) {
            User::whereKey($ownerId)->update(['is_active' => false]);
            return Http::response($this->clientResponse(), 201);
        });
        $this->assertSame('held', app(XenditSessionDispatch::class)->dispatch($attempt->id, 'biz-test', 'dummy-test-key'));
        $this->assertSame('review', $attempt->fresh()->state);
        $this->assertSame('ps-test', $attempt->fresh()->provider_session_id);
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_conflicting_manual_payment_arriving_during_request_holds_candidate_for_review(): void
    {
        config(['xendit.internal_dispatch_enabled' => true]);
        $attempt = $this->attempt();
        Http::fake(function () use ($attempt) {
            RentalOrderUnit::findOrFail($attempt->rental_order_unit_id)->payments()->create([
                'amount' => 90000, 'proof_path' => 'test-placeholder', 'status' => 'pending', 'submitted_at' => now(),
            ]);
            return Http::response($this->clientResponse(), 201);
        });
        $this->assertSame('held', app(XenditSessionDispatch::class)->dispatch($attempt->id, 'biz-test', 'dummy-test-key'));
        $this->assertSame('review', $attempt->fresh()->state);
        $this->assertSame('ps-test', $attempt->fresh()->provider_session_id);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_another_attempt_created_during_request_holds_candidate_for_review(): void
    {
        config(['xendit.internal_dispatch_enabled' => true]);
        $attempt = $this->attempt();
        Http::fake(function () use ($attempt) {
            $other = new RentalXenditAttempt;
            $other->forceFill([
                'rental_order_unit_id' => $attempt->rental_order_unit_id, 'reference_id' => 'attempt-other',
                'business_id' => 'biz-test', 'environment' => 'test', 'currency' => 'IDR',
                'amount' => 30000, 'state' => 'reserved',
            ])->save();
            return Http::response($this->clientResponse(), 201);
        });
        $this->assertSame('held', app(XenditSessionDispatch::class)->dispatch($attempt->id, 'biz-test', 'dummy-test-key'));
        $this->assertSame('review', $attempt->fresh()->state);
        $this->assertSame('ps-test', $attempt->fresh()->provider_session_id);
        $this->assertDatabaseCount('rental_xendit_attempts', 2);
    }

    public function test_first_reservation_below_deposit_is_not_dispatched(): void
    {
        config(['xendit.internal_dispatch_enabled' => true]);
        $attempt = $this->attempt();
        $attempt->forceFill(['amount' => 20000])->save();
        Http::fake();
        try {
            app(XenditSessionDispatch::class)->dispatch($attempt->id, 'biz-test', 'dummy-test-key');
            $this->fail('Nominal di bawah DP tidak boleh dikirim.');
        } catch (DomainException) {
            $this->assertSame('reserved', $attempt->fresh()->state);
            Http::assertNothingSent();
        }
    }

    public function test_invalid_business_and_outer_transaction_never_send(): void
    {
        config(['xendit.internal_dispatch_enabled' => true]);
        $attempt = $this->attempt();
        Http::fake();
        try {
            app(XenditSessionDispatch::class)->dispatch($attempt->id, 'wrong-business', 'dummy-test-key');
            $this->fail('Akun berbeda harus ditolak.');
        } catch (DomainException) {
            $this->assertSame('reserved', $attempt->fresh()->state);
        }
        try {
            DB::transaction(fn () => app(XenditSessionDispatch::class)->dispatch($attempt->id, 'biz-test', 'dummy-test-key'));
            $this->fail('Transaksi luar harus ditolak.');
        } catch (LogicException) {
            $this->assertSame('reserved', $attempt->fresh()->state);
        }
        Http::assertNothingSent();
    }
}
