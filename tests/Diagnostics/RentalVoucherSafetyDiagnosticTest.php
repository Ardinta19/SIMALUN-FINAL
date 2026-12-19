<?php

namespace Tests\Diagnostics;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalProduct;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InMemorySqliteGuard;
use Tests\TestCase;

/**
 * Diagnostik RED: tidak termasuk suite phpunit.xml Unit/Feature.
 * Ekspektasi adalah invarian yang diinginkan; implementasi saat ini diketahui
 * melanggarnya. Jangan menafsirkan kegagalan sebagai kerusakan data pengguna.
 */
class RentalVoucherSafetyDiagnosticTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        // RefreshDatabase dapat menjalankan migrate:fresh. Periksa SEBELUM itu,
        // termasuk PDO yang mungkin dipakai kembali dari tes lain dalam proses.
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.driver') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || ! empty(config('database.connections.sqlite.url'))
            || config('database.connections.sqlite.foreign_key_constraints') !== true) {
            throw new \RuntimeException('Diagnostik hanya boleh memakai SQLite :memory: dengan foreign key aktif dan tanpa DB_URL.');
        }

        $connection = DB::connection('sqlite');
        if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Koneksi diagnostik bukan SQLite :memory:.');
        }
        InMemorySqliteGuard::assertSafe($connection->getPdo());
        $cached = RefreshDatabaseState::$inMemoryConnections['sqlite'] ?? null;
        if ($cached !== null) {
            InMemorySqliteGuard::assertSafe($cached);
        }
    }

    public static function paymentStatuses(): array
    {
        return [['verified'], ['pending']];
    }

    #[DataProvider('paymentStatuses')]
    public function test_approved_transport_must_not_reduce_another_units_bill_below_allocated_payment(string $status): void
    {
        Notification::fake();
        $customer = User::factory()->create(['role' => 'customer']);
        $category = RentalCategory::create(['name' => 'Uji voucher']);
        $product = RentalProduct::create([
            'rental_category_id' => $category->id, 'name' => 'Papan',
            'base_price' => 100000, 'price_unit' => 'day', 'stock' => 2,
        ]);
        $voucher = Voucher::create([
            'code' => 'UJI10', 'description' => 'Voucher uji', 'type' => 'percent',
            'value' => 10, 'scope' => Voucher::SCOPE_RENTAL_TRANSPORT,
        ]);
        $order = RentalOrder::create([
            'reference' => (string) Str::uuid(), 'customer_id' => $customer->id,
            'confirmation_deadline' => now()->addDay(), 'voucher_id' => $voucher->id,
            'voucher_code' => $voucher->code, 'discount_amount' => 20000,
        ]);
        $base = [
            'rental_product_id' => $product->id, 'product_name' => 'Papan',
            'unit_price' => 100000, 'price_unit' => 'day', 'rental_amount' => 100000,
            'starts_on' => now()->addDays(3), 'event_on' => now()->addDays(3),
            'ends_on' => now()->addDays(3), 'recipient_name' => 'Penerima',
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

        $this->assertSame(90000, $first->fresh()->payableAmount());
        $this->assertSame(90000, $first->allocatedNet());

        $this->actingAs($customer)
            ->post(route('rental.transport.approve', $second), ['version' => 1])
            ->assertSessionHasNoErrors();

        $fresh = $first->fresh();
        $this->assertGreaterThanOrEqual(
            $fresh->allocatedNet(),
            $fresh->payableAmount(),
            'Persetujuan ongkos unit lain tidak boleh membuat tagihan lebih kecil dari pembayaran teralokasi.'
        );
    }
}
