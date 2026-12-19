<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Models\RentalXenditAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class RentalXenditAttemptTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        // RefreshDatabase menjalankan migrate:fresh. Gagal tertutup SEBELUM
        // perintah itu bila ada override environment atau config cache.
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.driver') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || ! empty(config('database.connections.sqlite.url'))
            || config('database.connections.sqlite.foreign_key_constraints') !== true) {
            throw new \RuntimeException('Tes ini hanya boleh memakai SQLite :memory: dengan foreign keys aktif dan tanpa DB_URL.');
        }

        $connection = DB::connection('sqlite');
        $files = $connection->select('PRAGMA database_list');
        $foreignKeys = $connection->selectOne('PRAGMA foreign_keys');
        if ($connection->getDriverName() !== 'sqlite'
            || $connection->getDatabaseName() !== ':memory:'
            || count($files) !== 1 || ($files[0]->file ?? null) !== ''
            || (int) ($foreignKeys->foreign_keys ?? 0) !== 1) {
            throw new \RuntimeException('Koneksi tes bukan SQLite :memory: yang terisolasi.');
        }

        // Laravel dapat memulihkan PDO dari tes sebelumnya sebelum migrasi.
        // Periksa juga PDO itu, bukan hanya koneksi baru yang akan diganti.
        $cached = \Illuminate\Foundation\Testing\RefreshDatabaseState::$inMemoryConnections['sqlite'] ?? null;
        if ($cached !== null) {
            if ($cached->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
                throw new \RuntimeException('PDO tes tersimpan bukan SQLite.');
            }
            $cachedFiles = $cached->query('PRAGMA database_list')->fetchAll(\PDO::FETCH_OBJ);
            $cachedForeignKeys = $cached->query('PRAGMA foreign_keys')->fetch(\PDO::FETCH_OBJ);
            if (count($cachedFiles) !== 1 || ($cachedFiles[0]->file ?? null) !== ''
                || (int) ($cachedForeignKeys->foreign_keys ?? 0) !== 1) {
                throw new \RuntimeException('PDO tes tersimpan tidak terisolasi.');
            }
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Key dummy hanya untuk database SQLite pengujian, bukan .env pengguna.
        config(['app.key' => 'base64:'.base64_encode(str_repeat('K', 32)), 'app.cipher' => 'AES-256-CBC']);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
    }

    private function unit(): RentalOrderUnit
    {
        $customer = User::factory()->create();
        $category = RentalCategory::create(['name' => 'Uji']);
        $product = RentalProduct::create(['rental_category_id' => $category->id, 'name' => 'Papan', 'base_price' => 100000, 'price_unit' => 'day', 'stock' => 1]);
        $order = RentalOrder::create(['reference' => (string) Str::uuid(), 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay()]);

        return $order->units()->create([
            'rental_product_id' => $product->id, 'product_name' => 'Papan', 'unit_price' => 100000,
            'price_unit' => 'day', 'rental_amount' => 100000, 'starts_on' => now()->addDays(3),
            'event_on' => now()->addDays(3), 'ends_on' => now()->addDays(3), 'recipient_name' => 'Penerima',
            'greeting' => 'Selamat', 'delivery_method' => 'pickup', 'return_method' => 'dropoff', 'status' => 'confirmed',
        ]);
    }

    private function attempt(RentalOrderUnit $unit, string $reference, ?string $session = null, string $business = 'business-test'): RentalXenditAttempt
    {
        $attempt = new RentalXenditAttempt;
        $attempt->forceFill([
            'rental_order_unit_id' => $unit->id,
            'reference_id' => $reference,
            'business_id' => $business,
            'provider_session_id' => $session,
            'environment' => 'test',
            'amount' => 30000,
            'currency' => 'IDR',
        ]);
        $attempt->save();

        return $attempt;
    }

    public function test_attempt_is_not_manual_payment_or_finance_and_url_is_encrypted_and_hidden(): void
    {
        $unit = $this->unit();
        $attempt = $this->attempt($unit, 'attempt-1');
        $url = 'https://checkout-staging.xendit.co/sessions/example';
        $attempt->checkout_url = $url;
        $attempt->save();

        $stored = DB::table('rental_xendit_attempts')->where('id', $attempt->id)->value('checkout_url');
        $this->assertIsString($stored);
        $this->assertNotSame($url, $stored);
        $this->assertStringNotContainsString($url, $stored);
        $fresh = $attempt->fresh();
        $this->assertSame($url, $fresh->checkout_url);
        $this->assertSame('reserved', $fresh->state);
        $this->assertSame((int) $unit->id, (int) $fresh->unit->id);
        $this->assertArrayNotHasKey('checkout_url', $fresh->toArray());
        $this->assertArrayNotHasKey('business_id', $fresh->toArray());
        $this->assertArrayNotHasKey('reference_id', $fresh->toArray());
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('finance_entries', 0);
        $this->assertSame(0, $unit->allocatedNet());
        $this->assertSame(0, $unit->verifiedNet());
    }

    public function test_model_rejects_untrusted_mass_assignment(): void
    {
        $this->expectException(MassAssignmentException::class);
        (new RentalXenditAttempt)->fill(['state' => 'open', 'amount' => 1]);
    }

    public function test_multiple_unresolved_sessions_and_case_distinct_identifiers_are_supported(): void
    {
        $unit = $this->unit();
        $this->attempt($unit, 'attempt-a');
        $this->attempt($unit, 'attempt-b');
        $this->attempt($unit, 'attempt-c', 'ps-AbC');
        $this->attempt($unit, 'attempt-d', 'ps-aBc');
        $this->attempt($unit, 'attempt-e', 'ps-AbC', 'other-business');
        $this->assertDatabaseCount('rental_xendit_attempts', 5);
    }

    public function test_same_reference_is_rejected(): void
    {
        $unit = $this->unit();
        $this->attempt($unit, 'attempt-1');
        $this->expectException(QueryException::class);
        $this->attempt($unit, 'attempt-1');
    }

    public function test_same_session_in_same_account_and_environment_is_rejected(): void
    {
        $unit = $this->unit();
        $this->attempt($unit, 'attempt-1', 'ps-123');
        $this->expectException(QueryException::class);
        $this->attempt($unit, 'attempt-2', 'ps-123');
    }

    public function test_live_environment_is_not_supported_by_this_schema(): void
    {
        $unit = $this->unit();
        $attempt = $this->attempt($unit, 'attempt-1');
        $this->expectException(QueryException::class);
        DB::table('rental_xendit_attempts')->where('id', $attempt->id)->update(['environment' => 'live']);
    }

    public function test_unit_with_attempt_cannot_be_deleted(): void
    {
        $unit = $this->unit();
        $this->attempt($unit, 'attempt-1');
        $this->expectException(QueryException::class);
        $unit->delete();
    }

    public function test_rollback_refuses_to_remove_nonempty_attempt_table(): void
    {
        $this->attempt($this->unit(), 'attempt-1');
        $migration = require database_path('migrations/2026_12_04_000001_create_rental_xendit_attempts_table.php');
        try {
            $migration->down();
            $this->fail('Rollback tabel berisi histori harus ditolak.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('ditolak', $error->getMessage());
        }
        $this->assertTrue(Schema::hasTable('rental_xendit_attempts'));
        $this->assertDatabaseCount('rental_xendit_attempts', 1);
    }
}
