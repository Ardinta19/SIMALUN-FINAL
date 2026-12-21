<?php

namespace Tests\Feature;

use App\Models\FinanceEntry;
use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Models\RentalXenditAttempt;
use App\Models\User;
use App\Models\Voucher;
use App\Services\ExpireRentalPayments;
use App\Services\XenditReservationProtection;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Mockery;
use PDOException;
use Tests\Support\InMemorySqliteGuard;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

/** Hanya SQLite in-memory; tidak membuktikan locking atau snapshot MariaDB. */
class XenditReservationProtectionTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    /** @return array{User, User, RentalOrder, RentalOrderUnit} */
    private function fixture(array $unitChanges = []): array
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->admin()->create();
        $category = RentalCategory::create(['name' => 'Uji-'.Str::uuid()]);
        $product = RentalProduct::create(['rental_category_id' => $category->id, 'name' => 'Papan', 'base_price' => 100000, 'price_unit' => 'day', 'stock' => 3]);
        $order = RentalOrder::create(['reference' => (string) Str::uuid(), 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay()]);
        $unit = $order->units()->create(array_merge([
            'rental_product_id' => $product->id, 'product_name' => 'Papan', 'unit_price' => 100000,
            'price_unit' => 'day', 'rental_amount' => 100000, 'starts_on' => now()->addDays(3),
            'event_on' => now()->addDays(3), 'ends_on' => now()->addDays(3), 'recipient_name' => 'Uji',
            'greeting' => 'Selamat', 'delivery_method' => 'pickup', 'return_method' => 'dropoff',
            'status' => 'confirmed', 'progress' => 'waiting',
        ], $unitChanges));

        return [$customer, $admin, $order, $unit];
    }

    private function attempt(RentalOrderUnit $unit, int $amount, string $state = 'reserved'): RentalXenditAttempt
    {
        $attempt = new RentalXenditAttempt;
        $attempt->forceFill([
            'rental_order_unit_id' => $unit->id, 'reference_id' => 'test-'.(string) Str::uuid(),
            'business_id' => 'biz-test', 'environment' => 'test', 'currency' => 'IDR',
            'amount' => $amount, 'state' => $state,
        ])->save();

        return $attempt;
    }

    public function test_allocation_combines_manual_and_all_attempts_and_keeps_closed(): void
    {
        [, , , $unit] = $this->fixture();
        $unit->payments()->create(['amount' => 30000, 'status' => 'pending', 'proof_path' => 'test-only', 'submitted_at' => now()]);
        $this->attempt($unit, 20000, 'unknown');
        $this->attempt($unit, 10000, 'closed');
        $snapshot = app(XenditReservationProtection::class)->allocation($unit, 'payment');
        $this->assertSame(['manual' => 30000, 'protected' => 60000, 'has_attempts' => true], $snapshot);
    }

    public function test_inconsistent_history_is_rejected_instead_of_silently_releasing_capacity(): void
    {
        [, , , $unit] = $this->fixture();
        $attempt = $this->attempt($unit, 60000);
        $unit->payments()->create(['amount' => 50000, 'status' => 'pending', 'proof_path' => 'test-only', 'submitted_at' => now()]);
        try {
            app(XenditReservationProtection::class)->allocation($unit, 'payment');
            $this->fail('Jumlah terikat melebihi tagihan harus ditahan.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('payment', $error->errors());
        }
        $this->assertSame('reserved', $attempt->fresh()->state);
        $this->assertSame(50000, $unit->allocatedNet());
    }

    public function test_corrupt_attempt_amount_fails_closed_without_changing_payments(): void
    {
        [, , , $unit] = $this->fixture();
        $attempt = $this->attempt($unit, 30000);
        DB::table('rental_xendit_attempts')->where('id', $attempt->id)->update(['amount' => '123abc']);
        try {
            app(XenditReservationProtection::class)->allocation($unit, 'payment');
            $this->fail('Nominal upaya rusak harus ditolak.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('payment', $error->errors());
        }
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_unit_on_another_connection_is_rejected_before_session_query(): void
    {
        [, , , $unit] = $this->fixture();
        $unit->setConnection('not-the-default-connection');
        $this->expectException(LogicException::class);
        app(XenditReservationProtection::class)->allocation($unit, 'payment');
    }

    public function test_database_error_other_than_missing_table_is_not_treated_as_no_attempts(): void
    {
        [, , , $unit] = $this->fixture();
        DB::connection()->beforeExecuting(static function (string $query): void {
            if (str_contains($query, 'rental_xendit_attempts')) {
                $previous = new PDOException('access denied');
                $previous->errorInfo = ['42000', 1142, 'SELECT denied'];
                throw new QueryException('sqlite', $query, [], $previous);
            }
        });
        $this->expectException(QueryException::class);
        app(XenditReservationProtection::class)->allocation($unit, 'payment');
    }

    public function test_fallback_without_attempt_table_keeps_existing_manual_allocation(): void
    {
        [, , , $unit] = $this->fixture();
        $unit->payments()->create(['amount' => 30000, 'status' => 'pending', 'proof_path' => 'test-only', 'submitted_at' => now()]);
        // DDL hanya dalam PDO SQLite in-memory yang dijaga dan transaksional.
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        $this->assertTrue(DB::connection()->getPdo()->inTransaction());
        Schema::dropIfExists('rental_xendit_attempts');
        $this->assertSame(['manual' => 30000, 'protected' => 30000, 'has_attempts' => false], app(XenditReservationProtection::class)->allocation($unit, 'payment'));
    }

    public function test_manual_submission_respects_session_capacity_and_first_payment_dp(): void
    {
        [$customer, , , $unit] = $this->fixture();
        $this->attempt($unit, 60000, 'unknown');
        // Adapter palsu: tes tidak menghapus atau menulis storage pengguna.
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('putFileAs')->times(3)->andReturn('test-only-proof');
        $disk->shouldReceive('delete')->twice()->with('test-only-proof')->andReturn(true);
        Storage::set('local', $disk);
        $url = route('rental.payment.store', $unit);
        $this->actingAs($customer)->post($url, ['amount' => 40001, 'proof' => UploadedFile::fake()->image('proof.jpg')])->assertSessionHasErrors('amount');
        $this->post($url, ['amount' => 1, 'proof' => UploadedFile::fake()->image('proof.jpg')])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('rental_payments', 0);
        $this->post($url, ['amount' => 40000, 'proof' => UploadedFile::fake()->image('proof.jpg')])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('rental_payments', 1);
        $this->assertSame(40000, $unit->allocatedNet());
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_manual_verification_preserves_a_conflicting_pending_proof_for_review(): void
    {
        [, $admin, , $unit] = $this->fixture();
        $payment = $unit->payments()->create(['amount' => 50000, 'status' => 'pending', 'proof_path' => 'test-only', 'submitted_at' => now()]);
        $this->attempt($unit, 60000, 'unknown');
        $this->actingAs($admin)->post(route('admin.rental.payment.verify', $payment))->assertSessionHasErrors('payment');
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_manual_verification_allowed_when_existing_capacity_is_consistent(): void
    {
        [, $admin, , $unit] = $this->fixture();
        $payment = $unit->payments()->create(['amount' => 40000, 'status' => 'pending', 'proof_path' => 'test-only', 'submitted_at' => now()]);
        $this->attempt($unit, 60000, 'open');
        $this->actingAs($admin)->post(route('admin.rental.payment.verify', $payment))->assertSessionHasNoErrors();
        $this->assertSame('verified', $payment->fresh()->status);
        $this->assertDatabaseCount('finance_entries', 1);
    }

    public function test_correction_respects_session_and_can_reduce_manual_allocation(): void
    {
        [, $admin, , $unit] = $this->fixture();
        $payment = $unit->payments()->create(['amount' => 40000, 'status' => 'pending', 'proof_path' => 'test-only', 'submitted_at' => now()]);
        $this->actingAs($admin)->post(route('admin.rental.payment.verify', $payment))->assertSessionHasNoErrors();
        $this->attempt($unit, 50000, 'unknown');
        $url = route('admin.rental.payment.correct', $payment);
        $this->post($url, ['expected_amount' => 40000, 'amount' => 60000, 'reason' => 'Uji'])->assertSessionHasErrors('payment');
        $this->assertSame(40000, (int) $payment->fresh()->amount);
        $this->post($url, ['expected_amount' => 40000, 'amount' => 30000, 'reason' => 'Uji'])->assertSessionHasNoErrors();
        $this->assertSame(30000, (int) $payment->fresh()->amount);
        $this->assertSame(30000, (int) FinanceEntry::findOrFail($payment->fresh()->finance_entry_id)->amount);
    }

    public function test_manual_refund_and_rejection_do_not_release_gateway_exposure(): void
    {
        [, $admin, , $unit] = $this->fixture();
        $payment = $unit->payments()->create(['amount' => 40000, 'status' => 'pending', 'proof_path' => 'test-only', 'submitted_at' => now()]);
        $this->actingAs($admin)->post(route('admin.rental.payment.verify', $payment))->assertSessionHasNoErrors();
        $this->attempt($unit, 60000, 'unknown');
        $this->post(route('admin.rental.payment.refund', $payment), [
            'amount' => 10000, 'reason' => 'Uji', 'request_key' => (string) Str::uuid(), 'confirmed' => 1,
        ])->assertSessionHasNoErrors();
        $snapshot = app(XenditReservationProtection::class)->allocation($unit, 'payment');
        $this->assertSame(['manual' => 30000, 'protected' => 90000, 'has_attempts' => true], $snapshot);
        $this->assertDatabaseCount('rental_payment_refunds', 1);
        $this->assertDatabaseCount('finance_entries', 2);
    }

    public function test_rejecting_manual_proof_does_not_release_session(): void
    {
        [, $admin, , $unit] = $this->fixture();
        $payment = $unit->payments()->create(['amount' => 40000, 'status' => 'pending', 'proof_path' => 'test-only', 'submitted_at' => now()]);
        $this->attempt($unit, 60000, 'unknown');
        $this->actingAs($admin)->post(route('admin.rental.payment.reject', $payment), ['reason' => 'Uji'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $payment->fresh()->status);
        $this->assertSame(['manual' => 0, 'protected' => 60000, 'has_attempts' => true], app(XenditReservationProtection::class)->allocation($unit, 'payment'));
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_transport_redistribution_preserves_session_unit_discount(): void
    {
        [$customer, , $order, $first] = $this->fixture(['discount_amount' => 10000]);
        $voucher = Voucher::create(['code' => 'UJIX10', 'description' => 'Voucher uji', 'type' => 'percent', 'value' => 10, 'scope' => Voucher::SCOPE_RENTAL_TRANSPORT]);
        $order->update(['voucher_id' => $voucher->id, 'voucher_code' => $voucher->code, 'discount_amount' => 20000]);
        $order->voucherUsage()->create(['voucher_id' => $voucher->id, 'customer_id' => $customer->id, 'discount_amount' => 20000]);
        $second = $order->units()->create([
            'rental_product_id' => $first->rental_product_id, 'product_name' => 'Papan', 'unit_price' => 100000,
            'price_unit' => 'day', 'rental_amount' => 100000, 'starts_on' => now()->addDays(3),
            'event_on' => now()->addDays(3), 'ends_on' => now()->addDays(3), 'recipient_name' => 'Uji',
            'greeting' => 'Selamat', 'delivery_method' => 'delivery', 'delivery_address' => 'Alamat',
            'return_method' => 'dropoff', 'status' => 'confirmed', 'discount_amount' => 10000,
            'transport_quote' => 100000, 'transport_quote_version' => 1,
        ]);
        $this->attempt($first, 90000, 'unknown');
        $this->actingAs($customer)->post(route('rental.transport.approve', $second), ['version' => 1])->assertSessionHasNoErrors();
        $this->assertSame(10000, (int) $first->fresh()->discount_amount);
        $this->assertSame(20000, (int) $second->fresh()->discount_amount);
        $this->assertSame(30000, (int) $order->fresh()->discount_amount);
        $this->assertSame(30000, (int) $order->voucherUsage()->firstOrFail()->discount_amount);
        $this->assertSame(90000, $first->fresh()->payableAmount());
    }

    public function test_transport_redistribution_rolls_back_if_discount_cannot_fit(): void
    {
        [$customer, , $order, $first] = $this->fixture(['discount_amount' => 10000]);
        $voucher = Voucher::create(['code' => 'UJIX100', 'description' => 'Voucher uji', 'type' => 'percent', 'value' => 100, 'scope' => Voucher::SCOPE_RENTAL_TRANSPORT]);
        $order->update(['voucher_id' => $voucher->id, 'voucher_code' => $voucher->code, 'discount_amount' => 20000]);
        $order->voucherUsage()->create(['voucher_id' => $voucher->id, 'customer_id' => $customer->id, 'discount_amount' => 20000]);
        $second = $order->units()->create([
            'rental_product_id' => $first->rental_product_id, 'product_name' => 'Papan', 'unit_price' => 100000,
            'price_unit' => 'day', 'rental_amount' => 100000, 'starts_on' => now()->addDays(3),
            'event_on' => now()->addDays(3), 'ends_on' => now()->addDays(3), 'recipient_name' => 'Uji',
            'greeting' => 'Selamat', 'delivery_method' => 'delivery', 'delivery_address' => 'Alamat',
            'return_method' => 'dropoff', 'status' => 'confirmed', 'discount_amount' => 10000,
            'transport_quote' => 100000, 'transport_quote_version' => 1,
        ]);
        $this->attempt($first, 90000, 'open');
        $this->actingAs($customer)->post(route('rental.transport.approve', $second), ['version' => 1])->assertSessionHasErrors('transport');
        $this->assertNull($second->fresh()->transport_approved_at);
        $this->assertSame(0, $second->transportQuoteEvents()->count());
        $this->assertSame(10000, (int) $first->fresh()->discount_amount);
        $this->assertSame(10000, (int) $second->fresh()->discount_amount);
        $this->assertSame(20000, (int) $order->fresh()->discount_amount);
        $this->assertSame(20000, (int) $order->voucherUsage()->firstOrFail()->discount_amount);
    }

    public function test_quote_change_and_manual_hold_release_are_blocked_by_session_history(): void
    {
        [, $admin, , $unit] = $this->fixture([
            'delivery_method' => 'delivery', 'delivery_address' => 'Alamat', 'transport_quote' => 20000,
            'transport_quote_version' => 1, 'transport_approved_at' => now(), 'payment_review_hold' => true,
        ]);
        $this->attempt($unit, 30000, 'closed');
        $this->actingAs($admin)->post(route('admin.rental.transport.quote', $unit), ['amount' => 0])->assertSessionHasErrors('transport');
        $this->assertSame(20000, (int) $unit->fresh()->transport_quote);
        $this->post(route('admin.rental.payment.resolve-review', $unit), ['confirmed' => 1])->assertSessionHasErrors('payment');
        $this->assertTrue($unit->fresh()->payment_review_hold);
    }

    public function test_customer_cancellation_is_held_for_session_review(): void
    {
        [$customer, , , $unit] = $this->fixture();
        $this->attempt($unit, 30000, 'closed');
        $this->actingAs($customer)->post(route('rental.cancel.customer', $unit), ['reason' => 'Uji', 'confirmed' => 1])->assertSessionHasErrors('cancel');
        $this->assertSame('confirmed', $unit->fresh()->status);
        $this->assertSame(0, $unit->cancellationEvents()->count());
    }

    public function test_schedule_approval_and_customer_details_wait_for_session_review(): void
    {
        [$customer, $admin, , $unit] = $this->fixture();
        $original = $unit->starts_on->toDateString();
        $schedule = $unit->scheduleRequests()->create([
            'requested_starts_on' => now()->addDays(15)->toDateString(),
            'requested_event_on' => now()->addDays(15)->toDateString(),
            'requested_ends_on' => now()->addDays(15)->toDateString(),
            'reason' => 'Uji', 'status' => 'pending',
        ]);
        $this->attempt($unit, 30000, 'unknown');
        $this->actingAs($admin)->post(route('admin.rental.schedule.approve', $schedule))->assertSessionHasErrors('jadwal');
        $this->assertSame('pending', $schedule->fresh()->status);
        $this->assertSame($original, $unit->fresh()->starts_on->toDateString());
        $this->actingAs($customer)->post(route('rental.unit.update', $unit), [
            'recipient_name' => 'Nama baru', 'greeting' => 'Selamat',
        ])->assertSessionHasErrors('unit');
        $this->assertSame('Uji', $unit->fresh()->recipient_name);
    }

    public function test_admin_cancellation_and_handover_are_held_for_session_review(): void
    {
        [, $admin, , $unit] = $this->fixture(['progress' => 'ready']);
        $this->attempt($unit, 30000, 'open');
        $this->actingAs($admin)->post(route('admin.rental.cancel', $unit), ['reason' => 'Uji', 'responsibility' => 'seller'])->assertSessionHasErrors('unit');
        $this->post(route('admin.rental.progress.advance', $unit), ['expected_progress' => 'ready'])->assertSessionHasErrors('progress');
        $this->assertSame('confirmed', $unit->fresh()->status);
        $this->assertSame('ready', $unit->fresh()->progress);
        $this->assertSame(0, $unit->cancellationEvents()->count());
    }

    public function test_purge_refuses_session_history_without_deleting_data(): void
    {
        [, , , $unit] = $this->fixture();
        $this->attempt($unit, 30000, 'closed');
        $this->assertSame(0, Artisan::call('rental:purge-orders', ['--dry-run' => true]));
        $this->assertSame(1, Artisan::call('rental:purge-orders', ['--force' => true]));
        $this->assertDatabaseCount('rental_xendit_attempts', 1);
        $this->assertDatabaseCount('rental_order_units', 1);
        $this->assertDatabaseCount('rental_orders', 1);
    }

    public function test_purge_refuses_webhook_history_even_without_any_attempts(): void
    {
        $this->fixture();
        DB::table('rental_xendit_webhook_events')->insert([
            'environment' => 'test', 'event_name' => 'payment.capture', 'business_id' => 'biz-test',
            'body_sha256' => str_repeat('a', 64), 'payload' => 'test-only-encrypted-placeholder',
            'state' => 'received', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(0, Artisan::call('rental:purge-orders', ['--dry-run' => true]));
        $this->assertSame(1, Artisan::call('rental:purge-orders', ['--force' => true]));
        $this->assertDatabaseCount('rental_xendit_webhook_events', 1);
        $this->assertDatabaseCount('rental_order_units', 1);
        $this->assertDatabaseCount('rental_orders', 1);
    }

    public function test_purge_fallback_for_missing_webhook_table_uses_only_isolated_sqlite(): void
    {
        $this->fixture();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        $this->assertTrue(DB::connection()->getPdo()->inTransaction());
        Schema::dropIfExists('rental_xendit_webhook_events');
        $this->assertSame(0, Artisan::call('rental:purge-orders', ['--force' => true]));
        $this->assertDatabaseCount('rental_order_units', 0);
        $this->assertDatabaseCount('rental_orders', 0);
    }

    public function test_purge_fallback_for_missing_attempt_table_uses_only_isolated_sqlite(): void
    {
        $this->fixture();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        $this->assertTrue(DB::connection()->getPdo()->inTransaction());
        Schema::dropIfExists('rental_xendit_attempts');
        $this->assertSame(0, Artisan::call('rental:purge-orders', ['--force' => true]));
        $this->assertDatabaseCount('rental_order_units', 0);
        $this->assertDatabaseCount('rental_orders', 0);
    }

    public function test_purge_rolls_back_on_attempt_lock_permission_error(): void
    {
        $this->fixture();
        DB::connection()->beforeExecuting(static function (string $query): void {
            if (str_contains($query, 'rental_xendit_attempts') && ! str_contains(strtolower($query), 'count(')) {
                $previous = new PDOException('access denied');
                $previous->errorInfo = ['42000', 1142, 'SELECT denied'];
                throw new QueryException('sqlite', $query, [], $previous);
            }
        });
        try {
            Artisan::call('rental:purge-orders', ['--force' => true]);
            $this->fail('Kesalahan akses tidak boleh dianggap sebagai tabel yang hilang.');
        } catch (QueryException) {
            $this->assertDatabaseCount('rental_order_units', 1);
            $this->assertDatabaseCount('rental_orders', 1);
        }
    }

    public function test_purge_rolls_back_on_webhook_lock_permission_error(): void
    {
        $this->fixture();
        DB::connection()->beforeExecuting(static function (string $query): void {
            if (str_contains($query, 'rental_xendit_webhook_events') && ! str_contains(strtolower($query), 'count(')) {
                $previous = new PDOException('access denied');
                $previous->errorInfo = ['42000', 1142, 'SELECT denied'];
                throw new QueryException('sqlite', $query, [], $previous);
            }
        });
        try {
            Artisan::call('rental:purge-orders', ['--force' => true]);
            $this->fail('Kesalahan akses tidak boleh dianggap tabel hilang.');
        } catch (QueryException) {
            $this->assertDatabaseCount('rental_order_units', 1);
            $this->assertDatabaseCount('rental_orders', 1);
        }
    }

    public function test_scheduler_without_session_keeps_existing_cancellation_behavior(): void
    {
        [, , , $unit] = $this->fixture();
        Carbon::setTestNow(now()->addDays(5));
        try {
            $result = app(ExpireRentalPayments::class)->run();
            $this->assertSame(1, $result['cancelled']);
            $this->assertSame('cancelled', $unit->fresh()->status);
            $this->assertSame('payment_timeout', $unit->fresh()->cancel_code);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_scheduler_does_not_forfeit_cancelled_unit_with_unresolved_session(): void
    {
        [, $admin, , $unit] = $this->fixture([
            'status' => 'cancelled', 'status_before_cancel' => 'confirmed', 'cancel_code' => 'payment_timeout',
        ]);
        $this->attempt($unit, 30000, 'closed');
        Carbon::setTestNow(now()->addDays(7));
        try {
            app(ExpireRentalPayments::class)->run();
            app(ExpireRentalPayments::class)->run();
            $this->assertSame('cancelled', $unit->fresh()->status);
            $this->assertNull($unit->fresh()->deposit_forfeited_at);
            $this->assertTrue($unit->fresh()->payment_review_hold);
            $this->assertSame(1, $admin->notifications()->get()->filter(fn ($n) => $n->data['title'] === 'Riwayat sesi memerlukan pemeriksaan')->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_scheduler_holds_due_unit_with_session_and_notifies_admin_once(): void
    {
        [, $admin, , $unit] = $this->fixture();
        $this->attempt($unit, 30000, 'unknown');
        Carbon::setTestNow(now()->addDays(5));
        try {
            app(ExpireRentalPayments::class)->run();
            app(ExpireRentalPayments::class)->run();
            $this->assertSame('confirmed', $unit->fresh()->status);
            $this->assertTrue($unit->fresh()->payment_review_hold);
            $this->assertSame(1, $admin->notifications()->get()->filter(fn ($n) => $n->data['title'] === 'Riwayat sesi memerlukan pemeriksaan')->count());
            $this->assertSame(0, $unit->cancellationEvents()->count());
        } finally {
            Carbon::setTestNow();
        }
    }
}
