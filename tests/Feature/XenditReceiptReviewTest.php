<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Models\RentalXenditAttempt;
use App\Models\RentalXenditReceipt;
use App\Models\RentalXenditWebhookEvent;
use App\Models\User;
use App\Services\XenditEventPairing;
use App\Services\XenditEventSweep;
use App\Services\XenditReceiptReview;
use App\Services\XenditWebhookInbox;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\InMemorySqliteGuard;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

/** Kandidat review serial pada SQLite in-memory, bukan dana atau row lock MariaDB. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class XenditReceiptReviewTest extends TestCase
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

    /** @return array{RentalXenditAttempt, int, int} */
    private function fixture(string $suffix = 'a', string $capture = 'cap-1', int $paymentAmount = 30000): array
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
            'rental_order_unit_id' => $unit->id, 'reference_id' => 'attempt-'.$suffix,
            'business_id' => 'biz-test', 'provider_session_id' => 'ps-'.$suffix,
            'environment' => 'test', 'currency' => 'IDR', 'amount' => 30000, 'state' => 'open',
        ])->save();
        $session = ['event' => 'payment_session.completed', 'business_id' => 'biz-test', 'data' => [
            'business_id' => 'biz-test', 'reference_id' => 'attempt-'.$suffix, 'payment_session_id' => 'ps-'.$suffix,
            'session_type' => 'PAY', 'mode' => 'PAYMENT_LINK', 'status' => 'COMPLETED', 'currency' => 'IDR',
            'country' => 'ID', 'amount' => 30000, 'payment_id' => 'py-'.$suffix, 'payment_request_id' => 'pr-'.$suffix,
        ]];
        $payment = ['event' => 'payment.capture', 'business_id' => 'biz-test', 'data' => [
            'business_id' => 'biz-test', 'payment_id' => 'py-'.$suffix, 'payment_request_id' => 'pr-'.$suffix,
            'type' => 'PAY', 'status' => 'SUCCEEDED', 'currency' => 'IDR', 'country' => 'ID',
            'request_amount' => $paymentAmount, 'capture_method' => 'AUTOMATIC',
            'captures' => [['capture_id' => $capture, 'capture_amount' => $paymentAmount]],
        ]];
        // Capture datang lebih dulu: urutan diterima tidak menentukan hasil.
        $paymentEvent = $this->receive($payment);
        $sessionEvent = $this->receive($session);

        return [$attempt, $sessionEvent, $paymentEvent];
    }

    private function receive(array $body): int
    {
        return app(XenditWebhookInbox::class)->receive(json_encode($body, JSON_THROW_ON_ERROR), 'biz-test', 'test-token', ['test-token'])['id'];
    }

    public function test_out_of_order_events_form_one_review_candidate_not_a_payment_or_cash_entry(): void
    {
        [$attempt, $session, $payment] = $this->fixture();
        $result = app(XenditReceiptReview::class)->match($attempt->id, $session, $payment);
        $this->assertFalse($result['duplicate']);
        $this->assertSame(0, DB::transactionLevel());
        $receipt = RentalXenditReceipt::findOrFail($result['id']);
        $this->assertSame('review', $receipt->state);
        $this->assertSame(30000, (int) $receipt->amount);
        $this->assertArrayNotHasKey('provider_payment_id', $receipt->toArray());
        $this->assertSame(1, $receipt->captures()->count());
        $this->assertSame('review', RentalXenditWebhookEvent::findOrFail($session)->state);
        $this->assertSame('review', RentalXenditWebhookEvent::findOrFail($payment)->state);
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('finance_entries', 0);
        $this->assertSame(0, RentalOrderUnit::findOrFail($attempt->rental_order_unit_id)->verifiedNet());
        $this->assertSame('open', $attempt->fresh()->state);
    }

    public function test_same_payment_and_captures_are_idempotent_in_serial_execution(): void
    {
        [$attempt, $session, $payment] = $this->fixture();
        $first = app(XenditReceiptReview::class)->match($attempt->id, $session, $payment);
        $second = app(XenditReceiptReview::class)->match($attempt->id, $session, $payment);
        $this->assertSame(['id' => $first['id'], 'duplicate' => true], $second);
        $this->assertDatabaseCount('rental_xendit_receipts', 1);
        $this->assertDatabaseCount('rental_xendit_receipt_captures', 1);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_differently_encoded_retry_deduplicates_by_payment_and_capture_identity(): void
    {
        [$attempt, $session, $payment] = $this->fixture();
        $first = app(XenditReceiptReview::class)->match($attempt->id, $session, $payment);
        $body = json_decode(RentalXenditWebhookEvent::findOrFail($payment)->payload, true, 64, JSON_THROW_ON_ERROR);
        $body['delivery_note'] = 'another delivery';
        $retry = $this->receive($body);
        $this->assertNotSame($payment, $retry);
        $this->assertSame(['id' => $first['id'], 'duplicate' => true], app(XenditReceiptReview::class)->match($attempt->id, $session, $retry));
        $this->assertSame('review', RentalXenditWebhookEvent::findOrFail($retry)->state);
        $this->assertDatabaseCount('rental_xendit_receipts', 1);
        $this->assertDatabaseCount('rental_xendit_receipt_captures', 1);
    }

    public function test_conflicting_event_for_existing_payment_is_held_without_new_record(): void
    {
        [$attempt, $session, $payment] = $this->fixture();
        app(XenditReceiptReview::class)->match($attempt->id, $session, $payment);
        $body = json_decode(RentalXenditWebhookEvent::findOrFail($payment)->payload, true, 64, JSON_THROW_ON_ERROR);
        $body['data']['captures'][0]['capture_id'] = 'cap-other';
        $conflicting = $this->receive($body);
        try {
            app(XenditReceiptReview::class)->match($attempt->id, $session, $conflicting);
            $this->fail('Capture berbeda untuk pembayaran yang sama harus ditahan.');
        } catch (DomainException) {
            $this->assertSame('received', RentalXenditWebhookEvent::findOrFail($conflicting)->state);
            $this->assertDatabaseCount('rental_xendit_receipts', 1);
            $this->assertDatabaseCount('rental_xendit_receipt_captures', 1);
        }
    }

    public function test_same_capture_cannot_be_attached_to_a_second_payment(): void
    {
        [$first, $firstSession, $firstPayment] = $this->fixture('a', 'cap-shared');
        [$second, $secondSession, $secondPayment] = $this->fixture('b', 'cap-shared');
        app(XenditReceiptReview::class)->match($first->id, $firstSession, $firstPayment);
        try {
            app(XenditReceiptReview::class)->match($second->id, $secondSession, $secondPayment);
            $this->fail('Capture yang telah tercatat tidak boleh dipakai ulang.');
        } catch (QueryException) {
            $this->assertDatabaseCount('rental_xendit_receipts', 1);
            $this->assertDatabaseCount('rental_xendit_receipt_captures', 1);
            $this->assertSame('received', RentalXenditWebhookEvent::findOrFail($secondSession)->state);
            $this->assertSame('received', RentalXenditWebhookEvent::findOrFail($secondPayment)->state);
        }
    }

    public function test_mismatched_amount_keeps_events_for_review_without_a_receipt(): void
    {
        [$attempt, $session, $payment] = $this->fixture('a', 'cap-1', 29999);
        try {
            app(XenditReceiptReview::class)->match($attempt->id, $session, $payment);
            $this->fail('Nominal yang berbeda tidak boleh dicocokkan.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_receipts', 0);
            $this->assertDatabaseCount('rental_payments', 0);
            $this->assertSame('received', RentalXenditWebhookEvent::findOrFail($session)->state);
        }
    }

    public function test_capture_insert_failure_rolls_back_receipt_and_event_states(): void
    {
        [$attempt, $session, $payment] = $this->fixture();
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        DB::statement("CREATE TEMP TRIGGER reject_xendit_capture BEFORE INSERT ON rental_xendit_receipt_captures BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            app(XenditReceiptReview::class)->match($attempt->id, $session, $payment);
            $this->fail('Kegagalan insert harus menggagalkan seluruh perubahan.');
        } catch (QueryException) {
            $this->assertDatabaseCount('rental_xendit_receipts', 0);
            $this->assertDatabaseCount('rental_xendit_receipt_captures', 0);
            $this->assertSame('received', RentalXenditWebhookEvent::findOrFail($session)->state);
            $this->assertSame('received', RentalXenditWebhookEvent::findOrFail($payment)->state);
        }
    }

    public function test_outer_transaction_is_rejected_before_matching(): void
    {
        [$attempt, $session, $payment] = $this->fixture();
        try {
            DB::transaction(fn () => app(XenditReceiptReview::class)->match($attempt->id, $session, $payment));
            $this->fail('Pemeriksaan harus memakai transaksi sendiri.');
        } catch (LogicException) {
            $this->assertDatabaseCount('rental_xendit_receipts', 0);
        }
    }

    public function test_indexed_pairing_finds_out_of_order_events_but_only_creates_review(): void
    {
        [$attempt, $session, $payment] = $this->fixture();
        $this->assertSame('attempt-a', RentalXenditWebhookEvent::findOrFail($session)->session_reference_id);
        $this->assertSame('py-a', RentalXenditWebhookEvent::findOrFail($payment)->provider_payment_id);
        $this->assertSame('matched', app(XenditEventPairing::class)->pair($payment));
        $this->assertSame('matched', app(XenditEventPairing::class)->pair($session));
        $this->assertDatabaseCount('rental_xendit_receipts', 1);
        $this->assertDatabaseCount('rental_xendit_receipt_captures', 1);
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('finance_entries', 0);
        $this->assertSame('open', $attempt->fresh()->state);
    }

    public function test_pairing_waits_for_counterpart_and_recovers_unknown_session_id_from_authenticated_events(): void
    {
        $orphan = $this->receive(['event' => 'payment.capture', 'business_id' => 'biz-test', 'data' => ['payment_id' => 'py-orphan']]);
        $this->assertSame('waiting', app(XenditEventPairing::class)->pair($orphan));
        // POST ambigu: respons sesi hilang sehingga ID sesi lokal kosong.
        // Pasangan event terautentikasi yang cocok ketat memulihkan ID sesi
        // itu tanpa POST ulang dan tanpa mencatat pembayaran/kas.
        [$attempt, $session, $payment] = $this->fixture();
        $attempt->forceFill(['provider_session_id' => null, 'checkout_url' => null, 'state' => 'unknown'])->save();
        $this->assertSame('matched', app(XenditEventPairing::class)->pair($payment));
        $fresh = $attempt->fresh();
        $this->assertSame('ps-a', $fresh->provider_session_id);
        $this->assertSame('open', $fresh->state);
        $this->assertDatabaseCount('rental_xendit_receipts', 1);
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_ambiguous_post_recovery_books_only_after_full_pair_and_booking_checks(): void
    {
        [$attempt, $session, $payment] = $this->fixture();
        $attempt->forceFill(['provider_session_id' => null, 'checkout_url' => null, 'state' => 'submitting'])->save();
        $this->assertSame('matched', app(XenditEventPairing::class)->pair($session));
        $receipt = RentalXenditReceipt::firstOrFail();
        config(['xendit.internal_booking_enabled' => true]);
        $booked = app(\App\Services\XenditReceiptBooking::class)->book((int) $receipt->id);
        $this->assertFalse($booked['duplicate']);
        $this->assertDatabaseCount('rental_payments', 1);
        $this->assertDatabaseCount('finance_entries', 1);
        $this->assertSame(30000, $attempt->fresh()->unit->verifiedNet());
    }

    public function test_session_only_completed_event_adopts_session_id_but_still_waits_for_capture(): void
    {
        [$attempt, $session, $payment] = $this->fixture();
        $attempt->forceFill(['provider_session_id' => null, 'checkout_url' => null, 'state' => 'unknown'])->save();
        // Sembunyikan capture dari pemindaian pasangan; completed tunggal yang
        // valid hanya boleh mengadopsi ID sesi, bukan membuat receipt.
        RentalXenditWebhookEvent::findOrFail($payment)->forceFill(['state' => 'processed'])->save();
        $this->assertSame('waiting', app(XenditEventPairing::class)->pair($session));
        $this->assertSame('ps-a', $attempt->fresh()->provider_session_id);
        $this->assertDatabaseCount('rental_xendit_receipts', 0);
        RentalXenditWebhookEvent::findOrFail($payment)->forceFill(['state' => 'received'])->save();
        $this->assertSame('matched', app(XenditEventPairing::class)->pair($payment));
        $this->assertDatabaseCount('rental_xendit_receipts', 1);
    }

    public function test_recovery_refuses_adoption_when_authenticated_evidence_disagrees_with_attempt(): void
    {
        // Nominal capture 29999 melawan upaya 30000: ID sesi tidak diadopsi.
        [$attempt, $session, $payment] = $this->fixture('a', 'cap-1', 29999);
        $attempt->forceFill(['provider_session_id' => null, 'checkout_url' => null, 'state' => 'unknown'])->save();
        $this->assertSame('held', app(XenditEventPairing::class)->pair($payment));
        $this->assertNull($attempt->fresh()->provider_session_id);
        $this->assertSame('unknown', $attempt->fresh()->state);
        $this->assertDatabaseCount('rental_xendit_receipts', 0);
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_expired_session_event_holds_attempt_for_review_without_releasing_capacity(): void
    {
        [$attempt] = $this->fixture();
        $expired = $this->receive(['event' => 'payment_session.expired', 'business_id' => 'biz-test', 'data' => [
            'business_id' => 'biz-test', 'reference_id' => 'attempt-a', 'payment_session_id' => 'ps-a',
            'session_type' => 'PAY', 'mode' => 'PAYMENT_LINK', 'status' => 'EXPIRED', 'currency' => 'IDR',
            'country' => 'ID', 'amount' => 30000,
        ]]);
        $this->assertSame('attempt-a', RentalXenditWebhookEvent::findOrFail($expired)->session_reference_id);
        $this->assertSame('matched', app(XenditEventPairing::class)->pair($expired));
        $this->assertSame('review', $attempt->fresh()->state);
        $this->assertSame('review', RentalXenditWebhookEvent::findOrFail($expired)->state);
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_expired_session_event_with_mismatched_amount_is_held_without_changing_attempt(): void
    {
        [$attempt] = $this->fixture();
        $expired = $this->receive(['event' => 'payment_session.expired', 'business_id' => 'biz-test', 'data' => [
            'business_id' => 'biz-test', 'reference_id' => 'attempt-a', 'payment_session_id' => 'ps-a',
            'session_type' => 'PAY', 'mode' => 'PAYMENT_LINK', 'status' => 'EXPIRED', 'currency' => 'IDR',
            'country' => 'ID', 'amount' => 29999,
        ]]);
        $this->assertSame('held', app(XenditEventPairing::class)->pair($expired));
        $this->assertSame('open', $attempt->fresh()->state);
        $this->assertSame('received', RentalXenditWebhookEvent::findOrFail($expired)->state);
    }

    public function test_pairing_holds_multiple_candidates_or_conflicting_amounts(): void
    {
        [$attempt, $session, $payment] = $this->fixture('a', 'cap-1', 29999);
        $this->assertSame('held', app(XenditEventPairing::class)->pair($session));
        $body = json_decode(RentalXenditWebhookEvent::findOrFail($payment)->payload, true, 64, JSON_THROW_ON_ERROR);
        $body['created'] = 'different-delivery';
        $retry = $this->receive($body);
        $this->assertSame('held', app(XenditEventPairing::class)->pair($session));
        $this->assertSame('received', RentalXenditWebhookEvent::findOrFail($retry)->state);
        $this->assertDatabaseCount('rental_xendit_receipts', 0);
    }

    public function test_pairing_holds_different_deliveries_on_the_seed_side_too(): void
    {
        [, $session, $payment] = $this->fixture();
        $body = json_decode(RentalXenditWebhookEvent::findOrFail($payment)->payload, true, 64, JSON_THROW_ON_ERROR);
        $body['data']['request_amount'] = 29999;
        $conflict = $this->receive($body);
        $pairing = app(XenditEventPairing::class);
        $this->assertSame('held', $pairing->pair($payment));
        $this->assertSame('held', $pairing->pair($conflict));
        $this->assertSame('held', $pairing->pair($session));
        $this->assertDatabaseCount('rental_xendit_receipts', 0);
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_unknown_or_malformed_index_fields_are_retained_without_automatic_pairing(): void
    {
        $id = $this->receive(['event' => 'payment.capture', 'business_id' => 'biz-test', 'data' => ['payment_id' => ['unexpected']]]);
        $event = RentalXenditWebhookEvent::findOrFail($id);
        $this->assertNull($event->provider_payment_id);
        $this->assertSame('held', app(XenditEventPairing::class)->pair($id));
        $this->assertSame('received', $event->fresh()->state);
        $this->assertArrayNotHasKey('provider_payment_id', $event->toArray());
        $this->assertDatabaseCount('rental_xendit_receipts', 0);
    }

    public function test_bounded_sweep_advances_past_waiting_events_and_wraps_for_retry(): void
    {
        $orphan = $this->receive(['event' => 'payment.capture', 'business_id' => 'biz-test', 'data' => ['payment_id' => 'py-orphan']]);
        [, $session, $payment] = $this->fixture();
        $sweep = app(XenditEventSweep::class);
        $this->assertSame(['scanned' => 1, 'matched' => 0, 'waiting' => 1, 'held' => 0, 'wrapped' => false], $sweep->run(1));
        $this->assertSame(['scanned' => 1, 'matched' => 1, 'waiting' => 0, 'held' => 0, 'wrapped' => false], $sweep->run(1));
        $this->assertSame(['scanned' => 0, 'matched' => 0, 'waiting' => 0, 'held' => 0, 'wrapped' => true], $sweep->run(1));
        $this->assertSame(['scanned' => 1, 'matched' => 0, 'waiting' => 1, 'held' => 0, 'wrapped' => false], $sweep->run(1));
        $this->assertSame('received', RentalXenditWebhookEvent::findOrFail($orphan)->state);
        $this->assertSame('review', RentalXenditWebhookEvent::findOrFail($session)->state);
        $this->assertSame('review', RentalXenditWebhookEvent::findOrFail($payment)->state);
        $this->assertDatabaseCount('rental_xendit_receipts', 1);
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_sweep_revisits_failed_batch_after_wrap_without_losing_events(): void
    {
        [, $session, $payment] = $this->fixture();
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        DB::statement("CREATE TEMP TRIGGER reject_sweep_receipt BEFORE INSERT ON rental_xendit_receipts BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $sweep = app(XenditEventSweep::class);
        try {
            $sweep->run(2);
            $this->fail('Kegagalan penyimpanan harus dilaporkan.');
        } catch (QueryException) {
            $this->assertSame('received', RentalXenditWebhookEvent::findOrFail($session)->state);
            $this->assertSame('received', RentalXenditWebhookEvent::findOrFail($payment)->state);
        }
        DB::statement('DROP TRIGGER reject_sweep_receipt');
        $this->assertTrue($sweep->run(2)['wrapped']);
        $this->assertSame(2, $sweep->run(2)['matched']);
        $this->assertDatabaseCount('rental_xendit_receipts', 1);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_sweep_rejects_outer_transaction_and_invalid_bounds(): void
    {
        $sweep = app(XenditEventSweep::class);
        foreach ([0, 101] as $limit) {
            try {
                $sweep->run($limit);
                $this->fail('Batas pemindaian tidak boleh diterima.');
            } catch (LogicException) {
                $this->assertSame(0, (int) DB::table('rental_xendit_pairing_cursors')->where('id', 1)->value('last_event_id'));
            }
        }
        try {
            DB::transaction(fn () => $sweep->run(1));
            $this->fail('Transaksi luar tidak boleh diterima.');
        } catch (LogicException) {
            $this->assertSame(0, (int) DB::table('rental_xendit_pairing_cursors')->where('id', 1)->value('last_event_id'));
        }
    }

    public function test_sweep_command_is_disabled_by_default_and_test_mode_pairs_without_exposing_payload(): void
    {
        [, $session, $payment] = $this->fixture();
        $this->assertSame(1, Artisan::call('xendit:sweep-review'));
        $this->assertSame('received', RentalXenditWebhookEvent::findOrFail($session)->state);
        config(['xendit.internal_worker_enabled' => true]);
        $this->assertSame(0, Artisan::call('xendit:sweep-review'));
        $this->assertStringContainsString('kandidat: 2', Artisan::output());
        $this->assertStringNotContainsString('py-a', Artisan::output());
        $this->assertSame('review', RentalXenditWebhookEvent::findOrFail($payment)->state);
        $this->assertDatabaseCount('rental_xendit_receipts', 1);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_sweep_command_returns_failure_without_exposing_exception_details(): void
    {
        $this->fixture();
        config(['xendit.internal_worker_enabled' => true]);
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        DB::statement("CREATE TEMP TRIGGER reject_sweep_command BEFORE INSERT ON rental_xendit_receipts BEGIN SELECT RAISE(ABORT, 'private-test-value'); END");
        $this->assertSame(1, Artisan::call('xendit:sweep-review'));
        $this->assertStringNotContainsString('private-test-value', Artisan::output());
        $this->assertDatabaseCount('rental_xendit_receipts', 0);
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_cursor_rollback_refuses_existing_event_history(): void
    {
        $this->receive(['event' => 'payment.capture', 'business_id' => 'biz-test', 'data' => ['payment_id' => 'py-orphan']]);
        $migration = require database_path('migrations/2026_12_07_000001_create_rental_xendit_pairing_cursor_table.php');
        try {
            $migration->down();
            $this->fail('Cursor tidak boleh dibuang saat ada riwayat event.');
        } catch (\RuntimeException) {
            $this->assertDatabaseCount('rental_xendit_pairing_cursors', 2);
            $this->assertDatabaseCount('rental_xendit_webhook_events', 1);
        }
    }

    public function test_admin_review_is_private_and_escapes_event_payload(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'customer']);
        $id = $this->receive(['event' => 'payment.capture', 'business_id' => 'biz-test', 'data' => [
            'payment_id' => 'py-orphan', 'note' => '<script>alert(123)</script>',
        ]]);
        $this->actingAs($admin)->get(route('admin.xendit.review'))->assertNotFound();
        config([
            'xendit.internal_customer_enabled' => true, 'xendit.internal_reservation_enabled' => true,
            'xendit.internal_dispatch_enabled' => true, 'xendit.internal_webhook_enabled' => true,
            'xendit.internal_worker_enabled' => true, 'xendit.internal_booking_enabled' => true,
            'xendit.internal_booking_worker_enabled' => true, 'xendit.internal_business_id' => 'biz-test',
            'xendit.internal_secret_key' => 'xnd_development_dummytestkey123456', 'xendit.internal_callback_token' => 'token-test',
        ]);
        $this->actingAs($customer)->get(route('admin.xendit.review'))->assertRedirect(route('customer.dashboard'));
        $this->actingAs($customer)->get(route('admin.xendit.event', $id))->assertRedirect(route('customer.dashboard'));
        $this->actingAs($admin)->get(route('admin.xendit.review'))->assertOk()->assertSee('Event belum dicocokkan');
        $response = $this->get(route('admin.xendit.event', $id));
        $response->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(123)</script>', false)
            ->assertDontSee('token-test');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_rollback_migration_refuses_existing_receipt_history(): void
    {
        [$attempt, $session, $payment] = $this->fixture();
        app(XenditReceiptReview::class)->match($attempt->id, $session, $payment);
        $migration = require database_path('migrations/2026_12_06_000001_create_rental_xendit_receipts_tables.php');
        try {
            $migration->down();
            $this->fail('Riwayat bukti tidak boleh dibuang.');
        } catch (\RuntimeException) {
            $this->assertDatabaseCount('rental_xendit_receipts', 1);
            $this->assertDatabaseCount('rental_xendit_receipt_captures', 1);
        }
    }
}
