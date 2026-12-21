<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Models\RentalPaymentSetting;
use Illuminate\Support\Str;
use Tests\TestCase;

class RentalPaymentSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_set_payment_instructions_visible_to_owner_with_wib_deadline(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-22 12:00:00', 'Asia/Jakarta'));
        $admin = User::factory()->create(); $admin->forceFill(['role' => 'admin'])->save();
        $customer = User::factory()->create(); $customer->forceFill(['role' => 'customer'])->save();
        $category = RentalCategory::create(['name' => 'Wisuda']);
        $product = RentalProduct::create(['rental_category_id' => $category->id, 'name' => 'Papan', 'base_price' => 100, 'price_unit' => 'day', 'stock' => 1]);
        $order = RentalOrder::create(['reference' => (string) Str::uuid(), 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay()]);
        $unit = $order->units()->create(['rental_product_id' => $product->id, 'product_name' => 'Papan', 'unit_price' => 100, 'price_unit' => 'day', 'rental_amount' => 100, 'starts_on' => '2026-12-02', 'event_on' => '2026-12-02', 'ends_on' => '2026-12-02', 'recipient_name' => 'Penerima', 'greeting' => 'Selamat', 'delivery_method' => 'pickup', 'return_method' => 'dropoff', 'status' => 'confirmed']);
        $url = route('admin.rental.payment-settings.update');
        $this->actingAs($customer)->put($url, ['instructions' => 'Jangan tersimpan'])->assertRedirect(route('customer.dashboard'));
        $this->assertDatabaseCount('rental_payment_settings', 0);
        $this->actingAs($admin)->put($url, ['instructions' => 'Transfer ke rekening usaha'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('rental_payment_settings', ['id' => 1, 'instructions' => 'Transfer ke rekening usaha']);
        $this->assertSame('2026-12-01 23:59:59', $unit->plannedPaymentDeadline()->format('Y-m-d H:i:s'));
        $this->actingAs($customer)->get(route('rental.orders.unit', [$order, $unit]))->assertOk()->assertSee('Transfer ke rekening usaha')->assertSee('01/12/2026 23:59');
    }
    public function test_admin_configures_qris_and_whatsapp_for_customer_and_can_replace_or_remove_qris(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(); $admin->forceFill(['role' => 'admin'])->save();
        $customer = User::factory()->create(); $customer->forceFill(['role' => 'customer'])->save();
        $category = RentalCategory::create(['name' => 'Wisuda']);
        $product = RentalProduct::create(['rental_category_id' => $category->id, 'name' => 'Papan', 'base_price' => 100, 'price_unit' => 'day', 'stock' => 1]);
        $order = RentalOrder::create(['reference' => (string) Str::uuid(), 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay()]);
        $unit = $order->units()->create(['rental_product_id' => $product->id, 'product_name' => 'Papan', 'unit_price' => 100, 'price_unit' => 'day', 'rental_amount' => 100, 'starts_on' => now()->addDays(3), 'event_on' => now()->addDays(3), 'ends_on' => now()->addDays(3), 'recipient_name' => 'Penerima', 'greeting' => 'Selamat', 'delivery_method' => 'pickup', 'return_method' => 'dropoff', 'status' => 'confirmed']);
        $url = route('admin.rental.payment-settings.update');
        $this->actingAs($customer)->post($url, ['_method' => 'PUT', 'qris' => UploadedFile::fake()->image('qr.png')])->assertRedirect(route('customer.dashboard'));
        $this->assertDatabaseCount('rental_payment_settings', 0);
        $this->actingAs($admin)->post($url, ['_method' => 'PUT', 'qris' => UploadedFile::fake()->image('qr.png'), 'whatsapp_number' => '6281234567890'])->assertSessionHasNoErrors();
        $path = RentalPaymentSetting::findOrFail(1)->qris_path;
        Storage::disk('local')->assertExists($path);
        // Tamu tidak boleh melihat gambar QRIS pembayaran. actingAs($admin) di
        // atas masih menempel pada test ini, jadi guard auth dikosongkan dulu.
        $this->app['auth']->forgetGuards();
        $this->get(route('rental.payment.qris'))->assertRedirect(route('login'));
        $response = $this->actingAs($customer)->get(route('rental.payment.qris'))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get(route('rental.orders.unit', [$order, $unit]))->assertOk()->assertSee('Bayar melalui QRIS')->assertSee('https://wa.me/6281234567890', false)->assertSee('Kirim bukti pembayaran');
        $this->actingAs($admin)->post($url, ['_method' => 'PUT', 'whatsapp_number' => 'https://example.com'])->assertSessionHasErrors('whatsapp_number');
        $this->post($url, ['_method' => 'PUT', 'remove_qris' => 1, 'qris' => UploadedFile::fake()->image('other.png')])->assertSessionHasErrors('qris');
        $this->post($url, ['_method' => 'PUT', 'qris' => UploadedFile::fake()->image('other.png')])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($path);
        $newPath = RentalPaymentSetting::findOrFail(1)->qris_path;
        Storage::disk('local')->assertExists($newPath);
        $this->post($url, ['_method' => 'PUT', 'remove_qris' => 1])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($newPath);
        $this->get(route('rental.payment.qris'))->assertNotFound();
    }
    public function test_admin_local_can_install_demo_qris_and_customer_sees_demo_payment_display(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(); $admin->forceFill(['role' => 'admin'])->save();
        $customer = User::factory()->create(); $customer->forceFill(['role' => 'customer'])->save();
        $category = RentalCategory::create(['name' => 'Wisuda']);
        $product = RentalProduct::create(['rental_category_id' => $category->id, 'name' => 'Papan', 'base_price' => 100, 'price_unit' => 'day', 'stock' => 1]);
        $order = RentalOrder::create(['reference' => (string) Str::uuid(), 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay()]);
        $unit = $order->units()->create(['rental_product_id' => $product->id, 'product_name' => 'Papan', 'unit_price' => 100, 'price_unit' => 'day', 'rental_amount' => 100, 'starts_on' => now()->addDays(3), 'event_on' => now()->addDays(3), 'ends_on' => now()->addDays(3), 'recipient_name' => 'Penerima', 'greeting' => 'Selamat', 'delivery_method' => 'pickup', 'return_method' => 'dropoff', 'status' => 'confirmed']);

        $demoUrl = route('admin.rental.payment-settings.demo-qris');

        // Pelanggan tidak boleh memasang QR demo, dan percobaannya tidak
        // boleh menciptakan pengaturan pembayaran apa pun.
        $this->actingAs($customer)->post($demoUrl)->assertRedirect(route('customer.dashboard'));
        $this->assertDatabaseCount('rental_payment_settings', 0);

        $this->actingAs($admin)->post($demoUrl)->assertSessionHasNoErrors();

        $setting = RentalPaymentSetting::findOrFail(1);
        $this->assertSame('rental-qris/qris-demo-siberkah.png', $setting->qris_path);
        $this->assertTrue($setting->isDemoQris());
        Storage::disk('local')->assertExists($setting->qris_path);

        // Halaman unit pelanggan menampilkan lembar bayar demo yang jujur,
        // sambil tetap menyisakan langkah nominal + bukti untuk diverifikasi.
        $response = $this->actingAs($customer)->get(route('rental.orders.unit', [$order, $unit]));
        $response->assertOk()
            ->assertSee('QRIS Demo — Bukan pembayaran sungguhan')
            ->assertSee('Demo lokal')
            ->assertSee('Merchant demo: Berkah Kreatif')
            ->assertSee('Pembayaran demo (QRIS demo lokal)')
            ->assertSee('tidak akan memindahkan uang sungguhan')
            ->assertSee('Kirim bukti pembayaran')
            ->assertSee('data-demo-pay', false)
            ->assertSee('data-demo-base', false)
            ->assertSee('data-demo-qr', false)
            ->assertSee('data-demo-amount-label', false)
            ->assertSee('DP minimum · Rp 100')
            ->assertSee('Pelunasan sisa · Rp 100');
        // Referensi order ikut terbawa ke lembar demo sehingga QR yang
        // digambar skrip untuk order ini berbeda dari order lain.
        $this->assertStringContainsString('data-demo-reference="'.$order->reference.'"', $response->getContent());

        // Bila alamat situs masih localhost, lembar demo memperingatkan
        // pelanggan bahwa tautan QR tidak akan terbuka dari HP.
        app('url')->forceRootUrl('http://127.0.0.1:8000');
        $this->actingAs($customer)->get(route('rental.orders.unit', [$order, $unit]))
            ->assertOk()
            ->assertSee('Tautan QR saat ini menunjuk alamat komputer ini');
    }
    public function test_demo_payment_page_is_public_in_local_shows_qr_amounts_and_is_closed_in_production(): void
    {
        // Tautan hasil pindaian QR: tanpa login, hanya tampilan referensi dan
        // nominal demo dari parameter QR. Tidak ada aksi uang di halaman ini.
        $url = route('rental.payment.demo', [
            'reference' => 'BK-261221-001', 'nominal' => 27000,
            'tagihan' => 90000, 'dp' => 27000, 'sisa' => 90000,
        ]);

        $this->get($url)
            ->assertOk()
            ->assertSee('QRIS Demo — Bukan pembayaran sungguhan')
            ->assertSee('BK-261221-001')
            ->assertSee('Rp 27.000')
            ->assertSee('Rp 90.000')
            ->assertSee('Dipilih dari QR')
            ->assertSee('Salin nominal demo');

        // Di luar local/testing tautan demo yang sama tidak boleh terbuka.
        $this->app['env'] = 'production';
        $this->get($url)->assertNotFound();
    }
}
