<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Models\RentalXenditAttempt;
use App\Models\RentalXenditWebhookEvent;
use App\Models\RentalPayment;
use App\Models\User;
use App\Services\XenditBookingSweep;
use App\Services\XenditReceiptReview;
use App\Services\XenditReceiptBooking;
use App\Services\XenditReservationProtection;
use App\Services\XenditWebhookInbox;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\InMemorySqliteGuard;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

/** Simulasi terisolasi, bukan dana atau jaminan konkurensi/provider nyata. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class XenditReceiptBookingTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::connection('sqlite');
        if (config('database.default') !== 'sqlite' || $db->getDriverName() !== 'sqlite'
            || $db->getDatabaseName() !== ':memory:' || $db->transactionLevel() !== 1) {
            throw new LogicException('Transaksi tes bukan SQLite in-memory.');
        }
        InMemorySqliteGuard::assertSafe($db->getPdo());
        $db->commit();
        if ($db->transactionLevel() !== 0 || $db->getPdo()->inTransaction()) {
            throw new LogicException('Transaksi luar belum selesai.');
        }
        config(['app.key' => 'base64:'.base64_encode(str_repeat('K', 32)), 'app.cipher' => 'AES-256-CBC']);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
    }

    public function test_forward_cursor_migration_preserves_existing_progress_and_restores_missing_row(): void
    {
        $migration = require database_path('migrations/2026_12_09_000001_add_rental_xendit_booking_cursor.php');
        $this->assertDatabaseHas('rental_xendit_pairing_cursors', ['id' => 1, 'last_event_id' => 0]);
        $this->assertDatabaseHas('rental_xendit_pairing_cursors', ['id' => 2, 'last_event_id' => 0]);
        DB::table('rental_xendit_pairing_cursors')->where('id', 2)->update(['last_event_id' => 42]);
        $migration->up();
        $migration->down();
        $this->assertDatabaseHas('rental_xendit_pairing_cursors', ['id' => 2, 'last_event_id' => 42]);
        DB::table('rental_xendit_pairing_cursors')->where('id', 2)->delete();
        $migration->up();
        $this->assertDatabaseHas('rental_xendit_pairing_cursors', ['id' => 2, 'last_event_id' => 0]);
        $this->assertDatabaseHas('rental_xendit_pairing_cursors', ['id' => 1, 'last_event_id' => 0]);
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

    private function receipt(): array
    {
        [$attempt, $session, $payment] = $this->fixture();
        $receipt = app(XenditReceiptReview::class)->match($attempt->id, $session, $payment);
        return [$attempt, $session, $payment, $receipt['id']];
    }

    public function test_booking_is_disabled_by_default(): void
    {
        [, , , $receipt] = $this->receipt();
        try {
            app(XenditReceiptBooking::class)->book($receipt);
            $this->fail('Pembukuan tidak boleh aktif secara default.');
        } catch (LogicException) {
            $this->assertDatabaseCount('rental_payments', 0);
            $this->assertDatabaseCount('finance_entries', 0);
        }
    }

    public function test_atomic_booking_is_idempotent_and_reservation_is_not_double_counted(): void
    {
        config(['xendit.internal_booking_enabled' => true]);
        [$attempt, , , $receipt] = $this->receipt();
        $service = app(XenditReceiptBooking::class);
        $first = $service->book($receipt);
        $this->assertFalse($first['duplicate']);
        $this->assertSame(['payment_id' => $first['payment_id'], 'duplicate' => true], $service->book($receipt));
        $this->assertDatabaseCount('rental_xendit_bookings', 1);
        $this->assertDatabaseCount('rental_payments', 1);
        $this->assertDatabaseCount('finance_entries', 1);
        $payment = RentalPayment::findOrFail($first['payment_id']);
        $this->assertTrue($payment->isXenditSystemPayment());
        $this->assertSame('verified', $payment->status);
        $this->assertSame(30000, $payment->amount);
        $unit = $payment->unit()->firstOrFail();
        $this->assertSame(30000, $unit->verifiedNet());
        $state = DB::transaction(fn () => app(XenditReservationProtection::class)->allocation($unit, 'payment'));
        $this->assertSame(['manual' => 30000, 'protected' => 30000, 'has_attempts' => true], $state);
        $unit->payments()->create(['amount' => 70000, 'proof_path' => 'manual', 'status' => 'pending', 'submitted_at' => now()]);
        $state = DB::transaction(fn () => app(XenditReservationProtection::class)->allocation($unit, 'payment'));
        $this->assertSame(100000, $state['protected']);
        $this->assertSame('open', $attempt->fresh()->state);
    }

    public function test_cancelled_due_or_hold_unit_remains_unbooked(): void
    {
        config(['xendit.internal_booking_enabled' => true]);
        [$attempt, , , $receipt] = $this->receipt();
        $unit = $attempt->unit()->firstOrFail();
        foreach ([['status' => 'cancelled'], ['status' => 'confirmed', 'payment_review_hold' => true],
            ['payment_review_hold' => false, 'starts_on' => now()->subDay()->toDateString()]] as $changes) {
            $unit->update($changes);
            try {
                app(XenditReceiptBooking::class)->book($receipt);
                $this->fail('Unit yang memerlukan peninjauan tidak boleh dibukukan otomatis.');
            } catch (DomainException) {
                $this->assertDatabaseCount('rental_xendit_bookings', 0);
                $this->assertDatabaseCount('rental_payments', 0);
            }
        }
    }

    public function test_changed_event_or_capture_does_not_book(): void
    {
        config(['xendit.internal_booking_enabled' => true]);
        [, $session, , $receipt] = $this->receipt();
        $event = RentalXenditWebhookEvent::findOrFail($session);
        $event->forceFill(['payload' => $event->payload.' '])->save();
        try {
            app(XenditReceiptBooking::class)->book($receipt);
            $this->fail('Body yang berbeda dari fingerprint tidak boleh dibukukan.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_bookings', 0);
            $this->assertDatabaseCount('rental_payments', 0);
            $this->assertDatabaseCount('finance_entries', 0);
        }
    }

    public function test_storage_failure_rolls_back_payment_and_cash_and_can_be_retried(): void
    {
        config(['xendit.internal_booking_enabled' => true]);
        [, , , $receipt] = $this->receipt();
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        DB::statement("CREATE TEMP TRIGGER reject_xendit_booking BEFORE INSERT ON rental_xendit_bookings BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            app(XenditReceiptBooking::class)->book($receipt);
            $this->fail('Kegagalan pembukuan harus rollback seluruh transaksi.');
        } catch (QueryException) {
            $this->assertDatabaseCount('rental_xendit_bookings', 0);
            $this->assertDatabaseCount('rental_payments', 0);
            $this->assertDatabaseCount('finance_entries', 0);
        }
        DB::statement('DROP TRIGGER reject_xendit_booking');
        $this->assertFalse(app(XenditReceiptBooking::class)->book($receipt)['duplicate']);
        $this->assertDatabaseCount('rental_xendit_bookings', 1);
        $this->assertDatabaseCount('rental_payments', 1);
        $this->assertDatabaseCount('finance_entries', 1);
    }

    public function test_corrupt_finance_link_fails_closed_in_capacity_and_duplicate_check(): void
    {
        config(['xendit.internal_booking_enabled' => true]);
        [$attempt, , , $receipt] = $this->receipt();
        $result = app(XenditReceiptBooking::class)->book($receipt);
        $payment = RentalPayment::findOrFail($result['payment_id']);
        DB::table('finance_entries')->where('id', $payment->finance_entry_id)->update(['amount' => 29999]);
        try {
            DB::transaction(fn () => app(XenditReservationProtection::class)->allocation($attempt->unit, 'payment'));
            $this->fail('Kas yang tidak cocok tidak boleh melepas reservasi.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('rental_xendit_bookings', 1);
        }
        try {
            app(XenditReceiptBooking::class)->book($receipt);
            $this->fail('Pembukuan duplikat yang rusak tidak boleh dianggap benar.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_payments', 1);
        }
    }

    public function test_xendit_payment_cannot_be_downloaded_or_corrected_as_manual_proof(): void
    {
        config(['xendit.internal_booking_enabled' => true]);
        [$attempt, , , $receipt] = $this->receipt();
        $result = app(XenditReceiptBooking::class)->book($receipt);
        $payment = RentalPayment::findOrFail($result['payment_id']);
        $customer = $attempt->unit->order->customer;
        $this->actingAs($customer)->get(route('rental.payment.proof', $payment))->assertNotFound();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.rental.payment.correct', $payment), [
            'expected_amount' => 30000, 'amount' => 25000, 'reason' => 'Uji',
        ])->assertSessionHasErrors('payment');
        $this->assertSame(30000, $payment->fresh()->amount);
        $this->assertDatabaseCount('rental_payment_corrections', 0);
    }

    public function test_manual_record_of_actual_refund_reduces_allocated_net_without_double_counting(): void
    {
        config(['xendit.internal_booking_enabled' => true]);
        [$attempt, , , $receipt] = $this->receipt();
        $result = app(XenditReceiptBooking::class)->book($receipt);
        $payment = RentalPayment::findOrFail($result['payment_id']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.rental.payment.refund', $payment), [
            'amount' => 10000, 'reason' => 'Pengembalian yang sudah dilakukan',
            'request_key' => (string) Str::uuid(), 'confirmed' => 1,
        ])->assertSessionHasNoErrors();
        $state = DB::transaction(fn () => app(XenditReservationProtection::class)->allocation($attempt->unit, 'payment'));
        $this->assertSame(20000, $state['protected']);
        $this->assertDatabaseCount('rental_payment_refunds', 1);
        $this->assertDatabaseCount('finance_entries', 2);
    }

    public function test_worker_advances_past_held_receipts_and_retries_after_wrap(): void
    {
        config(['xendit.internal_booking_enabled' => true, 'xendit.internal_booking_worker_enabled' => true]);
        [$held, $heldSession, $heldPayment] = $this->fixture('a', 'cap-a');
        [$good, $session, $payment] = $this->fixture('b', 'cap-b');
        app(XenditReceiptReview::class)->match($held->id, $heldSession, $heldPayment);
        app(XenditReceiptReview::class)->match($good->id, $session, $payment);
        $held->unit->update(['status' => 'cancelled']);
        $sweep = app(XenditBookingSweep::class);
        $this->assertSame(['scanned' => 1, 'booked' => 0, 'duplicate' => 0, 'held' => 1, 'wrapped' => false], $sweep->run(1));
        $this->assertSame(['scanned' => 1, 'booked' => 1, 'duplicate' => 0, 'held' => 0, 'wrapped' => false], $sweep->run(1));
        $this->assertTrue($sweep->run(1)['wrapped']);
        $this->assertSame(1, $sweep->run(1)['held']);
        $this->assertDatabaseCount('rental_xendit_bookings', 1);
        $this->assertDatabaseCount('rental_payments', 1);
        $this->assertDatabaseCount('finance_entries', 1);
    }

    public function test_booking_worker_retries_failed_database_transaction_after_wrap(): void
    {
        config(['xendit.internal_booking_enabled' => true, 'xendit.internal_booking_worker_enabled' => true]);
        $this->receipt();
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        DB::statement("CREATE TEMP TRIGGER reject_booking_sweep BEFORE INSERT ON rental_xendit_bookings BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $sweep = app(XenditBookingSweep::class);
        try { $sweep->run(1); $this->fail('Galat penyimpanan harus diteruskan.'); }
        catch (QueryException) {
            $this->assertDatabaseCount('rental_xendit_bookings', 0);
            $this->assertDatabaseCount('finance_entries', 0);
        }
        DB::statement('DROP TRIGGER reject_booking_sweep');
        $this->assertTrue($sweep->run(1)['wrapped']);
        $this->assertSame(1, $sweep->run(1)['booked']);
        $this->assertDatabaseCount('rental_xendit_bookings', 1);
        $this->assertDatabaseCount('finance_entries', 1);
    }

    public function test_booking_worker_is_disabled_by_default_and_requires_both_gates(): void
    {
        $this->receipt();
        $sweep = app(XenditBookingSweep::class);
        foreach ([[], ['xendit.internal_booking_enabled' => true]] as $values) {
            config($values);
            try { $sweep->run(); $this->fail('Pemindaian harus tertutup.'); }
            catch (LogicException) { $this->assertDatabaseCount('rental_payments', 0); }
        }
    }

    public function test_missing_booking_table_keeps_all_session_exposure_in_isolated_sqlite(): void
    {
        [$attempt] = $this->fixture();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        DB::statement('DROP TABLE rental_xendit_bookings');
        $state = DB::transaction(fn () => app(XenditReservationProtection::class)->allocation($attempt->unit, 'payment'));
        $this->assertSame(['manual' => 0, 'protected' => 30000, 'has_attempts' => true], $state);
    }

    public function test_outer_transaction_cannot_acknowledge_booking_before_commit(): void
    {
        config(['xendit.internal_booking_enabled' => true]);
        [, , , $receipt] = $this->receipt();
        try {
            DB::transaction(fn () => app(XenditReceiptBooking::class)->book($receipt));
            $this->fail('Transaksi luar tidak boleh diterima.');
        } catch (LogicException) {
            $this->assertDatabaseCount('rental_xendit_bookings', 0);
            $this->assertDatabaseCount('rental_payments', 0);
        }
    }
}
