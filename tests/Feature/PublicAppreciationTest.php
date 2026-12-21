<?php

namespace Tests\Feature;

use App\Models\RentalOrder;
use App\Models\User;
use App\Support\OrderAppreciation;
use Tests\Support\RefreshSqliteDatabaseSafely;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Tautan apresiasi harus bisa disukai oleh orang tanpa akun.
 *
 * Pengunjung yang membuka tautan dari WhatsApp tidak punya akun, jadi tombol
 * suka tidak boleh menyuruh mereka masuk lebih dulu. Identitas penekan disimpan
 * sebagai cookie `bk_visitor` di server, satu baris per peramban.
 */
class PublicAppreciationTest extends TestCase
{
    use RefreshSqliteDatabaseSafely;

    private RentalOrder $order;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $customer = User::factory()->create();
        $customer->forceFill(['role' => 'customer'])->save();

        $this->order = RentalOrder::create([
            'reference' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'confirmation_deadline' => now()->addDay(),
        ]);

        $this->token = Str::random(64);

        DB::table('rental_order_like_shares')->insert([
            'rental_order_id' => $this->order->id,
            'token' => $this->token,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_tamu_melihat_tombol_suka_tanpa_diarahkan_masuk(): void
    {
        $jawaban = $this->get(route('rental.likes.public', $this->token));

        $jawaban->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertTrue($jawaban->headers->hasCacheControlDirective('no-store'));
        $jawaban->assertSee('Beri suka');
        $jawaban->assertSee('Tidak perlu akun');
        $jawaban->assertDontSee('Masuk sebagai pelanggan untuk memberi suka');
    }

    public function test_cookie_tamu_berbentuk_array_diabaikan_tanpa_galat(): void
    {
        // Cookie tidak dienkripsi di sini agar bentuk non-skalar benar-benar
        // mencapai controller, bukan ditolak oleh middleware enkripsi lebih dulu.
        $this->withoutMiddleware(\Illuminate\Cookie\Middleware\EncryptCookies::class)
            ->withUnencryptedCookies(['bk_visitor' => ['rusak' => 'nilai']])
            ->get(route('rental.likes.public', $this->token))->assertOk();
    }

    public function test_pemilik_melihat_penjelasan_bahwa_tamu_dapat_memberi_suka(): void
    {
        $this->actingAs($this->order->customer)
            ->get(route('rental.orders.show', $this->order))
            ->assertOk()
            ->assertSee('memberi atau membatalkan suka, tanpa perlu masuk.')
            ->assertDontSee('Pelanggan yang masuk dapat memberi atau membatalkan suka.');
    }

    public function test_tamu_bisa_menekan_suka_langsung(): void
    {
        $response = $this->from(route('rental.likes.public', $this->token))
            ->post(route('rental.order.like', $this->token), ['liked' => '1']);
        $response->assertRedirect()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));

        $this->assertSame(1, OrderAppreciation::count((int) $this->order->id));
    }

    public function test_suka_tamu_tidak_berlipat_ganda_untuk_peramban_yang_sama(): void
    {
        $kunci = str_repeat('a', 32);

        OrderAppreciation::toggle((int) $this->order->id, true, null, $kunci);
        OrderAppreciation::toggle((int) $this->order->id, true, null, $kunci);

        $this->assertSame(1, OrderAppreciation::count((int) $this->order->id));

        OrderAppreciation::toggle((int) $this->order->id, false, null, $kunci);

        $this->assertSame(0, OrderAppreciation::count((int) $this->order->id));
    }

    public function test_pelanggan_masuk_tetap_memakai_akunnya(): void
    {
        $pelanggan = User::factory()->create();
        $pelanggan->forceFill(['role' => 'customer'])->save();

        $this->actingAs($pelanggan)
            ->post(route('rental.order.like', $this->token), ['liked' => '1'])
            ->assertRedirect();

        $this->actingAs($pelanggan)
            ->post(route('rental.order.like', $this->token), ['liked' => '1'])
            ->assertRedirect();

        $this->assertSame(1, OrderAppreciation::count((int) $this->order->id));
        $this->assertSame(
            1,
            DB::table('rental_order_likes')->where('rental_order_id', $this->order->id)->count()
        );
        $this->assertSame(
            0,
            DB::table('rental_order_guest_likes')->where('rental_order_id', $this->order->id)->count(),
            'Pelanggan yang masuk tidak boleh dicatat sebagai tamu.'
        );
    }

    public function test_tautan_tidak_aktif_tetap_404(): void
    {
        $this->get(route('rental.likes.public', Str::random(64)))->assertNotFound();
    }

    public function test_tautan_lama_tidak_bisa_menambah_suka_setelah_dicabut_dan_dibuat_ulang(): void
    {
        DB::table('rental_order_like_shares')->where('rental_order_id', $this->order->id)->delete();
        $newToken = Str::random(64);
        DB::table('rental_order_like_shares')->insert([
            'rental_order_id' => $this->order->id,
            'token' => $newToken,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post(route('rental.order.like', $this->token), ['liked' => '1'])->assertNotFound();
        $this->assertSame(0, OrderAppreciation::count((int) $this->order->id));
        $this->post(route('rental.order.like', $newToken), ['liked' => '1'])->assertRedirect();
        $this->assertSame(1, OrderAppreciation::count((int) $this->order->id));
    }
}
