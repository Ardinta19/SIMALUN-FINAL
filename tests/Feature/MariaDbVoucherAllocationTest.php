<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalProduct;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\MariaDbIsolationGuard;
use Tests\TestCase;

/**
 * Tes fungsional satu koneksi, bukan tes konkurensi.
 * Tidak menggunakan RefreshDatabase, migrasi, seeder atau pembersihan tabel.
 * Data contoh berada dalam transaksi luar yang selalu di-rollback; nilai
 * AUTO_INCREMENT MariaDB masih dapat bertambah meskipun transaksi rollback.
 */
class MariaDbVoucherAllocationTest extends TestCase
{
    private ?Connection $testConnection = null;

    private ?PDO $testPdo = null;

    protected function setUp(): void
    {
        if (getenv('SIMALUN_CONFIRM_MARIADB_VOUCHER_TEST') !== 'uji-voucher-berkah-uji-konkurensi') {
            $this->markTestSkipped('Tes MariaDB khusus memerlukan konfirmasi eksplisit.');
        }
        $customConfigCache = getenv('APP_CONFIG_CACHE');
        if (($customConfigCache !== false && $customConfigCache !== '')
            || is_file(dirname(__DIR__, 2).'/bootstrap/cache/config.php')) {
            throw new RuntimeException('Tes MariaDB tidak menerima cache konfigurasi.');
        }

        parent::setUp();

        $mysql = config('database.connections.mysql');
        if (! is_array($mysql) || config('database.default') !== 'mysql'
            || ($mysql['driver'] ?? null) !== 'mysql'
            || ($mysql['database'] ?? null) !== MariaDbIsolationGuard::DATABASE
            || ($mysql['host'] ?? null) !== '127.0.0.1' || (string) ($mysql['port'] ?? '') !== '3306'
            || ! empty($mysql['url']) || ! empty($mysql['unix_socket']) || ! empty($mysql['prefix'])
            || isset($mysql['read']) || isset($mysql['write']) || ($mysql['strict'] ?? null) !== true
            || $this->app->configurationIsCached() || ! $this->app->environment('testing')
            || config('session.driver') !== 'array' || config('cache.default') !== 'array'
            || config('queue.default') !== 'sync') {
            throw new RuntimeException('Konfigurasi awal tes MariaDB tidak memenuhi pengaman.');
        }

        $connection = DB::connection('mysql');
        $server = $connection->selectOne('SELECT DATABASE() AS database_name, @@port AS port, @@datadir AS datadir, VERSION() AS version, @@default_storage_engine AS engine, @@SESSION.sql_mode AS sql_mode');
        $schema = $connection->selectOne('SELECT DEFAULT_CHARACTER_SET_NAME AS charset, DEFAULT_COLLATION_NAME AS collation_name FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()');
        $expectedDatadir = getenv('SIMALUN_EXPECTED_MARIADB_DATADIR');
        $expectedStorage = getenv('SIMALUN_GUARDED_TEST_STORAGE');
        MariaDbIsolationGuard::assertTargetSafe([
            // Konfirmasi khusus tes sudah diperiksa sebelum bootstrap.
            'confirmation' => MariaDbIsolationGuard::CONFIRMATION,
            'environment' => $this->app->environment(), 'cached' => $this->app->configurationIsCached(),
            'connection' => config('database.default'), 'driver' => $mysql['driver'],
            'database' => $mysql['database'], 'host' => $mysql['host'], 'port' => $mysql['port'],
            'url' => $mysql['url'] ?? null, 'socket' => $mysql['unix_socket'] ?? null,
            'prefix' => $mysql['prefix'] ?? null, 'read_write' => isset($mysql['read']) || isset($mysql['write']),
            'strict' => $mysql['strict'], 'charset' => $mysql['charset'] ?? null,
            'collation' => $mysql['collation'] ?? null,
            'expected_datadir' => is_string($expectedDatadir) ? realpath($expectedDatadir) : false,
            'expected_storage' => is_string($expectedStorage) ? realpath($expectedStorage) : false,
        ], [
            'database' => $server->database_name ?? null, 'port' => $server->port ?? null,
            'version' => $server->version ?? null, 'engine' => $server->engine ?? null,
            'charset' => $schema->charset ?? null, 'collation' => $schema->collation_name ?? null,
            'sql_mode' => $server->sql_mode ?? null, 'datadir' => realpath((string) ($server->datadir ?? '')),
            'storage' => realpath($this->app->storagePath()), 'application_root' => realpath(base_path()),
        ]);

        // Rollback hanya melindungi tabel transaksional; trigger yang terlihat
        // juga ditolak karena bisa memiliki efek di luar tabel-tabel ini.
        $tables = ['users', 'rental_categories', 'rental_products', 'vouchers', 'rental_orders',
            'rental_order_units', 'rental_payments', 'rental_payment_refunds', 'rental_voucher_usages',
            'rental_transport_quote_events'];
        $parameters = implode(',', array_fill(0, count($tables), '?'));
        $metadata = $connection->select("SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME IN ($parameters)", $tables);
        $engines = [];
        foreach ($metadata as $item) {
            $engines[(string) $item->table_name] = (string) $item->engine;
        }
        foreach ($tables as $table) {
            if (strcasecmp($engines[$table] ?? '', 'InnoDB') !== 0) {
                throw new RuntimeException('Tabel tes hilang atau bukan InnoDB.');
            }
        }
        $triggers = $connection->selectOne("SELECT COUNT(*) AS total FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE IN ($parameters)", $tables);
        $triggerCount = $triggers->total ?? null;
        if ((! is_int($triggerCount) && ! is_string($triggerCount))
            || filter_var($triggerCount, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) !== 0) {
            throw new RuntimeException('Tabel tes memiliki trigger atau inventaris tidak tersedia.');
        }
        if ($connection->transactionLevel() !== 0 || $connection->getPdo()->inTransaction()) {
            throw new RuntimeException('Transaksi MariaDB sudah aktif sebelum tes.');
        }

        Notification::fake();
        $this->testPdo = $connection->getPdo();
        $connection->beginTransaction();
        $this->testConnection = $connection;
    }

