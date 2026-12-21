<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalProduct;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InMemorySqliteGuard;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

/** Perjalanan serial, SQLite in-memory saja; bukan uji browser atau konkurensi. */
class RentalDemoJourneyTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    public static function attemptTableCases(): array
    {
        return [
            'tabel upaya ada' => [false],
            'tabel upaya belum dimigrasi' => [true],
        ];
    }

    #[DataProvider('attemptTableCases')]
    public function test_pesanan_dari_keranjang_sampai_pengembalian_dengan_pembayaran_manual(bool $withoutAttemptTable): void
    {
        if ($withoutAttemptTable) {
            // DDL hanya di SQLite in-memory yang sudah dijaga DAN di dalam
            // transaksi, sehingga rollback tes memulihkan tabel sesudahnya.
            $this->assertSame('sqlite', config('database.default'));
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
            InMemorySqliteGuard::assertSafe(DB::connection()->getPdo());
            $this->assertTrue(DB::connection()->getPdo()->inTransaction());
            Schema::dropIfExists('rental_xendit_attempts');
        }

        // Adapter palsu, tanpa Storage::fake() dan tanpa menulis/membersihkan
        // storage pengguna. File unggahan juga hanya fixture dalam memori.
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('putFileAs')->times(4)->andReturn('simulasi/tidak-ada-file.jpg');
        $disk->shouldReceive('delete')->once()->with('simulasi/tidak-ada-file.jpg')->andReturn(true);
        Storage::set('local', $disk);

        $customer = User::factory()->create(['role' => 'customer']);
        $other = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->create(['role' => 'admin']);
        $category = RentalCategory::create(['name' => 'Demo']);
        $product = RentalProduct::create([
            'rental_category_id' => $category->id, 'name' => 'Papan Demo',
            'base_price' => 100000, 'price_unit' => 'day', 'stock' => 1,
        ]);
        $date = now('Asia/Jakarta')->addDays(5)->toDateString();

        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1])->assertSessionHasNoErrors();
        $key = array_key_first(session('rental_cart'));
        $this->assertNotNull($key);
        $this->post(route('rental.checkout.store'), [
            'terms' => 1,
            'units' => [$key => [
                'event_on' => $date, 'ends_on' => $date,
                'recipient_name' => 'Penerima', 'greeting' => 'Selamat',
                'delivery_method' => 'pickup', 'return_method' => 'dropoff',
            ]],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('rental_orders', 1);
        $order = RentalOrder::with('units')->firstOrFail();
        $this->assertCount(1, $order->units);
        $unit = $order->units->first();
        $this->assertSame('pending', $unit->status);
        $this->assertSame(100000, $unit->payableAmount());

        $this->post(route('rental.payment.store', $unit), [
            'amount' => 30000, 'proof' => UploadedFile::fake()->image('bukti-awal.jpg'),
        ])->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('rental_payments', 0);
        $this->actingAs($admin)->post(route('admin.rental.confirm', $unit))->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $unit->fresh()->status);

        $this->actingAs($customer)->post(route('rental.payment.store', $unit), [
            'amount' => 30000, 'proof' => UploadedFile::fake()->image('bukti-dp.jpg'),
        ])->assertSessionHasNoErrors();
        $payment = $unit->payments()->firstOrFail();
        $this->actingAs($other)->get(route('rental.payment.proof', $payment))->assertForbidden();
        $this->assertDatabaseCount('finance_entries', 0);

        $this->actingAs($admin)->post(route('admin.rental.design.store', $unit), [
            'image' => UploadedFile::fake()->image('desain.jpg'),
        ])->assertSessionHasNoErrors();
        $preview = $unit->previews()->firstOrFail();
        $this->actingAs($other)->get(route('rental.design.image', $preview))->assertForbidden();
        $this->actingAs($customer)->post(route('rental.design.respond', $preview), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $preview->fresh()->status);

        $progress = route('admin.rental.progress.advance', $unit);
        $this->actingAs($admin)->post($progress, ['expected_progress' => 'waiting'])->assertSessionHasNoErrors();
        $this->post($progress, ['expected_progress' => 'production'])->assertSessionHasNoErrors();
        $this->post($progress, ['expected_progress' => 'ready'])->assertSessionHasErrors('progress');
        $this->post(route('admin.rental.payment.verify', $payment))->assertSessionHasNoErrors();
        $this->post(route('admin.rental.payment.verify', $payment))->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('finance_entries', 1);
        $this->post($progress, ['expected_progress' => 'ready'])->assertSessionHasErrors('progress');

        $this->actingAs($customer)->post(route('rental.payment.store', $unit), [
            'amount' => 70000, 'proof' => UploadedFile::fake()->image('bukti-lunas.jpg'),
        ])->assertSessionHasNoErrors();
        $second = $unit->payments()->whereKeyNot($payment->id)->firstOrFail();
        $this->actingAs($admin)->post(route('admin.rental.payment.verify', $second))->assertSessionHasNoErrors();
        $this->assertSame(100000, $unit->fresh()->verifiedNet());
        $this->assertDatabaseCount('finance_entries', 2);
        $this->post($progress, ['expected_progress' => 'ready'])->assertSessionHasNoErrors();
        $this->post($progress, ['expected_progress' => 'handed_over'])->assertSessionHasNoErrors();
        $this->assertSame('returned', $unit->fresh()->progress);
        $this->assertSame(4, $unit->progressEvents()->count());
        $this->actingAs($customer)->get(route('rental.orders.unit', [$order, $unit]))
            ->assertOk()->assertSee('Sudah dikembalikan');
    }
}
