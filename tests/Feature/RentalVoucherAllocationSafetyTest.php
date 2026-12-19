<?php

namespace Tests\Feature;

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

class RentalVoucherAllocationSafetyTest extends TestCase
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
            throw new \RuntimeException('Tes hanya boleh memakai SQLite :memory: dengan foreign key aktif dan tanpa DB_URL.');
        }

        $connection = DB::connection('sqlite');
        if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Koneksi tes bukan SQLite :memory:.');
        }
        InMemorySqliteGuard::assertSafe($connection->getPdo());
        $cached = RefreshDatabaseState::$inMemoryConnections['sqlite'] ?? null;
        if ($cached !== null) {
            InMemorySqliteGuard::assertSafe($cached);
        }
    }

    /** @return array{0:User,1:RentalOrder,2:\App\Models\RentalOrderUnit,3:\App\Models\RentalOrderUnit} */
    private function scenario(string $status, int $voucherPercent = 10): array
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
            'value' => $voucherPercent, 'scope' => Voucher::SCOPE_RENTAL_TRANSPORT,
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

        return [$customer, $order, $first, $second];
    }

    public static function paymentStatuses(): array
    {
        return [['verified'], ['pending']];
    }

    #[DataProvider('paymentStatuses')]
    public function test_approved_transport_preserves_allocated_unit_and_moves_extra_discount(string $status): void
    {
        [$customer, $order, $first, $second] = $this->scenario($status);
        $this->assertSame(90000, $first->fresh()->payableAmount());
        $this->assertSame(90000, $first->allocatedNet());

        $this->actingAs($customer)
            ->post(route('rental.transport.approve', $second), ['version' => 1])
            ->assertSessionHasNoErrors();

        $first->refresh();
        $second->refresh();
        $this->assertSame(90000, $first->payableAmount());
        $this->assertSame(10000, (int) $first->discount_amount);
        $this->assertSame(20000, (int) $second->discount_amount);
        $this->assertSame(30000, (int) $order->fresh()->discount_amount);
        $this->assertSame(30000, (int) $order->voucherUsage()->firstOrFail()->discount_amount);
        $this->assertNotNull($second->transport_approved_at);
    }

    public function test_insufficient_discount_capacity_rolls_back_transport_approval(): void
    {
        // Simulasikan data historis yang tidak konsisten; jangan diam-diam
        // mengurangi diskon atau mengubah pembayaran untuk memaksakan hasil.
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

    public function test_free_transport_keeps_paid_unit_discount(): void
    {
        [, $order, $first, $second] = $this->scenario('verified');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.rental.transport.quote', $second), ['amount' => 0])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($second->fresh()->transport_approved_at);
        $this->assertSame(90000, $first->fresh()->payableAmount());
        $this->assertSame(10000, (int) $first->fresh()->discount_amount);
        $this->assertSame(10000, (int) $second->fresh()->discount_amount);
        $this->assertSame(20000, (int) $order->fresh()->discount_amount);
    }
}
