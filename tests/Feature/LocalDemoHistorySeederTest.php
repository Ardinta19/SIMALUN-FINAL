<?php

namespace Tests\Feature;

use App\Models\FinanceEntry;
use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalProduct;
use App\Models\User;
use Database\Seeders\LocalDemoHistorySeeder;
use RuntimeException;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

class LocalDemoHistorySeederTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    public function test_riwayat_fiktif_terhubung_dan_tidak_berlipat(): void
    {
        $customer = User::factory()->create(['email' => 'customer@test.com', 'role' => 'customer', 'is_active' => true]);
        User::factory()->create(['email' => 'admin@test.com', 'role' => 'admin', 'is_active' => true]);
        $category = RentalCategory::create(['name' => 'Kategori demo', 'is_active' => true]);
        foreach ([100000, 200000, 300000] as $price) {
            RentalProduct::create(['rental_category_id' => $category->id, 'name' => 'Produk '.$price, 'base_price' => $price, 'price_unit' => 'day', 'stock' => 1, 'is_active' => true]);
        }
        (new LocalDemoHistorySeeder)->run();
        $orders = RentalOrder::where('customer_id', $customer->id)->with('units.payments')->get();
        $this->assertCount(3, $orders);
        foreach ($orders as $order) {
            $unit = $order->units->sole();
            $payment = $unit->payments->sole();
            $this->assertSame('returned', $unit->progress);
            $this->assertSame('verified', $payment->status);
            $this->assertSame((int) $unit->payableAmount(), $unit->verifiedNet());
            $this->assertDatabaseHas('finance_entries', ['id' => $payment->finance_entry_id, 'source_type' => 'rental_payment', 'source_id' => $payment->id, 'amount' => $payment->amount]);
        }
        $this->assertSame(3, FinanceEntry::where('source_type', 'rental_payment')->count());
        $this->assertSame(3, FinanceEntry::where('source_type', 'manual')->count());
        try {
            (new LocalDemoHistorySeeder)->run();
            $this->fail('Pengulangan harus ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('sudah ada', $e->getMessage());
        }
        $this->assertSame(3, RentalOrder::count());
        $this->assertSame(6, FinanceEntry::count());
    }

    public function test_seeder_menolak_lingkungan_produksi(): void
    {
        $original = app()->environment();
        app()->instance('env', 'production');
        try {
            (new LocalDemoHistorySeeder)->run();
            $this->fail('Produksi harus ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ditolak', $e->getMessage());
        } finally {
            app()->instance('env', $original);
        }
        $this->assertSame(0, RentalOrder::count());
        $this->assertSame(0, FinanceEntry::count());
    }
}
