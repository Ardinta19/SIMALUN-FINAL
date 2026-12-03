<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RentalUnitDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_sees_unit_delivery_design_and_payment_status(): void
    {
        $customer = User::factory()->create(); $customer->forceFill(['role' => 'customer'])->save();
        $category = RentalCategory::create(['name' => 'Wisuda']);
        $product = RentalProduct::create(['rental_category_id' => $category->id, 'name' => 'Papan', 'base_price' => 100000, 'price_unit' => 'day', 'stock' => 1]);
        $order = RentalOrder::create(['reference' => (string) Str::uuid(), 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay()]);
        $unit = $order->units()->create(['rental_product_id' => $product->id, 'product_name' => 'Papan', 'unit_price' => 100000, 'price_unit' => 'day', 'rental_amount' => 100000, 'starts_on' => now()->addDays(3), 'event_on' => now()->addDays(3), 'ends_on' => now()->addDays(3), 'recipient_name' => 'Penerima', 'greeting' => 'Selamat', 'design_notes' => 'Bunga merah', 'delivery_method' => 'delivery', 'delivery_address' => 'Alamat penerimaan', 'return_method' => 'collection', 'return_address' => 'Alamat pengembalian', 'transport_quote' => 0, 'transport_approved_at' => now(), 'status' => 'confirmed']);
        $unit->payments()->create(['amount' => 100000, 'proof_path' => 'bukti.jpg', 'status' => 'pending', 'submitted_at' => now()]);
        $this->actingAs($customer)->get(route('rental.orders.unit', [$order, $unit]))->assertOk()->assertSee('Bunga merah')->assertSee('Alamat penerimaan')->assertSee('Alamat pengembalian')->assertSee('Belum lunas')->assertSee('Bukti menunggu')
            ->assertSee('href="#payment-'.$unit->id.'"', false)->assertSee('id="unit-progress-'.$unit->id.'"', false);
        $unit->payments()->update(['status' => 'verified']);
        $this->get(route('rental.orders.unit', [$order, $unit]))->assertOk()->assertSee('Lunas terverifikasi');
    }
    public function test_customer_is_guided_through_unit_specific_next_steps(): void
    {
        $customer = User::factory()->create(); $customer->forceFill(['role' => 'customer'])->save();
        $admin = User::factory()->create(); $admin->forceFill(['role' => 'admin'])->save();
        $category = RentalCategory::create(['name' => 'Wisuda']);
        $product = RentalProduct::create(['rental_category_id' => $category->id, 'name' => 'Papan', 'base_price' => 100, 'price_unit' => 'day', 'stock' => 1]);
        $order = RentalOrder::create(['reference' => (string) Str::uuid(), 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay()]);
        $unit = $order->units()->create(['rental_product_id' => $product->id, 'product_name' => 'Papan', 'unit_price' => 100, 'price_unit' => 'day', 'rental_amount' => 100, 'starts_on' => now()->addDays(3), 'event_on' => now()->addDays(3), 'ends_on' => now()->addDays(3), 'recipient_name' => 'Penerima', 'greeting' => 'Selamat', 'delivery_method' => 'delivery', 'delivery_address' => 'Alamat', 'return_method' => 'dropoff']);
        $url = route('rental.orders.unit', [$order, $unit]);
        $response = $this->actingAs($customer)->get($url)->assertOk()
            ->assertSee('data-live-key="confirm"', false)
            ->assertSee('Menunggu konfirmasi admin')
            ->assertSee('Tanggal sudah ditahan, tetapi belum dipastikan.')
            ->assertDontSee('Bayar melalui QRIS');
        $this->assertUnitJumpTargetsExist($response->getContent());

        $unit->update(['status' => 'confirmed', 'transport_quote' => 20]);
        $response = $this->get($url)->assertOk()
            ->assertSee('data-live-key="transport_approve"', false)
            ->assertSee('Setujui ongkos')
            ->assertSee('Penawaran ongkos Rp 20 menunggu persetujuan pelanggan.')
            ->assertSee('href="#transport-'.$unit->id.'"', false)
            ->assertDontSee('Bayar melalui QRIS');
        $this->assertUnitJumpTargetsExist($response->getContent());

        $unit->update(['transport_approved_at' => now()]);
        $response = $this->get($url)->assertOk()
            ->assertSee('data-live-key="design_upload"', false)
            ->assertSee('Menunggu pratinjau desain')
            ->assertSee('Pelanggan belum menerima pratinjau apa pun sejak unit dikonfirmasi.');
        $this->assertUnitJumpTargetsExist($response->getContent());

        $preview = $unit->previews()->create(['version' => 1, 'image_path' => 'preview.png', 'created_by' => $admin->id, 'status' => 'pending']);
        $response = $this->get($url)->assertOk()
            ->assertSee('data-live-key="design_review"', false)
            ->assertSee('Tinjau pratinjau desain')
            ->assertSee('Pratinjau versi 1 belum disetujui pelanggan.')
            ->assertSee('Periksa pratinjau')
            ->assertSee('Bayar melalui QRIS')
            ->assertSee('Sisa tagihan unit ini')->assertSee('data-fill-remaining="120"', false);
        $this->assertUnitJumpTargetsExist($response->getContent());

        $preview->update(['status' => 'revision']);
        $payment = $unit->payments()->create(['amount' => 120, 'proof_path' => 'proof.jpg', 'submitted_at' => now()]);
        $response = $this->get($url)->assertOk()
            ->assertSee('data-live-key="design_upload"', false)
            ->assertSee('Menunggu pratinjau desain')
            ->assertSee('Pelanggan meminta revisi, dan belum ada pratinjau baru untuknya.')
            ->assertSee('Bukti menunggu: Rp 120')->assertDontSee('Bayar melalui QRIS');
        $this->assertUnitJumpTargetsExist($response->getContent());

        // Revisi lebih diprioritaskan daripada bukti; setelah desain disetujui,
        // langkah berikutnya berubah menjadi pemeriksaan pembayaran.
        $unit->previews()->create(['version' => 2, 'image_path' => 'revisi.png', 'created_by' => $admin->id, 'status' => 'approved']);
        $response = $this->get($url)->assertOk()
            ->assertSee('data-live-key="payment_verify"', false)
            ->assertSee('Bukti pembayaran sedang diperiksa')
            ->assertSee('Ada bukti pembayaran yang belum diperiksa.');
        $this->assertUnitJumpTargetsExist($response->getContent());

        $payment->update(['status' => 'verified']);
        $unit->update(['progress' => 'production']);
        $response = $this->get($url)->assertOk()
            ->assertSee('data-live-key="mark_ready"', false)
            ->assertSee('href="#unit-progress-'.$unit->id.'" aria-current="true"', false)
            ->assertSee('id="unit-progress-'.$unit->id.'"  open', false);
        $this->assertUnitJumpTargetsExist($response->getContent());

        $unit->update(['status' => 'cancelled', 'cancel_reason' => 'Dibatalkan admin']);
        $response = $this->get($url)->assertOk()
            ->assertSee('data-live-key="cancelled"', false)
            ->assertSee('Unit ini dibatalkan.')
            ->assertSee('Pesan ulang unit ini')
            ->assertDontSee('Tinjau pratinjau desain');
        $this->assertUnitJumpTargetsExist($response->getContent());
    }
    public function test_failed_payment_and_design_responses_preserve_safe_inputs(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->create(['role' => 'admin']);
        $category = RentalCategory::create(['name' => 'Wisuda']);
        $product = RentalProduct::create(['rental_category_id' => $category->id, 'name' => 'Papan', 'base_price' => 100, 'price_unit' => 'day', 'stock' => 1]);
        $order = RentalOrder::create(['reference' => (string) Str::uuid(), 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay()]);
        $unit = $order->units()->create(['rental_product_id' => $product->id, 'product_name' => 'Papan', 'unit_price' => 100, 'price_unit' => 'day', 'rental_amount' => 100, 'starts_on' => now()->addDays(3), 'event_on' => now()->addDays(3), 'ends_on' => now()->addDays(3), 'recipient_name' => 'Nama', 'greeting' => 'Selamat', 'delivery_method' => 'pickup', 'return_method' => 'dropoff', 'status' => 'confirmed']);
        $url = route('rental.orders.unit', [$order, $unit]);
        $this->actingAs($customer)->from($url)->post(route('rental.payment.store', $unit), ['amount' => 50])->assertRedirect($url)->assertSessionHasErrors('proof');
        $this->get($url)->assertOk()->assertSee('value="50"', false)->assertSee('id="proof-error"', false)->assertSee('Pilih ulang berkas bukti');
        $preview = $unit->previews()->create(['version' => 1, 'image_path' => 'preview.png', 'created_by' => $admin->id, 'status' => 'pending']);
        $this->from($url)->post(route('rental.design.respond', $preview), ['decision' => 'invalid', 'note' => 'Tolong ubah warna'])->assertRedirect($url)->assertSessionHasErrors('decision');
        $this->get($url)->assertOk()->assertSee('Tolong ubah warna')->assertSee('href="#rating-'.$unit->id.'"', false);
    }

    public function test_detail_pages_enforce_order_ownership_and_unit_membership(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $other = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->create(['role' => 'admin']);
        $category = RentalCategory::create(['name' => 'Wisuda']);
        $product = RentalProduct::create(['rental_category_id' => $category->id, 'name' => 'Papan', 'base_price' => 100, 'price_unit' => 'day', 'stock' => 2]);
        $order = RentalOrder::create(['reference' => (string) Str::uuid(), 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay()]);
        $otherOrder = RentalOrder::create(['reference' => (string) Str::uuid(), 'customer_id' => $other->id, 'confirmation_deadline' => now()->addDay()]);
        $attrs = ['rental_product_id' => $product->id, 'product_name' => 'Papan', 'unit_price' => 100, 'price_unit' => 'day', 'rental_amount' => 100, 'starts_on' => now()->addDays(3), 'event_on' => now()->addDays(3), 'ends_on' => now()->addDays(3), 'recipient_name' => 'Penerima', 'greeting' => 'Selamat', 'delivery_method' => 'pickup', 'return_method' => 'dropoff'];
        $unit = $order->units()->create($attrs);
        $otherUnit = $otherOrder->units()->create($attrs);
        $this->actingAs($customer)->get(route('rental.orders.show', $order))->assertOk()->assertSee(route('rental.orders.unit', [$order, $unit]));
        $this->get(route('rental.orders.unit', [$order, $otherUnit]))->assertNotFound();
        $this->get(route('rental.orders.unit', [$otherOrder, $otherUnit]))->assertForbidden();
        $this->get(route('admin.rental.orders.show', $order))->assertRedirect(route('customer.dashboard'));
        $this->actingAs($admin)->get(route('admin.rental.orders.show', $order))->assertOk()->assertSee('Konfirmasi unit');
    }

    /** Setiap tautan navigasi bagian harus menunjuk ID yang benar di halaman. */
    private function assertUnitJumpTargetsExist(string $html): void
    {
        $this->assertSame(1, preg_match('~<nav class="bk-jump bk-unit-jump"[^>]*>.*?</nav>~s', $html, $nav));
        preg_match_all('~href="#([^"]+)"~', $nav[0], $matches);
        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $target) {
            $this->assertStringContainsString('id="'.$target.'"', $html, 'Target navigasi tidak ditemukan: '.$target);
        }
    }
}
