<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Models\RentalXenditAttempt;
use App\Models\User;
use App\Services\XenditReservationDrafts;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\InMemorySqliteGuard;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

/**
 * Setiap tes berada dalam proses PHP terpisah: service menolak transaksi luar,
 * sehingga transaksi RefreshDatabase diakhiri HANYA setelah guard SQLite
 * in-memory diverifikasi ulang. PDO in-memory mati bersama proses pengujian.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class XenditReservationDraftsTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = DB::connection('sqlite');
        if (config('database.default') !== 'sqlite'
            || $connection->getDriverName() !== 'sqlite'
            || $connection->getDatabaseName() !== ':memory:'
            || $connection->transactionLevel() !== 1) {
            throw new LogicException('Transaksi tes bukan SQLite in-memory yang diharapkan.');
        }
        InMemorySqliteGuard::assertSafe($connection->getPdo());
        $connection->commit();
        if ($connection->transactionLevel() !== 0 || $connection->getPdo()->inTransaction()) {
            throw new LogicException('Transaksi luar SQLite belum selesai.');
        }
        Http::fake();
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

    private function reserve(User $customer, RentalOrderUnit $unit, int $amount = 30000): RentalXenditAttempt
    {
        return app(XenditReservationDrafts::class)->reserve((int) $unit->id, (int) $customer->id, $amount, 'biz-test');
    }

    public function test_creates_only_an_unsubmitted_test_draft(): void
    {
        [$customer, $unit] = $this->fixture();
        $attempt = $this->reserve($customer, $unit);
        $this->assertSame('reserved', $attempt->state);
        $this->assertSame('test', $attempt->environment);
        $this->assertSame('IDR', $attempt->currency);
        $this->assertSame(30000, $attempt->amount);
        $this->assertSame((int) $unit->id, (int) $attempt->rental_order_unit_id);
        $this->assertStringStartsWith('test-', $attempt->reference_id);
        $this->assertNull($attempt->provider_session_id);
        $this->assertNull($attempt->checkout_url);
        $this->assertDatabaseCount('rental_xendit_attempts', 1);
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('finance_entries', 0);
        $this->assertSame(0, $unit->allocatedNet());
        Http::assertNothingSent();
    }

    public function test_reads_the_unit_before_any_other_application_query(): void
    {
        [$customer, $unit] = $this->fixture();
        $queries = [];
        DB::listen(static function ($event) use (&$queries): void {
            $queries[] = strtolower($event->sql);
        });

        $this->reserve($customer, $unit);

        $this->assertNotEmpty($queries);
        $this->assertStringContainsString('select * from "rental_order_units"', $queries[0]);
        // SQLite tidak membuktikan SQL FOR UPDATE atau perilaku lock MariaDB.
    }

    public function test_insert_failure_rolls_back_the_draft_transaction(): void
    {
        [$customer, $unit] = $this->fixture();
        DB::statement("CREATE TEMP TRIGGER reject_xendit_draft BEFORE INSERT ON rental_xendit_attempts BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            try {
                $this->reserve($customer, $unit);
                $this->fail('Kegagalan insert harus membatalkan transaksi.');
            } catch (QueryException) {
                $this->assertSame(0, DB::connection('sqlite')->transactionLevel());
                $this->assertFalse(DB::connection('sqlite')->getPdo()->inTransaction());
                $this->assertDatabaseCount('rental_xendit_attempts', 0);
                $this->assertDatabaseCount('rental_payments', 0);
                $this->assertDatabaseCount('finance_entries', 0);
                Http::assertNothingSent();
            }
        } finally {
            DB::statement('DROP TRIGGER IF EXISTS reject_xendit_draft');
        }
    }

    public function test_rejects_wrong_owner_pending_or_inactive_customer_and_unsettled_transport(): void
    {
        [$customer, $unit] = $this->fixture();
        $other = User::factory()->create(['role' => 'customer']);
        try {
            $this->reserve($other, $unit);
            $this->fail('Pelanggan lain tidak boleh membuat reservasi.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }

        $customer->forceFill(['is_active' => false])->save();
        try {
            $this->reserve($customer, $unit);
            $this->fail('Akun nonaktif tidak boleh membuat reservasi.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
        $customer->forceFill(['is_active' => true])->save();

        $unit->update(['status' => 'pending']);
        try {
            $this->reserve($customer, $unit);
            $this->fail('Unit belum terkonfirmasi harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
        $unit->update(['status' => 'confirmed', 'delivery_method' => 'delivery', 'transport_quote' => null]);
        try {
            $this->reserve($customer, $unit);
            $this->fail('Ongkos yang belum disetujui harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
    }

    public function test_owner_must_remain_an_active_non_deleted_customer(): void
    {
        [$customer, $unit] = $this->fixture();
        $customer->forceFill(['role' => 'admin'])->save();
        try {
            $this->reserve($customer, $unit);
            $this->fail('Pemilik dengan role bukan pelanggan harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
        $customer->forceFill(['role' => 'customer'])->save();
        $customer->delete();
        try {
            $this->reserve($customer, $unit);
            $this->fail('Pemilik yang sudah soft-delete harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
        Http::assertNothingSent();
    }

    public function test_respects_manual_allocation_and_does_not_create_a_second_attempt(): void
    {
        [$customer, $unit] = $this->fixture();
        $unit->payments()->create(['amount' => 90000, 'status' => 'pending', 'proof_path' => 'tanpa-file', 'submitted_at' => now()]);
        try {
            $this->reserve($customer, $unit, 10001);
            $this->fail('Nominal melampaui sisa harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
        $attempt = $this->reserve($customer, $unit, 10000);
        $this->assertSame(10000, $attempt->amount);
        try {
            $this->reserve($customer, $unit, 1);
            $this->fail('Upaya kedua harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 1);
        }
        // Bahkan label closed belum merupakan bukti aman melepas sesi.
        $attempt->forceFill(['state' => 'closed'])->save();
        try {
            $this->reserve($customer, $unit, 1);
            $this->fail('Histori closed tetap memerlukan rekonsiliasi.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 1);
        }
    }

    public function test_simulated_gateway_then_manual_never_exceeds_shared_capacity(): void
    {
        [$customer, $unit] = $this->fixture();
        $this->reserve($customer, $unit, 60000);
        try {
            app(XenditReservationDrafts::class)->submitManual((int) $unit->id, (int) $customer->id, 40001);
            $this->fail('Bukti manual simulasi tidak boleh melampaui kapasitas sesi.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_payments', 0);
        }
        $payment = app(XenditReservationDrafts::class)->submitManual((int) $unit->id, (int) $customer->id, 40000);
        $this->assertSame('pending', $payment->status);
        $this->assertSame(40000, (int) $payment->amount);
        $this->assertSame(40000, $unit->allocatedNet());
        $this->assertDatabaseCount('rental_xendit_attempts', 1);
        $this->assertDatabaseCount('rental_payments', 1);
        $this->assertDatabaseCount('finance_entries', 0);
        Http::assertNothingSent();
    }

    public function test_simulated_manual_then_gateway_uses_the_same_unit_capacity(): void
    {
        [$customer, $unit] = $this->fixture();
        $drafts = app(XenditReservationDrafts::class);
        $drafts->submitManual((int) $unit->id, (int) $customer->id, 40000);
        try {
            $this->reserve($customer, $unit, 60001);
            $this->fail('Sesi tidak boleh melampaui bukti manual simulasi.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
        $attempt = $this->reserve($customer, $unit, 60000);
        $this->assertSame(60000, $attempt->amount);
        try {
            $drafts->submitManual((int) $unit->id, (int) $customer->id, 1);
            $this->fail('Kapasitas yang sudah terisi harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_payments', 1);
        }
        $this->assertDatabaseCount('finance_entries', 0);
        Http::assertNothingSent();
    }

    public function test_simulated_first_manual_payment_still_requires_dp_when_a_session_exists(): void
    {
        [$customer, $unit] = $this->fixture();
        $this->reserve($customer, $unit, 30000);
        $drafts = app(XenditReservationDrafts::class);
        try {
            $drafts->submitManual((int) $unit->id, (int) $customer->id, 1);
            $this->fail('Sesi bukan pembayaran pertama dan tidak boleh melewati aturan DP.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_payments', 0);
        }
        $this->assertSame(30000, (int) $drafts->submitManual((int) $unit->id, (int) $customer->id, 30000)->amount);
        Http::assertNothingSent();
    }

    public function test_all_known_session_states_remain_protected_in_manual_simulation(): void
    {
        [$customer, $unit] = $this->fixture();
        $attempt = $this->reserve($customer, $unit, 30000);
        foreach (['reserved', 'submitting', 'unknown', 'open', 'review', 'closed'] as $state) {
            $attempt->forceFill(['state' => $state])->save();
            try {
                app(XenditReservationDrafts::class)->submitManual((int) $unit->id, (int) $customer->id, 70001);
                $this->fail('State '.$state.' tetap harus menahan kapasitas.');
            } catch (DomainException) {
                $this->assertDatabaseCount('rental_payments', 0);
            }
        }
        Http::assertNothingSent();
    }

    public function test_manual_simulation_counts_all_attempts_for_the_unit_but_not_other_units(): void
    {
        [$customer, $unit] = $this->fixture();
        [$otherCustomer, $otherUnit] = $this->fixture();
        $this->reserve($customer, $unit, 30000);
        $this->reserve($otherCustomer, $otherUnit, 90000);
        $otherAttempt = new RentalXenditAttempt;
        $otherAttempt->forceFill([
            'rental_order_unit_id' => $unit->id, 'reference_id' => 'test-'.(string) Str::uuid(),
            'business_id' => 'other-business-test', 'environment' => 'test',
            'amount' => 20000, 'currency' => 'IDR', 'state' => 'closed',
        ])->save();

        $drafts = app(XenditReservationDrafts::class);
        try {
            $drafts->submitManual((int) $unit->id, (int) $customer->id, 50001);
            $this->fail('Seluruh upaya pada unit harus ikut menahan kapasitas.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_payments', 0);
        }
        $this->assertSame(50000, (int) $drafts->submitManual((int) $unit->id, (int) $customer->id, 50000)->amount);
        $this->assertSame(0, $otherUnit->allocatedNet());
        $this->assertDatabaseCount('rental_xendit_attempts', 3);
        $this->assertDatabaseCount('finance_entries', 0);
        Http::assertNothingSent();
    }

    public function test_manual_simulation_rejects_an_attempt_in_an_unexpected_currency(): void
    {
        [$customer, $unit] = $this->fixture();
        $attempt = $this->reserve($customer, $unit, 30000);
        $attempt->forceFill(['currency' => 'USD'])->save();
        try {
            app(XenditReservationDrafts::class)->submitManual((int) $unit->id, (int) $customer->id, 30000);
            $this->fail('Mata uang upaya yang tidak sesuai harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_payments', 0);
        }
        $this->assertDatabaseCount('rental_xendit_attempts', 1);
        Http::assertNothingSent();
    }

    public function test_simulated_manual_payment_rejects_corrupt_raw_attempt_amount(): void
    {
        [$customer, $unit] = $this->fixture();
        $attempt = $this->reserve($customer, $unit, 30000);
        // Hanya SQLite in-memory: memastikan cast model tidak menutupi korupsi.
        DB::table('rental_xendit_attempts')->where('id', $attempt->id)->update(['amount' => '123abc']);
        try {
            app(XenditReservationDrafts::class)->submitManual((int) $unit->id, (int) $customer->id, 30000);
            $this->fail('Nominal mentah yang rusak harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_payments', 0);
        }
        $this->assertSame(0, DB::connection('sqlite')->transactionLevel());
        $this->assertDatabaseCount('finance_entries', 0);
        Http::assertNothingSent();
    }

    public function test_simulations_include_recorded_partial_refunds_in_manual_net(): void
    {
        [$customer, $unit] = $this->fixture();
        $admin = User::factory()->admin()->create();
        $payment = $unit->payments()->create([
            'amount' => 60000, 'status' => 'verified', 'proof_path' => 'simulasi-tanpa-file', 'submitted_at' => now(),
        ]);
        $payment->refunds()->create([
            'amount' => 20000, 'reason' => 'Simulasi', 'request_key' => (string) Str::uuid(),
            'refunded_at' => now(), 'recorded_by' => $admin->id,
        ]);
        $this->assertSame(40000, $unit->allocatedNet());
        $this->assertSame(30000, $this->reserve($customer, $unit, 30000)->amount);
        $manual = app(XenditReservationDrafts::class)->submitManual((int) $unit->id, (int) $customer->id, 30000);
        $this->assertSame(30000, (int) $manual->amount);
        $this->assertSame(70000, $unit->allocatedNet());
        $this->assertDatabaseCount('rental_xendit_attempts', 1);
        $this->assertDatabaseCount('rental_payments', 2);
        $this->assertDatabaseCount('rental_payment_refunds', 1);
        $this->assertDatabaseCount('finance_entries', 0);
        Http::assertNothingSent();
    }

    public function test_simulations_refuse_an_over_refunded_payment(): void
    {
        [$customer, $unit] = $this->fixture();
        $admin = User::factory()->admin()->create();
        $payment = $unit->payments()->create([
            'amount' => 40000, 'status' => 'verified', 'proof_path' => 'simulasi-tanpa-file', 'submitted_at' => now(),
        ]);
        // Hanya SQLite in-memory: bentuk riwayat yang harus memerlukan review.
        $payment->refunds()->create([
            'amount' => 40001, 'reason' => 'Simulasi', 'request_key' => (string) Str::uuid(),
            'refunded_at' => now(), 'recorded_by' => $admin->id,
        ]);
        try {
            $this->reserve($customer, $unit, 30000);
            $this->fail('Refund melebihi pembayaran harus ditolak oleh simulasi reservasi.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
        try {
            app(XenditReservationDrafts::class)->submitManual((int) $unit->id, (int) $customer->id, 30000);
            $this->fail('Refund melebihi pembayaran harus ditolak oleh simulasi manual.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_payments', 1);
        }
        $this->assertDatabaseCount('finance_entries', 0);
        Http::assertNothingSent();
    }

    public function test_simulations_refuse_corrupt_raw_refund_in_both_directions(): void
    {
        [$customer, $unit] = $this->fixture();
        $admin = User::factory()->admin()->create();
        $payment = $unit->payments()->create([
            'amount' => 40000, 'status' => 'verified', 'proof_path' => 'simulasi-tanpa-file', 'submitted_at' => now(),
        ]);
        $refund = $payment->refunds()->create([
            'amount' => 10000, 'reason' => 'Simulasi', 'request_key' => (string) Str::uuid(),
            'refunded_at' => now(), 'recorded_by' => $admin->id,
        ]);
        DB::table('rental_payment_refunds')->where('id', $refund->id)->update(['amount' => '100abc']);
        try {
            $this->reserve($customer, $unit, 30000);
            $this->fail('Refund mentah yang rusak harus ditolak oleh simulasi reservasi.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
        try {
            app(XenditReservationDrafts::class)->submitManual((int) $unit->id, (int) $customer->id, 30000);
            $this->fail('Refund mentah yang rusak harus ditolak oleh simulasi manual.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_payments', 1);
        }
        $this->assertDatabaseCount('finance_entries', 0);
        Http::assertNothingSent();
    }

    public function test_manual_insert_failure_rolls_back_without_losing_existing_attempt(): void
    {
        [$customer, $unit] = $this->fixture();
        $this->reserve($customer, $unit, 30000);
        DB::statement("CREATE TEMP TRIGGER reject_manual_draft BEFORE INSERT ON rental_payments BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            try {
                app(XenditReservationDrafts::class)->submitManual((int) $unit->id, (int) $customer->id, 30000);
                $this->fail('Kegagalan insert manual harus membatalkan transaksi.');
            } catch (QueryException) {
                $this->assertSame(0, DB::connection('sqlite')->transactionLevel());
                $this->assertFalse(DB::connection('sqlite')->getPdo()->inTransaction());
                $this->assertDatabaseCount('rental_payments', 0);
                $this->assertDatabaseCount('rental_xendit_attempts', 1);
                $this->assertDatabaseCount('finance_entries', 0);
                Http::assertNothingSent();
            }
        } finally {
            DB::statement('DROP TRIGGER IF EXISTS reject_manual_draft');
        }
    }

    public function test_simulations_refuse_corrupt_raw_manual_amount_in_both_directions(): void
    {
        [$customer, $unit] = $this->fixture();
        $payment = $unit->payments()->create([
            'amount' => 30000, 'status' => 'pending', 'proof_path' => 'simulasi-tanpa-file', 'submitted_at' => now(),
        ]);
        DB::table('rental_payments')->where('id', $payment->id)->update(['amount' => '123abc']);
        try {
            $this->reserve($customer, $unit, 30000);
            $this->fail('Nominal manual mentah yang rusak harus ditolak oleh simulasi reservasi.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
        try {
            app(XenditReservationDrafts::class)->submitManual((int) $unit->id, (int) $customer->id, 30000);
            $this->fail('Nominal manual mentah yang rusak harus ditolak oleh simulasi manual.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_payments', 1);
        }
        $this->assertDatabaseCount('finance_entries', 0);
        Http::assertNothingSent();
    }

    public function test_manual_simulation_is_guarded_and_checks_customer_ownership(): void
    {
        [$customer, $unit] = $this->fixture();
        $other = User::factory()->create(['role' => 'customer']);
        $drafts = app(XenditReservationDrafts::class);
        try {
            $drafts->submitManual((int) $unit->id, (int) $other->id, 30000);
            $this->fail('Pemilik lain harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_payments', 0);
        }
        config(['database.default' => 'mysql']);
        try {
            try {
                $drafts->submitManual((int) $unit->id, (int) $customer->id, 30000);
                $this->fail('Simulasi harus menolak koneksi selain SQLite in-memory.');
            } catch (LogicException) {
                $this->assertArrayNotHasKey('mysql', DB::getConnections());
            }
        } finally {
            config(['database.default' => 'sqlite']);
        }
        $this->assertDatabaseCount('rental_payments', 0);
        Http::assertNothingSent();
    }

    public function test_rejects_review_hold_due_date_and_handed_over_unit(): void
    {
        [$customer, $unit] = $this->fixture(['payment_review_hold' => true]);
        try {
            $this->reserve($customer, $unit);
            $this->fail('Unit dalam peninjauan harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }

        $unit->update(['payment_review_hold' => false, 'progress' => 'handed_over']);
        try {
            $this->reserve($customer, $unit);
            $this->fail('Unit yang sudah diserahkan harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }

        $unit->update(['progress' => 'waiting', 'starts_on' => now('Asia/Jakarta')->subDay()]);
        try {
            $this->reserve($customer, $unit);
            $this->fail('Unit yang melewati tenggat harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
    }

    public function test_refuses_existing_transaction_and_attached_sqlite_database(): void
    {
        [$customer, $unit] = $this->fixture();
        $connection = DB::connection('sqlite');
        $connection->beginTransaction();
        try {
            $this->reserve($customer, $unit);
            $this->fail('Transaksi luar harus ditolak.');
        } catch (LogicException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        } finally {
            $connection->rollBack();
        }

        $connection->statement("ATTACH DATABASE ':memory:' AS other_test");
        try {
            $this->reserve($customer, $unit);
            $this->fail('SQLite dengan database tambahan harus ditolak.');
        } catch (LogicException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        } finally {
            $connection->statement('DETACH DATABASE other_test');
        }
    }

    public function test_refuses_raw_pdo_transaction_without_laravel_transaction_level(): void
    {
        [$customer, $unit] = $this->fixture();
        $connection = DB::connection('sqlite');
        $this->assertSame(0, $connection->transactionLevel());
        $connection->getPdo()->beginTransaction();
        try {
            try {
                $this->reserve($customer, $unit);
                $this->fail('Transaksi PDO langsung harus ditolak.');
            } catch (LogicException) {
                $this->assertDatabaseCount('rental_xendit_attempts', 0);
            }
        } finally {
            $connection->getPdo()->rollBack();
        }
    }

    public function test_rejects_foreign_keys_disabled_and_connection_prefix(): void
    {
        [$customer, $unit] = $this->fixture();
        $connection = DB::connection('sqlite');
        $connection->statement('PRAGMA foreign_keys = OFF');
        try {
            try {
                $this->reserve($customer, $unit);
                $this->fail('Foreign key mati harus ditolak.');
            } catch (LogicException) {
                $this->assertDatabaseCount('rental_xendit_attempts', 0);
            }
        } finally {
            $connection->statement('PRAGMA foreign_keys = ON');
        }

        config(['database.connections.sqlite.prefix' => 'other_']);
        try {
            try {
                $this->reserve($customer, $unit);
                $this->fail('Koneksi dengan prefix harus ditolak.');
            } catch (LogicException) {
                $this->assertDatabaseCount('rental_xendit_attempts', 0);
            }
        } finally {
            config(['database.connections.sqlite.prefix' => '']);
        }
    }

    public function test_rejects_connection_url_or_read_write_overrides(): void
    {
        [$customer, $unit] = $this->fixture();
        foreach (['url' => 'sqlite:///some-file', 'read' => ['database' => ':memory:'], 'write' => ['database' => ':memory:']] as $key => $value) {
            $configKey = 'database.connections.sqlite.'.$key;
            $original = config($configKey);
            config([$configKey => $value]);
            try {
                try {
                    $this->reserve($customer, $unit);
                    $this->fail('Override koneksi harus ditolak.');
                } catch (LogicException) {
                    $this->assertDatabaseCount('rental_xendit_attempts', 0);
                }
            } finally {
                config([$configKey => $original]);
            }
        }
    }

    public function test_rejects_invalid_business_identity_and_first_payment_without_writing(): void
    {
        [$customer, $unit] = $this->fixture();
        foreach (['', 'contains space', str_repeat('a', 256)] as $invalid) {
            try {
                app(XenditReservationDrafts::class)->reserve((int) $unit->id, (int) $customer->id, 30000, $invalid);
                $this->fail('Identitas tidak valid harus ditolak.');
            } catch (DomainException) {
                $this->assertDatabaseCount('rental_xendit_attempts', 0);
            }
        }
        try {
            $this->reserve($customer, $unit, 29999);
            $this->fail('Pembayaran pertama di bawah DP minimum harus ditolak.');
        } catch (DomainException) {
            $this->assertDatabaseCount('rental_xendit_attempts', 0);
        }
        Http::assertNothingSent();
    }

    public function test_invalid_configuration_is_rejected_before_connecting_to_mysql(): void
    {
        [$customer, $unit] = $this->fixture();
        config(['database.default' => 'mysql']);
        try {
            $this->reserve($customer, $unit);
            $this->fail('Koneksi non-SQLite harus ditolak.');
        } catch (LogicException) {
            $this->assertArrayNotHasKey('mysql', DB::getConnections());
        } finally {
            config(['database.default' => 'sqlite']);
        }
    }
}
