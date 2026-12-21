<?php

namespace Tests\Feature;

use App\Models\FinanceEntry;
use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalProduct;
use App\Models\User;
use App\Models\Voucher;
use App\Notifications\RentalUpdate;
use Illuminate\Support\Facades\DB;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * `php artisan rental:purge-orders` — mengosongkan riwayat pesanan untuk UAT.
 *
 * Aturan yang dijaga:
 *  - yang dihapus hanya data pesanan; katalog (kategori/papan) tetap utuh
 *    sehingga aplikasi langsung bisa dipakai lagi;
 *  - `--dry-run` menghitung tanpa menghapus;
 *  - di produksi `--force` wajib, supaya tidak ada penghapusan tak sengaja;
 *  - `--keep-finance` mempertahankan catatan buku kas dari pembayaran sewa.
 */
class PurgeRentalOrdersTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    private function pesanan(): RentalOrder
    {
        $kategori = RentalCategory::create(['name' => 'Wisuda']);
        $papan = RentalProduct::create([
            'rental_category_id' => $kategori->id,
            'name' => 'Papan Mawar',
            'base_price' => 100000,
            'price_unit' => 'day',
            'stock' => 2,
        ]);

        $customer = User::factory()->create();
        $order = RentalOrder::create([
            'reference' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'confirmation_deadline' => now()->addDay(),
        ]);

        $order->units()->create([
            'rental_product_id' => $papan->id,
            'product_name' => $papan->name,
            'unit_price' => 100000,
            'price_unit' => 'day',
            'rental_amount' => 100000,
            'starts_on' => '2026-12-01',
            'event_on' => '2026-12-02',
            'ends_on' => '2026-12-03',
            'recipient_name' => 'Penerima',
            'greeting' => 'Selamat',
            'delivery_method' => 'pickup',
            'return_method' => 'dropoff',
            'status' => 'confirmed',
        ]);

        return $order;
    }

    public function test_perintah_terdaftar_dengan_pilihan_aman(): void
    {
        $perintah = (string) file_get_contents(app_path('Console/Commands/PurgeRentalOrders.php'));

        foreach (['--dry-run', '--force', '--keep-finance', '--with-notifications'] as $pilihan) {
            $this->assertStringContainsString($pilihan, $perintah, 'Pilihan hilang: '.$pilihan);
        }

        // Urutan hapus wajib anak dulu: pembayaran sebelum unit, unit sebelum pesanan.
        $this->assertLessThan(
            strpos($perintah, "['rental_orders',"),
            strpos($perintah, "['rental_payments',"),
            'Pembayaran harus dihapus sebelum pesanan.'
        );
        $this->assertLessThan(
            strpos($perintah, "['rental_orders',"),
            strpos($perintah, "['rental_order_units',"),
            'Unit harus dihapus sebelum pesanan.'
        );
        // Perintah ini tidak boleh memanggil migrate:fresh (menghapus katalog
        // dan akun juga). Komentar boleh menyebutnya; panggilannya tidak.
        $this->assertStringNotContainsString("'migrate:fresh'", $perintah);
        $this->assertStringNotContainsString('Artisan::call', $perintah);
    }

    public function test_dry_run_tidak_menghapus_apa_pun(): void
    {
        $this->pesanan();

        $this->artisan('rental:purge-orders', ['--dry-run' => true])
            ->expectsOutputToContain('Mode uji')
            ->assertSuccessful();

        $this->assertDatabaseCount('rental_orders', 1);
        $this->assertDatabaseCount('rental_order_units', 1);
    }

    public function test_purge_menghapus_pesanan_tetapi_katalog_tetap_utuh(): void
    {
        $this->pesanan();
        $this->artisan('rental:purge-orders', ['--force' => true])->assertSuccessful();

        $this->assertDatabaseCount('rental_orders', 0);
        $this->assertDatabaseCount('rental_order_units', 0);
        // Justru ini bedanya dengan migrate:fresh: katalog tidak ikut hilang.
        $this->assertDatabaseCount('rental_products', 1);
        $this->assertDatabaseCount('rental_categories', 1);
    }

    public function test_purge_menghitung_dan_menghapus_izin_demo_sebelum_pembayaran_dan_unit(): void
    {
        $order = $this->pesanan();
        $unit = $order->units()->firstOrFail();
        $payment = $unit->payments()->create([
            'amount' => 30000, 'proof_path' => 'demo-hp/tanpa-berkas-test',
            'status' => 'pending', 'submitted_at' => now(),
        ]);
        DB::table('rental_demo_payment_links')->insert([
            'unit_id' => $unit->id, 'issued_by' => $order->customer_id,
            'token_digest' => hash('sha256', 'tes-purge'), 'amount' => 30000,
            'expires_at' => now()->addMinutes(10), 'payment_id' => $payment->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->artisan('rental:purge-orders', ['--dry-run' => true])
            ->expectsOutputToContain('tautan izin pembayaran demo')->assertSuccessful();
        $this->assertDatabaseCount('rental_demo_payment_links', 1);
        $this->assertDatabaseCount('rental_payments', 1);
        $this->artisan('rental:purge-orders', ['--force' => true])->assertSuccessful();
        $this->assertDatabaseCount('rental_demo_payment_links', 0);
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('rental_order_units', 0);
        $this->assertDatabaseCount('rental_products', 1);
    }

    public function test_keep_finance_mempertahankan_catatan_buku_kas(): void
    {
        $this->pesanan();
        FinanceEntry::create([
            'entry_date' => '2026-11-15',
            'period_key' => '2026-11',
            'entry_type' => 'income',
            'category' => 'income',
            'amount' => 100000,
            'source_type' => 'rental_payment',
            'source_id' => 99,
        ]);

        $this->artisan('rental:purge-orders', ['--force' => true, '--keep-finance' => true])->assertSuccessful();
        $this->assertDatabaseCount('finance_entries', 1);

        // Tanpa pilihan itu, catatan kas dari sewa ikut dibersihkan.
        $this->artisan('rental:purge-orders', ['--force' => true])->assertSuccessful();
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_purge_mengembalikan_kuota_sewa_dan_hanya_menghapus_notifikasi_sewa(): void
    {
        $order = $this->pesanan();
        $voucher = Voucher::create([
            'code' => 'UJI', 'description' => 'Voucher uji', 'type' => 'fixed',
            'value' => 10000, 'min_order' => 0, 'used_count' => 2, 'is_active' => true,
        ]);
        DB::table('rental_voucher_usages')->insert([
            'voucher_id' => $voucher->id, 'rental_order_id' => $order->id,
            'customer_id' => $order->customer_id, 'discount_amount' => 10000,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $manual = FinanceEntry::create([
            'entry_date' => '2026-11-15', 'period_key' => '2026-11', 'entry_type' => 'expense',
            'category' => 'operational', 'amount' => 1000, 'source_type' => 'manual',
        ]);
        DB::table('audit_logs')->insert(['action' => 'uji.tetap', 'actor_id' => $order->customer_id]);
        foreach ([RentalUpdate::class, 'App\\Notifications\\Lain'] as $type) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(), 'type' => $type, 'notifiable_type' => User::class,
                'notifiable_id' => $order->customer_id, 'data' => '{"rental_order_id":1}',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->artisan('rental:purge-orders', ['--dry-run' => true, '--with-notifications' => true])->assertSuccessful();
        $this->assertSame(2, (int) $voucher->fresh()->used_count);
        $this->assertDatabaseCount('notifications', 2);

        $this->artisan('rental:purge-orders', ['--force' => true, '--with-notifications' => true])->assertSuccessful();
        $this->assertSame(1, (int) $voucher->fresh()->used_count);
        $this->assertDatabaseCount('rental_voucher_usages', 0);
        $this->assertDatabaseMissing('notifications', ['type' => RentalUpdate::class]);
        $this->assertDatabaseHas('notifications', ['type' => 'App\\Notifications\\Lain']);
        $this->assertDatabaseCount('vouchers', 1);
        $this->assertDatabaseHas('finance_entries', ['id' => $manual->id, 'source_type' => 'manual']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'uji.tetap']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_hanya_notifikasi_pesanan_tetap_dapat_dihapus_tanpa_pesanan(): void
    {
        $user = User::factory()->create();
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => RentalUpdate::class, 'notifiable_type' => User::class,
            'notifiable_id' => $user->id, 'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->artisan('rental:purge-orders', ['--force' => true, '--with-notifications' => true])->assertSuccessful();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_aturan_penjagaan_produksi(): void
    {
        // Fungsi murni: tidak perlu mengubah APP_ENV saat tes berjalan.
        $this->assertTrue(\App\Console\Commands\PurgeRentalOrders::wajibForce(true, false));
        $this->assertFalse(\App\Console\Commands\PurgeRentalOrders::wajibForce(true, true));
        $this->assertFalse(\App\Console\Commands\PurgeRentalOrders::wajibForce(false, false));

        // Perintah benar-benar memakai aturan itu, bukan salinan logika lain.
        $perintah = (string) file_get_contents(app_path('Console/Commands/PurgeRentalOrders.php'));
        $this->assertStringContainsString('self::wajibForce(', $perintah);
    }
}
