<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Models\RentalXenditAttempt;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

/** Jalur demo sintetis SQLite; bukan bukti provider atau konkurensi MariaDB. */
class RentalDemoPaymentTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    public function test_halaman_hp_tanpa_login_mengikuti_nominal_qr_tetapi_tagihan_dari_database(): void
    {
        [$customer, $order, $unit] = $this->fixture();
        $this->app['env'] = 'local';
        $backPage = route('rental.orders.unit', [$order, $unit]);
        $backUrl = $backPage.'#payment-'.$unit->id;
        $url = route('rental.payment.demo', [
            'reference' => $order->reference, 'nominal' => 30000, 'unit' => $unit->id,
            'tagihan' => 1, 'dp' => 1, 'sisa' => 1,
            'return' => 'https://example.test/bukan-tujuan',
        ]);

        $this->get($url)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('nominal', 30000)
            ->assertViewHas('tagihan', 100000)
            ->assertViewHas('dp', 30000)
            ->assertViewHas('sisa', 100000)
            ->assertViewHas('canConfirm', true)
            ->assertSee('QRIS Demo — Bukan pembayaran sungguhan')
            ->assertSee('Rp 30.000')->assertSee('Rp 100.000')
            ->assertSee('Dipilih')->assertSee('Kirim konfirmasi demo')
            ->assertSee('Bukti pembayaran (opsional)')
            ->assertSee('Kembali ke detail unit')->assertSee($backUrl)
            ->assertSee('masuk sebagai pelanggan pemilik pesanan')
            ->assertSee('name="_token"', false)
            ->assertSee('type="hidden" name="amount" value="30000"', false)
            ->assertSee('type="hidden" name="unit" value="'.$unit->id.'"', false)
            ->assertDontSee('type="number"', false)
            ->assertDontSee('https://example.test/bukan-tujuan')
            ->assertDontSee('Salin nominal demo');
        $this->assertDatabaseCount('rental_payments', 0);
        $this->get($backPage)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->customer()->create())->get($backPage)->assertForbidden();
        $this->actingAs($customer)->get($backPage)->assertOk();
    }

    public function test_konfirmasi_tanpa_bukti_pending_dengan_notifikasi_dan_tanpa_tautan_berkas_palsu(): void
    {
        Storage::fake('local');
        [$customer, $order, $unit] = $this->fixture();
        $admin = User::factory()->admin()->create();

        // QR lama tanpa unit tetap berfungsi untuk pesanan satu unit.
        $sent = $this->post($this->confirmUrl($order), ['amount' => 30000])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pembayaran demo terkirim dan menunggu verifikasi admin. Belum lunas.');

        $payment = $unit->payments()->firstOrFail();
        $this->assertSame(30000, (int) $payment->amount);
        $this->assertSame('pending', $payment->status);
        $this->assertTrue($payment->isDemoPhoneNoProof());
        $this->assertFalse($payment->isXenditSystemPayment());
        $this->assertNull($payment->verified_at);
        $this->assertNull($payment->finance_entry_id);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('finance_entries', 0);
        $notice = $admin->notifications()->firstOrFail()->data;
        $this->assertSame('Konfirmasi demo dari HP', $notice['title']);
        $this->assertSame($unit->id, $notice['rental_order_unit_id']);
        $this->assertStringContainsString('tanpa berkas', $notice['message']);

        // Periksa redirect segera, sebelum permintaan lain menghabiskan flash.
        $this->get($sent->headers->get('Location'))->assertOk()
            ->assertSee('Pembayaran demo terkirim dan menunggu verifikasi admin. Belum lunas.')
            ->assertSee('Kembali ke detail unit')
            ->assertSee(route('rental.orders.unit', [$order, $unit]).'#payment-'.$unit->id)
            ->assertViewHas('sisa', 70000)
            ->assertDontSee('<form class="demo-form"', false);

        $proofUrl = route('rental.payment.proof', $payment);
        $this->actingAs($customer)->get(route('rental.orders.unit', [$order, $unit]))
            ->assertOk()->assertSee('Konfirmasi demo dari HP (tanpa berkas)')
            ->assertSee('Belum lunas')->assertDontSee($proofUrl, false);
        $this->get($proofUrl)->assertNotFound();
        $this->actingAs($admin)->get(route('admin.rental.orders.show', $order))
            ->assertOk()->assertSee('Konfirmasi demo dari HP (tanpa berkas bukti).')
            ->assertDontSee($proofUrl, false);
        $this->get($proofUrl)->assertNotFound();

        // Verifikasi DP bukan pelunasan seluruh tagihan.
        $this->post(route('admin.rental.payment.verify', $payment))->assertSessionHasNoErrors();
        $this->assertSame(30000, $unit->fresh()->verifiedNet());
        $this->assertSame('verified', $payment->fresh()->status);
        $this->actingAs($customer)->get(route('rental.orders.unit', [$order, $unit]))
            ->assertOk()->assertSee('Belum lunas');
    }

    public function test_konfirmasi_penuh_baru_lunas_sesudah_admin_memverifikasi_dan_kas_hanya_sekali(): void
    {
        [$customer, $order, $unit] = $this->fixture();
        $admin = User::factory()->admin()->create();
        $this->post($this->confirmUrl($order), ['amount' => 100000, 'unit' => $unit->id])
            ->assertSessionHasNoErrors();
        $payment = $unit->payments()->firstOrFail();
        $this->assertSame(0, $unit->fresh()->verifiedNet());
        $this->assertDatabaseCount('finance_entries', 0);
        $this->actingAs($customer)->get(route('rental.orders.unit', [$order, $unit]))
            ->assertOk()->assertSee('Belum lunas')->assertDontSee('Lunas terverifikasi');

        $this->actingAs($admin)->post(route('admin.rental.payment.verify', $payment))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('finance_entries', [
            'source_type' => 'rental_payment', 'source_id' => $payment->id, 'amount' => 100000,
        ]);
        $this->post(route('admin.rental.payment.verify', $payment))->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('finance_entries', 1);
        $this->actingAs($customer)->get(route('rental.orders.unit', [$order, $unit]))
            ->assertOk()->assertSee('Lunas terverifikasi');
    }

    public function test_bukti_opsional_disimpan_privat_dan_bisa_dibuka_pemilik_atau_admin(): void
    {
        Storage::fake('local');
        [$customer, $order, $unit] = $this->fixture();
        $this->post($this->confirmUrl($order), [
            'amount' => 30000, 'unit' => $unit->id,
            'proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHasNoErrors();
        $payment = $unit->payments()->firstOrFail();
        $this->assertSame('pending', $payment->status);
        $this->assertFalse($payment->isDemoPhoneNoProof());
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->assertDatabaseCount('finance_entries', 0);
        $proofUrl = route('rental.payment.proof', $payment);
        $this->get($proofUrl)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->customer()->create())->get($proofUrl)->assertForbidden();
        $this->actingAs($customer)->get($proofUrl)->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get($proofUrl)->assertOk();
    }

    public function test_bukti_tidak_sah_ditolak_dan_berkas_dibersihkan_bila_tagihan_menolak(): void
    {
        Storage::fake('local');
        [, $order, $unit] = $this->fixture();
        foreach ([
            UploadedFile::fake()->create('bukti.txt', 1, 'text/plain'),
            UploadedFile::fake()->image('bukti.gif'),
            UploadedFile::fake()->image('terlalu-besar.png')->size(5121),
        ] as $proof) {
            $this->post($this->confirmUrl($order), [
                'amount' => 30000, 'unit' => $unit->id, 'proof' => $proof,
            ])->assertSessionHasErrors('proof');
        }
        // Berkas sah sudah disimpan sebelum pemeriksaan nominal; saat
        // transaksi menolak, tidak boleh tertinggal sebagai berkas yatim.
        $this->post($this->confirmUrl($order), [
            'amount' => 29999, 'unit' => $unit->id,
            'proof' => UploadedFile::fake()->image('kurang.jpg'),
        ])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_nominal_invalid_kurang_dp_dan_melebihi_tagihan_ditolak(): void
    {
        [, $order, $unit] = $this->fixture();
        foreach ([0, -1, 29999, 100001, 100000001, '30000.5', ['30000']] as $amount) {
            $this->post($this->confirmUrl($order), [
                'amount' => $amount, 'unit' => $unit->id,
                // Keterangan QR tidak boleh mengubah batas dari database.
                'tagihan' => 99999999, 'dp' => 1, 'sisa' => 99999999,
            ])->assertSessionHasErrors('amount');
        }
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_ongkos_potongan_dan_dp_dihitung_ulang_meski_qr_lama(): void
    {
        [, $order, $unit] = $this->fixture([
            'discount_amount' => 10000, 'delivery_method' => 'delivery',
            'delivery_address' => 'Alamat uji', 'transport_quote' => 5000,
        ]);
        $url = route('rental.payment.demo', [
            'reference' => $order->reference, 'nominal' => 27000, 'unit' => $unit->id,
            'tagihan' => 90000, 'dp' => 27000, 'sisa' => 90000,
        ]);
        $this->get($url)->assertOk()->assertViewHas('tagihan', fn ($value) => $value === null)->assertViewHas('canConfirm', false);
        $this->post($this->confirmUrl($order), ['amount' => 27000, 'unit' => $unit->id])
            ->assertSessionHasErrors('payment');
        $unit->update(['transport_approved_at' => now()]);
        $this->get($url)->assertOk()->assertViewHas('nominal', 27000)
            ->assertViewHas('tagihan', 95000)->assertViewHas('dp', 28500)->assertViewHas('sisa', 95000);
        $this->post($this->confirmUrl($order), ['amount' => 27000, 'unit' => $unit->id])
            ->assertSessionHasErrors('amount');
        $this->post($this->confirmUrl($order), ['amount' => 28500, 'unit' => $unit->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(28500, (int) $unit->payments()->firstOrFail()->amount);
    }

    public function test_referensi_atau_unit_yang_tidak_cocok_tidak_ditebak(): void
    {
        Storage::fake('local');
        [, $order, $unit] = $this->fixture();
        [, , $other] = $this->fixture();
        $this->post($this->confirmUrl($order), ['amount' => 30000, 'unit' => $other->id])
            ->assertSessionHasErrors('payment');
        $this->post(route('rental.payment.demo.confirm', 'tidak-ada'), ['amount' => 30000, 'unit' => $unit->id])
            ->assertSessionHasErrors('payment');
        foreach ([$other->id, 'rusak', ['1']] as $id) {
            $this->get(route('rental.payment.demo', [
                'reference' => $order->reference, 'nominal' => 30000, 'unit' => $id,
            ]))->assertOk()->assertViewHas('canConfirm', false)->assertDontSee('<form', false)
                ->assertSee('Kembali ke daftar pesanan')->assertSee(route('rental.orders.index'));
        }
        $this->get(route('rental.payment.demo', ['reference' => 'tidak-ada', 'nominal' => 30000]))
            ->assertOk()->assertViewHas('canConfirm', false)->assertViewHas('tagihan', fn ($value) => $value === null);
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_multiunit_memerlukan_id_yang_tepat_meski_hanya_satu_unit_belum_dibayar(): void
    {
        [, $order, $first] = $this->fixture();
        $second = $first->replicate();
        $second->save();
        $first->update(['status' => 'cancelled', 'cancel_code' => 'customer']);
        $this->post($this->confirmUrl($order), ['amount' => 30000])->assertSessionHasErrors('payment');
        $this->get(route('rental.payment.demo', ['reference' => $order->reference, 'nominal' => 30000]))
            ->assertOk()->assertViewHas('canConfirm', false);
        $this->post($this->confirmUrl($order), ['amount' => 30000, 'unit' => $second->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $first->payments()->count());
        $this->assertSame(1, $second->payments()->count());
    }

    public function test_qr_usang_dan_kiriman_ulang_tidak_boleh_melebihi_alokasi_pending(): void
    {
        [, $order, $unit] = $this->fixture();
        $this->post($this->confirmUrl($order), ['amount' => 30000, 'unit' => $unit->id])->assertSessionHasNoErrors();
        $this->post($this->confirmUrl($order), ['amount' => 100000, 'unit' => $unit->id])->assertSessionHasErrors('amount');
        // Pembayaran kedua tidak dibatasi DP minimum lagi, sama dengan manual.
        $this->post($this->confirmUrl($order), ['amount' => 1, 'unit' => $unit->id])->assertSessionHasNoErrors();
        $this->post($this->confirmUrl($order), ['amount' => 69999, 'unit' => $unit->id])->assertSessionHasNoErrors();
        $this->post($this->confirmUrl($order), ['amount' => 1, 'unit' => $unit->id])->assertSessionHasErrors('amount');
        $this->assertSame(100000, $unit->fresh()->allocatedNet());
        $this->assertSame(0, $unit->fresh()->verifiedNet());
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_konfirmasi_demo_tetap_menghormati_alokasi_sesi_xendit(): void
    {
        [, $order, $unit] = $this->fixture();
        $attempt = new RentalXenditAttempt;
        $attempt->forceFill([
            'rental_order_unit_id' => $unit->id, 'reference_id' => 'test-'.Str::uuid(),
            'business_id' => 'biz-test', 'environment' => 'test', 'currency' => 'IDR',
            'amount' => 60000, 'state' => 'unknown',
        ])->save();
        $this->post($this->confirmUrl($order), ['amount' => 40001, 'unit' => $unit->id])->assertSessionHasErrors('amount');
        $this->post($this->confirmUrl($order), ['amount' => 1, 'unit' => $unit->id])->assertSessionHasErrors('amount');
        $this->post($this->confirmUrl($order), ['amount' => 40000, 'unit' => $unit->id])->assertSessionHasNoErrors();
        $this->assertSame(40000, $unit->fresh()->allocatedNet());
        $this->assertSame('unknown', $attempt->fresh()->state);
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_status_tenggat_hold_dan_masa_toleransi_sama_dengan_pembayaran_manual(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 10:00:00', 'Asia/Jakarta'));
        [, $order, $unit] = $this->fixture(['status' => 'pending']);
        $post = fn () => $this->post($this->confirmUrl($order), ['amount' => 30000, 'unit' => $unit->id]);
        $post()->assertSessionHasErrors('payment');
        $unit->update(['status' => 'confirmed']);
        $this->travelTo(Carbon::parse('2026-12-24 00:00:00', 'Asia/Jakarta'));
        $post()->assertSessionHasErrors('payment');
        $unit->update(['payment_review_hold' => true]);
        $post()->assertSessionHasNoErrors();
        $unit->update(['status' => 'cancelled', 'cancel_code' => 'payment_timeout', 'payment_review_hold' => false]);
        $this->travelTo(Carbon::parse('2026-12-25 11:59:00', 'Asia/Jakarta'));
        $post()->assertSessionHasNoErrors();
        $this->travelTo(Carbon::parse('2026-12-25 12:00:01', 'Asia/Jakarta'));
        $post()->assertSessionHasErrors('payment');
        $this->assertSame(2, $unit->payments()->count());
        $this->assertDatabaseCount('finance_entries', 0);
    }

    public function test_get_dan_post_demo_404_di_luar_local_atau_testing(): void
    {
        Storage::fake('local');
        [, $order, $unit] = $this->fixture();
        foreach (['production', 'staging'] as $environment) {
            $this->app['env'] = $environment;
            $this->get(route('rental.payment.demo', ['reference' => $order->reference, 'nominal' => 30000]))->assertNotFound();
            // Token sah agar penolakan datang dari pagar lingkungan, bukan
            // dari middleware CSRF yang tidak dilewati di luar testing.
            $this->withSession(['_token' => 'test-csrf'])->post($this->confirmUrl($order), [
                '_token' => 'test-csrf', 'amount' => 30000, 'unit' => $unit->id,
                'proof' => UploadedFile::fake()->image('demo.jpg'),
            ])->assertNotFound();
        }
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_post_local_tetap_memerlukan_csrf_meski_tidak_memerlukan_login(): void
    {
        [, $order, $unit] = $this->fixture();
        $this->app['env'] = 'local';
        $this->post($this->confirmUrl($order), ['amount' => 30000, 'unit' => $unit->id])->assertStatus(419);
        $this->assertDatabaseCount('rental_payments', 0);
        $this->withSession(['_token' => 'test-csrf'])->post($this->confirmUrl($order), [
            '_token' => 'test-csrf', 'amount' => 30000, 'unit' => $unit->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('rental_payments', 1);
    }

    private function confirmUrl(RentalOrder $order): string
    {
        return route('rental.payment.demo.confirm', ['reference' => $order->reference]);
    }

    /** @return array{User, RentalOrder, RentalOrderUnit} */
    private function fixture(array $changes = []): array
    {
        $customer = User::factory()->customer()->create();
        $category = RentalCategory::create(['name' => 'Uji-'.Str::uuid()]);
        $product = RentalProduct::create([
            'rental_category_id' => $category->id, 'name' => 'Papan', 'base_price' => 100000,
            'price_unit' => 'day', 'stock' => 3,
        ]);
        $order = RentalOrder::create([
            'reference' => 'BK-DEMO-'.Str::uuid(), 'customer_id' => $customer->id,
            'confirmation_deadline' => now()->addDay(),
        ]);
        $unit = $order->units()->create(array_merge([
            'rental_product_id' => $product->id, 'product_name' => 'Papan', 'unit_price' => 100000,
            'price_unit' => 'day', 'rental_amount' => 100000, 'starts_on' => now()->addDays(3),
            'event_on' => now()->addDays(3), 'ends_on' => now()->addDays(3),
            'recipient_name' => 'Penerima uji', 'greeting' => 'Selamat', 'delivery_method' => 'pickup',
            'return_method' => 'dropoff', 'status' => 'confirmed',
        ], $changes));

        return [$customer, $order, $unit];
    }
}
