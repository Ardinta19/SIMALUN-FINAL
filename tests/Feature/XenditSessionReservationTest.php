<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Models\User;
use App\Services\XenditSessionReservation;
use App\Services\XenditSessionDispatch;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\InMemorySqliteGuard;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class XenditSessionReservationTest extends TestCase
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
        Http::preventStrayRequests();
    }

    /** @return array{User, RentalOrderUnit} */
    private function fixture(array $unitChanges = []): array
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $category = RentalCategory::create(['name' => 'Uji-'.Str::uuid()]);
        $product = RentalProduct::create([
            'rental_category_id' => $category->id, 'name' => 'Papan uji',
            'base_price' => 100000, 'price_unit' => 'day', 'stock' => 1,
        ]);
        $order = RentalOrder::create([
            'reference' => (string) Str::uuid(), 'customer_id' => $customer->id,
            'confirmation_deadline' => now()->addDay(),
        ]);
        $unit = $order->units()->create(array_merge([
            'rental_product_id' => $product->id, 'product_name' => 'Papan uji',
            'unit_price' => 100000, 'price_unit' => 'day', 'rental_amount' => 100000,
            'starts_on' => now()->addDays(5), 'event_on' => now()->addDays(5),
            'ends_on' => now()->addDays(5), 'recipient_name' => 'Penerima uji',
            'greeting' => 'Selamat', 'delivery_method' => 'pickup',
            'return_method' => 'dropoff', 'status' => 'confirmed',
        ], $unitChanges));

        return [$customer, $unit];
    }

    private function reserve(User $customer, RentalOrderUnit $unit, int $amount = 30000)
    {
        return app(XenditSessionReservation::class)->reserve($unit->id, $customer->id, $amount, 'biz-test');
    }

    public function test_reservation_is_disabled_by_default(): void
    {
        [$customer, $unit] = $this->fixture();
        try {
            $this->reserve($customer, $unit);
            $this->fail('Reservasi tidak boleh aktif secara default.');
        } catch (LogicException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
            Http::assertNothingSent();
        }
    }

    public function test_authorized_reservation_commits_without_payment_or_http_and_blocks_second_attempt(): void
    {
        config(['xendit.internal_reservation_enabled' => true]);
        [$customer, $unit] = $this->fixture();
        $attempt = $this->reserve($customer, $unit);
        $this->assertSame('reserved', $attempt->state);
        $this->assertSame('test', $attempt->environment);
        $this->assertStringStartsWith('test-', $attempt->reference_id);
        $this->assertSame(30000, $attempt->amount);
        $this->assertSame(0, DB::transactionLevel());
        try {
            $this->reserve($customer, $unit);
            $this->fail('Reservasi kedua tidak boleh dibuat.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 1);
        }
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('finance_entries', 0);
        Http::assertNothingSent();
    }

    public function test_wrong_owner_inactive_deleted_and_invalid_unit_are_rejected(): void
    {
        config(['xendit.internal_reservation_enabled' => true]);
        [$customer, $unit] = $this->fixture();
        $other = User::factory()->create(['role' => 'customer']);
        $cases = [
            function () use ($other, $unit) { $this->reserve($other, $unit); },
            function () use ($customer, $unit) { $customer->forceFill(['is_active' => false])->save(); $this->reserve($customer, $unit); },
            function () use ($customer, $unit) { $customer->forceFill(['is_active' => true])->save(); $unit->update(['status' => 'pending']); $this->reserve($customer, $unit); },
            function () use ($customer, $unit) { $unit->update(['status' => 'confirmed']); $customer->delete(); $this->reserve($customer, $unit); },
        ];
        foreach ($cases as $case) {
            try { $case(); $this->fail('Kepemilikan dan status wajib diperiksa.'); }
            catch (DomainException) { $this->assertDatabaseCount('rental_xendit_attempts', 0); }
        }
        Http::assertNothingSent();
    }

    public function test_manual_capacity_deposit_and_transport_are_checked(): void
    {
        config(['xendit.internal_reservation_enabled' => true]);
        [$customer, $unit] = $this->fixture();
        foreach ([1, 29999, 100001] as $amount) {
            try { $this->reserve($customer, $unit, $amount); $this->fail('Nominal tidak valid harus ditolak.'); }
            catch (DomainException) { $this->assertDatabaseCount('rental_xendit_attempts', 0); }
        }
        $unit->payments()->create(['amount' => 80000, 'status' => 'pending', 'proof_path' => 'test', 'submitted_at' => now()]);
        try { $this->reserve($customer, $unit, 30000); $this->fail('Kapasitas bukti manual harus dihitung.'); }
        catch (DomainException) { $this->assertDatabaseCount('rental_xendit_attempts', 0); }
        $unit->update(['delivery_method' => 'delivery', 'transport_quote' => null, 'transport_approved_at' => null]);
        try { $this->reserve($customer, $unit, 20000); $this->fail('Ongkos belum disetujui harus ditahan.'); }
        catch (DomainException) { $this->assertDatabaseCount('rental_xendit_attempts', 0); }
        Http::assertNothingSent();
    }

    public function test_test_only_chain_reserves_dispatches_receives_pairs_and_books_fake_payment(): void
    {
        config([
            'xendit.internal_customer_enabled' => true, 'xendit.internal_reservation_enabled' => true,
            'xendit.internal_dispatch_enabled' => true, 'xendit.internal_webhook_enabled' => true,
            'xendit.internal_worker_enabled' => true, 'xendit.internal_booking_enabled' => true,
            'xendit.internal_booking_worker_enabled' => true, 'xendit.internal_business_id' => 'biz-test',
            'xendit.internal_secret_key' => 'xnd_development_dummytestkey123456', 'xendit.internal_callback_token' => 'token-test',
        ]);
        [$customer, $unit] = $this->fixture();
        Http::fake(fn ($request) => Http::response([
            'payment_session_id' => 'ps-test', 'reference_id' => $request->data()['reference_id'],
            'business_id' => 'biz-test', 'amount' => 30000, 'currency' => 'IDR', 'country' => 'ID',
            'session_type' => 'PAY', 'mode' => 'PAYMENT_LINK', 'status' => 'ACTIVE',
            'payment_link_url' => 'https://checkout-staging.xendit.co/sessions/test',
        ], 201));
        $this->actingAs($customer)->post(route('rental.xendit.store', $unit), ['amount' => 30000])->assertRedirect();
        $attempt = \App\Models\RentalXenditAttempt::firstOrFail();
        $this->assertSame('open', $attempt->state);
        $this->get(route('rental.xendit.checkout', $attempt))->assertRedirect('https://checkout-staging.xendit.co/sessions/test');
        $payment = ['event' => 'payment.capture', 'business_id' => 'biz-test', 'data' => [
            'business_id' => 'biz-test', 'payment_id' => 'py-test', 'payment_request_id' => 'pr-test',
            'type' => 'PAY', 'status' => 'SUCCEEDED', 'currency' => 'IDR', 'country' => 'ID',
            'request_amount' => 30000, 'capture_method' => 'AUTOMATIC',
            'captures' => [['capture_id' => 'cap-test', 'capture_amount' => 30000]],
        ]];
        $session = ['event' => 'payment_session.completed', 'business_id' => 'biz-test', 'data' => [
            'business_id' => 'biz-test', 'reference_id' => $attempt->reference_id, 'payment_session_id' => 'ps-test',
            'session_type' => 'PAY', 'mode' => 'PAYMENT_LINK', 'status' => 'COMPLETED', 'currency' => 'IDR',
            'country' => 'ID', 'amount' => 30000, 'payment_id' => 'py-test', 'payment_request_id' => 'pr-test',
        ]];
        foreach ([$payment, $session] as $body) {
            $this->call('POST', '/api/webhooks/xendit', [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_X_CALLBACK_TOKEN' => 'token-test',
            ], json_encode($body, JSON_THROW_ON_ERROR))->assertNoContent();
        }
        $this->assertSame(0, Artisan::call('xendit:sweep-review'));
        $this->assertDatabaseCount('rental_xendit_receipts', 1);
        $this->assertDatabaseCount('rental_xendit_receipt_captures', 1);
        $this->assertSame(0, Artisan::call('xendit:sweep-bookings'));
        $this->assertDatabaseCount('rental_xendit_bookings', 1);
        $this->assertDatabaseCount('rental_payments', 1);
        $this->assertDatabaseCount('finance_entries', 1);
        $this->assertSame(30000, $unit->verifiedNet());
        $this->get(route('rental.xendit.checkout', $attempt))->assertRedirect(route('rental.orders.unit', [$unit->rental_order_id, $unit]));
        $this->get(route('rental.orders.unit', [$unit->rental_order_id, $unit]))->assertOk()->assertSee('Sesi ini sudah diproses');
        $this->assertSame(0, Artisan::call('xendit:sweep-bookings'));
        $this->assertDatabaseCount('rental_payments', 1);
        $this->assertDatabaseCount('finance_entries', 1);
        Http::assertSentCount(1);
    }

    public function test_customer_routes_are_closed_by_default(): void
    {
        [$customer, $unit] = $this->fixture();
        $this->actingAs($customer)->post(route('rental.xendit.store', $unit), ['amount' => 30000])->assertNotFound();
        $this->assertDatabaseCount('rental_xendit_attempts', 0);
        Http::assertNothingSent();
    }

    public function test_test_customer_can_start_and_resume_but_other_customer_cannot_open_session(): void
    {
        config([
            'xendit.internal_customer_enabled' => true, 'xendit.internal_reservation_enabled' => true,
            'xendit.internal_dispatch_enabled' => true, 'xendit.internal_webhook_enabled' => true,
            'xendit.internal_worker_enabled' => true, 'xendit.internal_booking_enabled' => true,
            'xendit.internal_booking_worker_enabled' => true, 'xendit.internal_business_id' => 'biz-test',
            'xendit.internal_secret_key' => 'xnd_development_dummytestkey123456', 'xendit.internal_callback_token' => 'token-test',
        ]);
        [$customer, $unit] = $this->fixture();
        Http::fake(fn ($request) => Http::response([
            'payment_session_id' => 'ps-test', 'reference_id' => $request->data()['reference_id'],
            'business_id' => 'biz-test', 'amount' => 30000, 'currency' => 'IDR', 'country' => 'ID',
            'session_type' => 'PAY', 'mode' => 'PAYMENT_LINK', 'status' => 'ACTIVE',
            'payment_link_url' => 'https://checkout-staging.xendit.co/sessions/test',
        ], 201));
        $this->actingAs($customer)->post(route('rental.xendit.store', $unit), ['amount' => 30000])->assertRedirect();
        $attempt = \App\Models\RentalXenditAttempt::firstOrFail();
        $this->assertSame('open', $attempt->state);
        $this->assertDatabaseCount('rental_payments', 0);
        $this->get(route('rental.xendit.checkout', $attempt))->assertRedirect('https://checkout-staging.xendit.co/sessions/test')->assertStatus(303);
        $this->get(route('rental.orders.unit', [$unit->rental_order_id, $unit]))->assertOk()->assertSee('Lanjutkan pembayaran uji');
        $this->post(route('rental.xendit.store', $unit), ['amount' => 30000])->assertSessionHasErrors('xendit');
        $this->assertDatabaseCount('rental_xendit_attempts', 1);
        $other = User::factory()->create(['role' => 'customer']);
        $this->actingAs($other)->get(route('rental.xendit.checkout', $attempt))->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_unsafe_checkout_url_is_never_redirected_to(): void
    {
        config([
            'xendit.internal_customer_enabled' => true, 'xendit.internal_reservation_enabled' => true,
            'xendit.internal_dispatch_enabled' => true, 'xendit.internal_webhook_enabled' => true,
            'xendit.internal_worker_enabled' => true, 'xendit.internal_booking_enabled' => true,
            'xendit.internal_booking_worker_enabled' => true, 'xendit.internal_business_id' => 'biz-test',
            'xendit.internal_secret_key' => 'xnd_development_dummytestkey123456', 'xendit.internal_callback_token' => 'token-test',
        ]);
        [$customer, $unit] = $this->fixture();
        $attempt = $this->reserve($customer, $unit);
        $attempt->forceFill(['state' => 'open', 'provider_session_id' => 'ps-test', 'checkout_url' => 'https://evil.example/steal'])->save();
        $this->actingAs($customer)->get(route('rental.xendit.checkout', $attempt))
            ->assertRedirect(route('rental.orders.unit', [$unit->rental_order_id, $unit]))->assertSessionHasErrors('xendit');
        $this->assertDatabaseCount('rental_payments', 0);
        Http::assertNothingSent();
    }

    public function test_outer_transaction_or_insert_failure_never_creates_attempt(): void
    {
        config(['xendit.internal_reservation_enabled' => true]);
        [$customer, $unit] = $this->fixture();
        try { DB::transaction(fn () => $this->reserve($customer, $unit)); $this->fail('Transaksi luar harus ditolak.'); }
        catch (LogicException) { $this->assertDatabaseCount('rental_xendit_attempts', 0); }
        InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
        DB::statement("CREATE TEMP TRIGGER reject_real_reservation BEFORE INSERT ON rental_xendit_attempts BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try { $this->reserve($customer, $unit); $this->fail('Kegagalan insert harus dibatalkan.'); }
        catch (QueryException) {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
        Http::assertNothingSent();
    }
}
