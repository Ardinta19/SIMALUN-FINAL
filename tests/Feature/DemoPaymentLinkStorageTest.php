<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalProduct;
use App\Models\User;
use App\Support\DemoPaymentCapability;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Tests\TestCase;

/** Hanya menguji skema lokal, bukan otorisasi, route, atau konkurensi. */
class DemoPaymentLinkStorageTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    public function test_skema_menyimpan_digest_tanpa_menyimpan_token_mentah(): void
    {
        [$customer, $unit] = $this->fixture();
        $secret = DemoPaymentCapability::generate();
        $digest = DemoPaymentCapability::digest($secret);
        $id = DB::table('rental_demo_payment_links')->insertGetId([
            'unit_id' => $unit->id, 'issued_by' => $customer->id,
            'token_digest' => $digest, 'amount' => 30000,
            'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $row = DB::table('rental_demo_payment_links')->where('id', $id)->first();
        $this->assertSame($digest, $row->token_digest);
        $this->assertNotSame($secret, $row->token_digest);
        $this->assertNull($row->payment_id);
        $this->assertNull($row->revoked_at);
    }

    public function test_digest_ganda_ditolak_oleh_database(): void
    {
        [$customer, $unit] = $this->fixture();
        $row = [
            'unit_id' => $unit->id, 'issued_by' => $customer->id,
            'token_digest' => DemoPaymentCapability::digest(DemoPaymentCapability::generate()),
            'amount' => 30000, 'expires_at' => now()->addMinutes(10),
            'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('rental_demo_payment_links')->insert($row);
        $this->expectException(QueryException::class);
        DB::table('rental_demo_payment_links')->insert($row);
    }

    public function test_penerbit_mengikat_pemilik_unit_nominal_dan_mencabut_tautan_belum_dipakai(): void
    {
        [$customer, $unit] = $this->fixture();
        $issuer = app(\App\Services\DemoPaymentLinkIssuer::class);
        $first = $issuer->issue($customer, $unit->id, 30000);
        $second = $issuer->issue($customer, $unit->id, 40000);
        $rows = DB::table('rental_demo_payment_links')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(DemoPaymentCapability::digest($first), $rows[0]->token_digest);
        $this->assertSame(DemoPaymentCapability::digest($second), $rows[1]->token_digest);
        $this->assertNotNull($rows[0]->revoked_at);
        $this->assertNull($rows[1]->revoked_at);
        $this->assertSame(40000, (int) $rows[1]->amount);
        $this->assertSame((int) $unit->id, (int) $rows[1]->unit_id);
        $this->assertSame((int) $customer->id, (int) $rows[1]->issued_by);
        $this->assertTrue(\Carbon\Carbon::parse($rows[1]->expires_at)->greaterThan(now()));
    }

    public function test_penerbit_menolak_pelanggan_lain_tanpa_menerbitkan_izin(): void
    {
        [, $unit] = $this->fixture();
        $other = User::factory()->customer()->create();
        try {
            app(\App\Services\DemoPaymentLinkIssuer::class)->issue($other, $unit->id, 30000);
            $this->fail('Pelanggan lain tidak boleh menerbitkan tautan.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $this->assertDatabaseCount('rental_demo_payment_links', 0);
    }

    public function test_konsumsi_berulang_tautan_yang_sama_hanya_membuat_satu_pending(): void
    {
        [$customer, $unit] = $this->fixture();
        $admin = User::factory()->admin()->create();
        $secret = app(\App\Services\DemoPaymentLinkIssuer::class)->issue($customer, $unit->id, 30000);
        $consumer = app(\App\Services\DemoPaymentLinkConsumer::class);
        $first = $consumer->consume($secret);
        $again = $consumer->consume($secret);
        $this->assertTrue($first['created']);
        $this->assertFalse($again['created']);
        $this->assertSame($first['payment_id'], $again['payment_id']);
        $this->assertDatabaseCount('rental_payments', 1);
        $this->assertDatabaseHas('rental_payments', ['id' => $first['payment_id'], 'status' => 'pending', 'amount' => 30000]);
        $this->assertDatabaseCount('finance_entries', 0);
        $this->assertCount(1, $admin->notifications);
    }

    public function test_pembaca_menggunakan_nominal_dari_database_dan_menandai_yang_sudah_digunakan(): void
    {
        [$customer, $unit] = $this->fixture();
        $secret = app(\App\Services\DemoPaymentLinkIssuer::class)->issue($customer, $unit->id, 30000);
        $reader = app(\App\Services\DemoPaymentLinkReader::class);
        $before = $reader->read($secret);
        $this->assertSame((int) $unit->id, (int) $before['unit']->id);
        $this->assertSame(30000, $before['amount']);
        $this->assertFalse($before['used']);
        $this->assertArrayNotHasKey('payment_id', $before);
        app(\App\Services\DemoPaymentLinkConsumer::class)->consume($secret);
        $after = $reader->read($secret);
        $this->assertTrue($after['used']);
        $this->assertSame(30000, $after['amount']);
    }

    public function test_tautan_dicabut_dan_kedaluwarsa_tidak_dapat_digunakan(): void
    {
        [$customer, $unit] = $this->fixture();
        $issuer = app(\App\Services\DemoPaymentLinkIssuer::class);
        $old = $issuer->issue($customer, $unit->id, 30000);
        $fresh = $issuer->issue($customer, $unit->id, 40000);
        $consumer = app(\App\Services\DemoPaymentLinkConsumer::class);
        foreach ([$old, str_repeat('0', 64)] as $invalid) {
            try {
                $consumer->consume($invalid);
                $this->fail('Tautan tidak sah harus ditolak.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }
        DB::table('rental_demo_payment_links')->where('token_digest', DemoPaymentCapability::digest($fresh))
            ->update(['expires_at' => now()]);
        try {
            $consumer->consume($fresh);
            $this->fail('Tautan kedaluwarsa harus ditolak.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_tidak_menerbitkan_tautan_baru_selama_demo_sebelumnya_pending(): void
    {
        [$customer, $unit] = $this->fixture();
        $issuer = app(\App\Services\DemoPaymentLinkIssuer::class);
        $secret = $issuer->issue($customer, $unit->id, 30000);
        app(\App\Services\DemoPaymentLinkConsumer::class)->consume($secret);
        try {
            $issuer->issue($customer, $unit->id, 30000);
            $this->fail('Konfirmasi sebelumnya masih pending.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('payment', $e->errors());
        }
        $this->assertDatabaseCount('rental_demo_payment_links', 1);
        $this->assertDatabaseCount('rental_payments', 1);
    }

    public function test_unit_yang_dibatalkan_setelah_izin_terbit_tidak_menerima_konfirmasi(): void
    {
        [$customer, $unit] = $this->fixture();
        $secret = app(\App\Services\DemoPaymentLinkIssuer::class)->issue($customer, $unit->id, 30000);
        $unit->update(['status' => 'cancelled', 'cancel_code' => 'customer_cancelled']);
        try {
            app(\App\Services\DemoPaymentLinkConsumer::class)->consume($secret);
            $this->fail('Unit batal tidak boleh menerima konfirmasi.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('payment', $e->errors());
        }
        $this->assertDatabaseCount('rental_payments', 0);
        $this->assertNull(DB::table('rental_demo_payment_links')->value('payment_id'));
    }

    public function test_retry_setelah_kedaluwarsa_ditolak_tanpa_membuat_pembayaran_lain(): void
    {
        [$customer, $unit] = $this->fixture();
        $secret = app(\App\Services\DemoPaymentLinkIssuer::class)->issue($customer, $unit->id, 30000);
        $consumer = app(\App\Services\DemoPaymentLinkConsumer::class);
        $consumer->consume($secret);
        DB::table('rental_demo_payment_links')->where('token_digest', DemoPaymentCapability::digest($secret))
            ->update(['expires_at' => now()]);
        try {
            $consumer->consume($secret);
            $this->fail('Retry setelah kedaluwarsa harus ditolak.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $this->assertDatabaseCount('rental_payments', 1);
    }

    public function test_tagihan_berkurang_setelah_izin_terbit_dihitung_ulang(): void
    {
        [$customer, $unit] = $this->fixture();
        $secret = app(\App\Services\DemoPaymentLinkIssuer::class)->issue($customer, $unit->id, 30000);
        $unit->update(['rental_amount' => 20000]);
        try {
            app(\App\Services\DemoPaymentLinkConsumer::class)->consume($secret);
            $this->fail('Nominal melebihi tagihan terbaru harus ditolak.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_akun_nonaktif_sesudah_izin_terbit_tidak_dapat_menggunakan_izin(): void
    {
        [$customer, $unit] = $this->fixture();
        $secret = app(\App\Services\DemoPaymentLinkIssuer::class)->issue($customer, $unit->id, 30000);
        $customer->is_active = false;
        $customer->save();
        $this->assertFalse($customer->fresh()->is_active);
        try {
            app(\App\Services\DemoPaymentLinkConsumer::class)->consume($secret);
            $this->fail('Izin dari akun nonaktif harus ditolak.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $this->assertDatabaseCount('rental_payments', 0);
    }

    public function test_izin_tidak_dapat_terbit_atau_dikonsumsi_di_produksi(): void
    {
        [$customer, $unit] = $this->fixture();
        $secret = app(\App\Services\DemoPaymentLinkIssuer::class)->issue($customer, $unit->id, 30000);
        $previous = $this->app['env'];
        try {
            $this->app['env'] = 'production';
            foreach ([
                fn () => app(\App\Services\DemoPaymentLinkIssuer::class)->issue($customer, $unit->id, 30000),
                fn () => app(\App\Services\DemoPaymentLinkConsumer::class)->consume($secret),
            ] as $attempt) {
                try {
                    $attempt();
                    $this->fail('Mode produksi harus menolak fitur demo.');
                } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                    $this->assertSame(404, $e->getStatusCode());
                }
            }
            $this->assertDatabaseCount('rental_payments', 0);
        } finally {
            $this->app['env'] = $previous;
        }
    }

    public function test_bukti_manual_pending_mencegah_izin_demo_diterbitkan_atau_digunakan(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$customer, $unit] = $this->fixture();
        $issuer = app(\App\Services\DemoPaymentLinkIssuer::class);
        $secret = $issuer->issue($customer, $unit->id, 30000);
        $this->actingAs($customer)->post(route('rental.payment.store', $unit), [
            'amount' => 30000, 'proof' => \Illuminate\Http\UploadedFile::fake()->image('uji.jpg'),
        ])->assertSessionHasNoErrors();
        foreach ([
            fn () => $issuer->issue($customer, $unit->id, 30000),
            fn () => app(\App\Services\DemoPaymentLinkConsumer::class)->consume($secret),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Bukti manual masih pending.');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertArrayHasKey('payment', $e->errors());
            }
        }
        $this->assertDatabaseCount('rental_payments', 1);
    }

    public function test_konfirmasi_demo_pending_mencegah_bukti_manual_ganda_dan_membersihkan_unggahan(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$customer, $unit] = $this->fixture();
        $secret = app(\App\Services\DemoPaymentLinkIssuer::class)->issue($customer, $unit->id, 30000);
        app(\App\Services\DemoPaymentLinkConsumer::class)->consume($secret);
        $this->actingAs($customer)->post(route('rental.payment.store', $unit), [
            'amount' => 30000, 'proof' => \Illuminate\Http\UploadedFile::fake()->image('uji.jpg'),
        ])->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('rental_payments', 1);
        $this->assertSame([], \Illuminate\Support\Facades\Storage::disk('local')->allFiles());
    }

    public function test_endpoint_baru_tertutup_sebelum_flag_dan_lama_tetap_berfungsi(): void
    {
        [$customer, $unit] = $this->fixture();
        \App\Models\RentalPaymentSetting::create(['id' => 1, 'qris_path' => 'rental-qris/'.\App\Models\RentalPaymentSetting::DEMO_QRIS_BASENAME]);
        config(['rental_demo.secure_links' => false]);
        $this->actingAs($customer)->postJson(route('rental.demo.secure.issue', $unit), ['amount' => 30000])->assertNotFound();
        $this->get(route('rental.payment.demo', ['reference' => $unit->order->reference, 'unit' => $unit->id, 'nominal' => 30000]))->assertOk();
        $this->assertDatabaseCount('rental_demo_payment_links', 0);
    }

    public function test_endpoint_prototipe_membatasi_pemilik_dan_konfirmasi_berulang(): void
    {
        [$customer, $unit] = $this->fixture();
        $other = User::factory()->customer()->create();
        \App\Models\RentalPaymentSetting::create(['id' => 1, 'qris_path' => 'rental-qris/'.\App\Models\RentalPaymentSetting::DEMO_QRIS_BASENAME]);
        config(['rental_demo.secure_links' => true]);
        $this->actingAs($other)->postJson(route('rental.demo.secure.issue', $unit), ['amount' => 30000])->assertNotFound();
        $issued = $this->actingAs($customer)->postJson(route('rental.demo.secure.issue', $unit), ['amount' => 30000])
            ->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        // Middleware dapat menambahkan no-cache/must-revalidate; verifikasi
        // properti keamanan, bukan urutan atau keseluruhan teks header.
        $this->assertTrue($issued->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($issued->headers->hasCacheControlDirective('private'));
        $url = $issued->json('url');
        $this->assertStringStartsWith('/demo-aman/', $url);
        $this->assertSame(600, $issued->json('expires_in'));
        // HP boleh menjadi sesi tamu yang berbeda dari penerbit di laptop.
        auth()->logout();
        $this->assertGuest();
        $shown = $this->get($url)->assertOk()->assertSee('Rp 30.000')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertTrue($shown->headers->hasCacheControlDirective('no-store'));
        $this->post($url, ['amount' => 40000, 'unit' => $unit->id])->assertNotFound();
        $this->assertDatabaseCount('rental_payments', 0);
        $sent = $this->post($url, ['amount' => 30000, 'unit' => $unit->id])
            ->assertStatus(303)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertTrue($sent->headers->hasCacheControlDirective('no-store'));
        $this->post($url, ['amount' => 30000, 'unit' => $unit->id])
            ->assertStatus(303)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertDatabaseCount('rental_payments', 1);
        $this->get($url)->assertOk()->assertDontSee('<form class="demo-form"', false);
        $this->get(route('rental.payment.demo', ['reference' => $unit->order->reference, 'unit' => $unit->id, 'nominal' => 30000]))->assertNotFound();
        $this->post(route('rental.payment.demo.confirm', $unit->order->reference), ['unit' => $unit->id, 'amount' => 30000])->assertNotFound();
    }

    public function test_tampilan_unit_hanya_menampilkan_form_izin_saat_prototipe_diaktifkan(): void
    {
        [$customer, $unit] = $this->fixture();
        \App\Models\RentalPaymentSetting::create(['id' => 1, 'qris_path' => 'rental-qris/'.\App\Models\RentalPaymentSetting::DEMO_QRIS_BASENAME]);
        $url = route('rental.orders.unit', [$unit->order, $unit]);
        config(['rental_demo.secure_links' => true]);
        $this->actingAs($customer)->get($url)->assertOk()
            ->assertSee('data-secure-demo-form', false)
            ->assertSee(route('rental.demo.secure.issue', $unit, false), false)
            ->assertSee('Buat tautan dan QR demo')
            ->assertDontSee('data-demo-pay data-demo-base', false);
        config(['rental_demo.secure_links' => false]);
        $this->get($url)->assertOk()->assertDontSee('data-secure-demo-form', false)
            ->assertSee('data-demo-pay data-demo-base', false);
    }

    public function test_skema_belum_ada_menolak_penerbitan_tanpa_jatuh_ke_tautan_lama(): void
    {
        [$customer, $unit] = $this->fixture();
        \App\Models\RentalPaymentSetting::create(['id' => 1, 'qris_path' => 'rental-qris/'.\App\Models\RentalPaymentSetting::DEMO_QRIS_BASENAME]);
        config(['rental_demo.secure_links' => true]);
        \Illuminate\Support\Facades\Schema::partialMock()->shouldReceive('hasTable')
            ->with('rental_demo_payment_links')->andReturn(false);
        $this->actingAs($customer)->get(route('rental.orders.unit', [$unit->order, $unit]))->assertOk()
            ->assertSee('Tautan demo belum siap')->assertDontSee('data-secure-demo-form', false)
            ->assertDontSee('data-demo-pay data-demo-base', false);
        $this->postJson(route('rental.demo.secure.issue', $unit), ['amount' => 30000])->assertStatus(503);
        $this->get(route('rental.payment.demo', ['reference' => $unit->order->reference, 'unit' => $unit->id, 'nominal' => 30000]))->assertNotFound();
    }

    public function test_form_tanpa_javascript_menghasilkan_redirect_relatif_di_localhost_dan_tunnel(): void
    {
        [$customer, $unit] = $this->fixture();
        \App\Models\RentalPaymentSetting::create(['id' => 1, 'qris_path' => 'rental-qris/'.\App\Models\RentalPaymentSetting::DEMO_QRIS_BASENAME]);
        config(['rental_demo.secure_links' => true]);
        $path = route('rental.demo.secure.issue', $unit, false);
        foreach (['http://127.0.0.1:8000', 'https://tunnel.example.test'] as $origin) {
            $response = $this->actingAs($customer)->post($origin.$path, ['amount' => 30000])
                ->assertStatus(303)->assertHeader('Referrer-Policy', 'no-referrer');
            $location = $response->headers->get('Location');
            $this->assertMatchesRegularExpression('#^/demo-aman/[0-9a-f]{64}$#', $location);
        }
    }

    public function test_route_tautan_aman_tetap_404_di_produksi_meski_flag_aktif(): void
    {
        [$customer, $unit] = $this->fixture();
        \App\Models\RentalPaymentSetting::create(['id' => 1, 'qris_path' => 'rental-qris/'.\App\Models\RentalPaymentSetting::DEMO_QRIS_BASENAME]);
        config(['rental_demo.secure_links' => true]);
        $previous = $this->app['env'];
        try {
            $this->app['env'] = 'production';
            $this->get(route('rental.demo.secure.show', str_repeat('a', 64)))->assertNotFound();
            $this->actingAs($customer)->get(route('rental.orders.unit', [$unit->order, $unit]))->assertOk()
                ->assertDontSee('data-secure-demo-form', false)->assertDontSee('data-demo-pay data-demo-base', false)
                ->assertSee('QRIS belum tersedia');
        } finally {
            $this->app['env'] = $previous;
        }
    }

    private function fixture(): array
    {
        $customer = User::factory()->customer()->create();
        $category = RentalCategory::create(['name' => 'Uji '.Str::uuid()]);
        $product = RentalProduct::create(['rental_category_id' => $category->id, 'name' => 'Papan', 'base_price' => 100000, 'price_unit' => 'day', 'stock' => 1]);
        $order = RentalOrder::create(['reference' => (string) Str::uuid(), 'customer_id' => $customer->id, 'confirmation_deadline' => now()->addDay()]);
        $unit = $order->units()->create([
            'rental_product_id' => $product->id, 'product_name' => 'Papan',
            'unit_price' => 100000, 'price_unit' => 'day', 'rental_amount' => 100000,
            'starts_on' => now()->addDays(4)->toDateString(), 'event_on' => now()->addDays(4)->toDateString(),
            'ends_on' => now()->addDays(4)->toDateString(), 'recipient_name' => 'Penerima',
            'greeting' => 'Selamat', 'delivery_method' => 'pickup', 'return_method' => 'dropoff',
            'status' => 'confirmed',
        ]);

        return [$customer, $unit];
    }
}