    protected function tearDown(): void
    {
        $healthy = true;
        try {
            if ($this->testConnection !== null) {
                $healthy = $this->testConnection->transactionLevel() === 1
                    && $this->testConnection->getPdo() === $this->testPdo
                    && $this->testPdo !== null && $this->testPdo->inTransaction();
                if ($this->testConnection->transactionLevel() > 0) {
                    $this->testConnection->rollBack(0);
                }
            }
        } finally {
            parent::tearDown();
        }
        if (! $healthy) {
            throw new RuntimeException('Transaksi luar berubah; periksa data uji tanpa pembersihan otomatis.');
        }
    }

    /** @return array{User, RentalOrder, \App\Models\RentalOrderUnit, \App\Models\RentalOrderUnit} */
    private function scenario(string $status, int $percent = 10): array
    {
        $unique = str_replace('-', '', (string) Str::uuid());
        $customer = User::factory()->create(['role' => 'customer', 'email' => $unique.'@example.test']);
        $category = RentalCategory::create(['name' => 'Uji-'.$unique]);
        $product = RentalProduct::create([
            'rental_category_id' => $category->id, 'name' => 'Papan uji',
            'base_price' => 100000, 'price_unit' => 'day', 'stock' => 2,
        ]);
        $voucher = Voucher::create([
            'code' => 'UJI'.strtoupper(substr($unique, 0, 24)), 'description' => 'Voucher uji', 'type' => 'percent',
            'value' => $percent, 'scope' => Voucher::SCOPE_RENTAL_TRANSPORT,
        ]);
        $order = RentalOrder::create([
            'reference' => (string) Str::uuid(), 'customer_id' => $customer->id,
            'confirmation_deadline' => now()->addDay(), 'voucher_id' => $voucher->id,
            'voucher_code' => $voucher->code, 'discount_amount' => 20000,
        ]);
        $order->voucherUsage()->create([
            'voucher_id' => $voucher->id, 'customer_id' => $customer->id, 'discount_amount' => 20000,
        ]);
        $base = [
            'rental_product_id' => $product->id, 'product_name' => 'Papan uji',
            'unit_price' => 100000, 'price_unit' => 'day', 'rental_amount' => 100000,
            'starts_on' => now()->addDays(3), 'event_on' => now()->addDays(3),
            'ends_on' => now()->addDays(3), 'recipient_name' => 'Penerima uji',
            'greeting' => 'Selamat', 'delivery_method' => 'pickup',
            'return_method' => 'dropoff', 'status' => 'confirmed', 'discount_amount' => 10000,
        ];
        $first = $order->units()->create($base);
        $second = $order->units()->create(array_merge($base, [
            'delivery_method' => 'delivery', 'delivery_address' => 'Alamat uji',
            'transport_quote' => 100000, 'transport_quote_version' => 1,
        ]));
        $first->payments()->create([
            'amount' => 90000, 'status' => $status, 'submitted_at' => now(),
            'verified_at' => $status === 'verified' ? now() : null,
            'proof_path' => 'fixture-tanpa-file',
        ]);

        return [$customer, $order, $first, $second];
    }

    public static function paymentStatuses(): array
    {
        return [['verified'], ['pending']];
    }

    #[DataProvider('paymentStatuses')]
    public function test_approved_transport_preserves_payment_and_redistributes_discount(string $status): void
    {
        [$customer, $order, $first, $second] = $this->scenario($status);
        $this->assertSame(90000, $first->fresh()->payableAmount());
        $this->assertSame(90000, $first->allocatedNet());

        $this->actingAs($customer)
            ->post(route('rental.transport.approve', $second), ['version' => 1])
            ->assertSessionHasNoErrors();

        $this->assertSame(90000, $first->fresh()->payableAmount());
        $this->assertSame(10000, (int) $first->fresh()->discount_amount);
        $this->assertSame(20000, (int) $second->fresh()->discount_amount);
        $this->assertSame(30000, (int) $order->fresh()->discount_amount);
        $this->assertSame(30000, (int) $order->voucherUsage()->firstOrFail()->discount_amount);
        $this->assertNotNull($second->fresh()->transport_approved_at);
    }

    public function test_insufficient_capacity_rejects_and_rolls_back_approval(): void
    {
        [$customer, $order, $first, $second] = $this->scenario('verified', 100);
        $this->actingAs($customer)
            ->post(route('rental.transport.approve', $second), ['version' => 1])
            ->assertSessionHasErrors('transport');

        $this->assertNull($second->fresh()->transport_approved_at);
        $this->assertSame(0, $second->transportQuoteEvents()->count());
        $this->assertSame(10000, (int) $first->fresh()->discount_amount);
        $this->assertSame(10000, (int) $second->fresh()->discount_amount);
        $this->assertSame(20000, (int) $order->fresh()->discount_amount);
        $this->assertSame(20000, (int) $order->voucherUsage()->firstOrFail()->discount_amount);
        $this->assertSame(90000, $first->allocatedNet());
    }
}
