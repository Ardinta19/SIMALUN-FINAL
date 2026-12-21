<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Putaran 43 — panel "Langkah berikutnya" di detail pesanan admin.
 *
 * Yang diuji adalah keadaan, bukan tata letak: admin harus melihat tombol yang
 * benar, dan tombol itu harus nonaktif ketika aturan server menolaknya. Bila
 * panel ini meleset, admin menekan tombol lalu mendapat galat — persis keluhan
 * "membingungkan" yang ingin dihilangkan.
 */
class AdminNextStepTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private RentalOrder $order;

    private array $attrs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();

        $customer = User::factory()->create();
        $customer->forceFill(['role' => 'customer'])->save();

        $category = RentalCategory::create(['name' => 'Wisuda']);
        $product = RentalProduct::create([
            'rental_category_id' => $category->id,
            'name' => 'Papan Mawar',
            'base_price' => 100,
            'price_unit' => 'day',
            'stock' => 4,
        ]);

        $this->order = RentalOrder::create([
            'reference' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'confirmation_deadline' => now()->addDay(),
        ]);

        $this->attrs = [
            'rental_product_id' => $product->id,
            'product_name' => 'Papan Mawar',
            'unit_price' => 100,
            'price_unit' => 'day',
            'rental_amount' => 100,
            'starts_on' => now()->addDays(3),
            'event_on' => now()->addDays(3),
            'ends_on' => now()->addDays(4),
            'recipient_name' => 'Penerima',
            'greeting' => 'Selamat',
            'delivery_method' => 'pickup',
            'return_method' => 'dropoff',
        ];
    }

    private function unit(array $ganti = []): RentalOrderUnit
    {
        return $this->order->units()->create(array_merge($this->attrs, $ganti));
    }

    public function test_unit_menunggu_konfirmasi_menampilkan_tombol_konfirmasi(): void
    {
        $this->unit(['status' => 'pending']);

        $this->actingAs($this->admin)->get(route('admin.rental.orders.show', $this->order))
            ->assertOk()
            ->assertSee('Langkah berikutnya')
            ->assertSee('Konfirmasi unit')
            ->assertDontSee('Mulai pengerjaan')
            ->assertDontSee('Tandai siap diserahkan');
    }

    public function test_detail_admin_mendaftarkan_url_realtime_dan_endpoint_terlindungi(): void
    {
        $unit = $this->unit(['status' => 'pending']);
        $unitKedua = $this->unit(['status' => 'pending']);
        $url = route('admin.realtime.admin-unit', $unit);

        $halaman = $this->actingAs($this->admin)->get(route('admin.rental.orders.show', $this->order))->assertOk();
        $config = $this->realtimeConfig($halaman->getContent());
        $this->assertSame([
            ['id' => $unit->id, 'url' => $url],
            ['id' => $unitKedua->id, 'url' => route('admin.realtime.admin-unit', $unitKedua)],
        ], $config['units']);
        $this->getJson($url)->assertOk()->assertJsonStructure(['version', 'journey', 'next_step']);

        $customer = User::findOrFail($this->order->customer_id);
        $this->actingAs($customer)->getJson($url)->assertForbidden();
    }

    public function test_realtime_admin_mendeteksi_perubahan_pratinjau_dan_pembayaran(): void
    {
        $unit = $this->unit(['status' => 'confirmed', 'progress' => 'waiting']);
        $preview = $unit->previews()->create([
            'version' => 1, 'image_path' => 'contoh.jpg', 'status' => 'pending', 'created_by' => $this->admin->id,
        ]);
        $payment = $unit->payments()->create([
            'amount' => 30, 'proof_path' => 'bukti.jpg', 'status' => 'pending', 'submitted_at' => now(),
        ]);
        $url = route('admin.realtime.admin-unit', $unit);
        $awal = $this->actingAs($this->admin)->getJson($url)->assertOk()->json('version');
        $preview->update(['status' => 'approved']);
        $setelahDesain = $this->getJson($url)->assertOk()->json('version');
        $this->assertNotSame($awal, $setelahDesain);
        $payment->update(['status' => 'verified']);
        $setelahBayar = $this->getJson($url)->assertOk()->json('version');
        $this->assertNotSame($setelahDesain, $setelahBayar);
    }

    public function test_realtime_mendeteksi_perubahan_panel_akibat_refund_tanpa_perubahan_baris_unit(): void
    {
        $unit = $this->unit(['status' => 'confirmed', 'progress' => 'ready']);
        $unit->previews()->create([
            'version' => 1, 'image_path' => 'contoh.jpg', 'status' => 'approved', 'created_by' => $this->admin->id,
        ]);
        $payment = $unit->payments()->create([
            'amount' => 100, 'proof_path' => 'bukti.jpg', 'status' => 'verified', 'submitted_at' => now(),
        ]);
        $url = route('admin.realtime.admin-unit', $unit);
        $awal = $this->actingAs($this->admin)->getJson($url)->assertOk();
        $this->assertStringNotContainsString('Pembayaran belum lunas', $awal->json('next_step'));
        $this->assertSame($awal->json('version'), $this->getJson($url)->assertOk()->json('version'));

        // Tidak mengubah unit, jumlah pembayaran, atau status pembayaran.
        $payment->refunds()->create([
            'amount' => 20, 'reason' => 'Pengembalian sebagian', 'request_key' => (string) Str::uuid(),
            'refunded_at' => now(), 'recorded_by' => $this->admin->id,
        ]);
        $sesudah = $this->getJson($url)->assertOk();
        $this->assertStringContainsString('Pembayaran belum lunas', $sesudah->json('next_step'));
        $this->assertNotSame($awal->json('version'), $sesudah->json('version'));
    }

    /** Baca JSON sebenarnya, bukan sekadar mencari URL di seluruh HTML. */
    private function realtimeConfig(string $html): array
    {
        $found = preg_match('/<script type="application\/json" id="bk-realtime-config">(.*?)<\/script>/s', $html, $match);
        $this->assertSame(1, $found, 'Konfigurasi real-time tidak ditemukan.');

        return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_detail_pelanggan_mendaftarkan_unit_realtime(): void
    {
        $unit = $this->unit(['status' => 'pending']);
        $customer = User::findOrFail($this->order->customer_id);
        $url = route('realtime.unit', $unit);

        $halaman = $this->actingAs($customer)->get(route('rental.orders.unit', [$this->order, $unit]))->assertOk();
        $config = $this->realtimeConfig($halaman->getContent());
        $this->assertSame([['id' => $unit->id, 'url' => $url]], $config['units']);
        $this->getJson($url)->assertOk()->assertJsonStructure(['version', 'journey', 'dates_html', 'progress_steps', 'progress_history']);

        $other = User::factory()->create(['role' => 'customer']);
        $this->actingAs($other)->getJson($url)->assertForbidden();
    }

    public function test_realtime_pelanggan_mengirim_stepper_dan_riwayat_progres_terbaru(): void
    {
        $unit = $this->unit(['status' => 'confirmed', 'progress' => 'waiting']);
        $customer = User::findOrFail($this->order->customer_id);
        $url = route('realtime.unit', $unit);
        $this->actingAs($customer)->get(route('rental.orders.unit', [$this->order, $unit]))
            ->assertOk()->assertSee('data-live-progress-steps="'.$unit->id.'"', false)
            ->assertSee('data-live-progress-history="'.$unit->id.'"', false);
        $before = $this->getJson($url)->assertOk();
        $unit->update(['progress' => 'production']);
        $unit->progressEvents()->create(['progress' => 'production', 'recorded_by' => $this->admin->id, 'note' => 'Sedang dirakit']);
        $after = $this->getJson($url)->assertOk();
        $this->assertNotSame($before->json('version'), $after->json('version'));
        $this->assertStringContainsString('Dalam pengerjaan', $after->json('progress_steps'));
        $this->assertStringContainsString('Sedang dirakit', $after->json('progress_history'));
        $this->assertStringNotContainsString('expected_progress', $after->json('progress_history'));
        $other = User::factory()->create(['role' => 'customer']);
        $this->actingAs($other)->getJson($url)->assertForbidden();
    }

    public function test_pengerjaan_tertahan_sampai_desain_disetujui(): void
    {
        $unit = $this->unit(['status' => 'confirmed', 'progress' => 'waiting']);

        $halaman = $this->actingAs($this->admin)->get(route('admin.rental.orders.show', $this->order))
            ->assertOk()
            ->assertSee('Mulai pengerjaan')
            ->assertSee('Pratinjau desain belum disetujui pelanggan.')
            ->assertSee('Buka pratinjau desain');

        $halaman->assertSee('disabled aria-describedby="blocker-', false);

        // Setelah pelanggan menyetujui pratinjau, tombolnya aktif kembali.
        $unit->previews()->create([
            'version' => 1,
            'image_path' => 'contoh.jpg',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->get(route('admin.rental.orders.show', $this->order))
            ->assertOk()
            ->assertSee('Mulai pengerjaan')
            ->assertDontSee('Pratinjau desain belum disetujui pelanggan.')
            ->assertDontSee('disabled aria-describedby="blocker-', false);
    }

    public function test_serah_terima_menyebut_kekurangan_pembayaran(): void
    {
        $unit = $this->unit(['status' => 'confirmed', 'progress' => 'ready']);
        $unit->previews()->create([
            'version' => 1,
            'image_path' => 'contoh.jpg',
            'status' => 'approved',
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->get(route('admin.rental.orders.show', $this->order))
            ->assertOk()
            ->assertSee('Tandai sudah diserahkan')
            ->assertSee('Pembayaran belum lunas: kurang Rp 100')
            ->assertSee('Buka pembayaran')
            ->assertSee('disabled aria-describedby="blocker-', false);
    }

    public function test_unit_batal_menawarkan_satu_formulir_lanjutkan(): void
    {
        $unit = $this->unit([
            'status' => 'cancelled',
            'status_before_cancel' => 'confirmed',
            'cancel_code' => 'manual',
            'cancel_reason' => 'Pelanggan membatalkan lewat WhatsApp.',
            'cancelled_at' => now(),
        ]);

        $halaman = $this->actingAs($this->admin)->get(route('admin.rental.orders.show', $this->order))
            ->assertOk()
            ->assertSee('Lanjutkan unit')
            ->assertSee('Langkah berikutnya');

        // Satu formulir saja: dulu muncul tiga kali di halaman yang sama.
        $this->assertSame(1, substr_count($halaman->getContent(), route('admin.rental.resume', $unit)));
    }

    public function test_unit_batal_lewat_batas_tidak_menawarkan_tombol(): void
    {
        $this->unit([
            'status' => 'cancelled',
            'status_before_cancel' => 'confirmed',
            'cancel_code' => 'manual',
            'cancel_reason' => 'Dibatalkan setelah acara lewat.',
            'cancelled_at' => now(),
            'starts_on' => now()->subDays(3),
            'event_on' => now()->subDays(3),
            'ends_on' => now()->subDays(2),
        ]);

        $this->actingAs($this->admin)->get(route('admin.rental.orders.show', $this->order))
            ->assertOk()
            ->assertSee('Unit dibatalkan')
            ->assertDontSee('Lanjutkan unit')
            ->assertSee('Batas melanjutkan sudah terlewati');
    }

    public function test_unit_batal_dengan_dp_hangus_tidak_menawarkan_lanjutkan(): void
    {
        $unit = $this->unit([
            'status' => 'cancelled', 'status_before_cancel' => 'confirmed',
            'cancel_code' => 'payment_timeout', 'cancelled_at' => now(), 'deposit_forfeited_at' => now(),
        ]);
        $this->actingAs($this->admin)->get(route('admin.rental.orders.show', $this->order))
            ->assertOk()->assertSee('DP sudah dinyatakan hangus')
            ->assertDontSee(route('admin.rental.resume', $unit), false);
        $this->post(route('admin.rental.resume', $unit), ['reason' => 'Periksa'])
            ->assertSessionHasErrors('unit');
    }

    public function test_unit_batal_menunggu_konfirmasi_yang_sudah_kedaluwarsa_tidak_menawarkan_lanjutkan(): void
    {
        $this->order->update(['confirmation_deadline' => now()->subHour()]);
        $unit = $this->unit([
            'status' => 'cancelled', 'status_before_cancel' => 'pending',
            'cancel_code' => 'manual', 'cancelled_at' => now(),
        ]);
        $this->actingAs($this->admin)->get(route('admin.rental.orders.show', $this->order))
            ->assertOk()->assertSee('Tenggat konfirmasi sudah terlewati')
            ->assertDontSee(route('admin.rental.resume', $unit), false);
        $this->post(route('admin.rental.resume', $unit), ['reason' => 'Periksa'])
            ->assertSessionHasErrors('unit');
    }

    public function test_unit_batal_tanpa_status_sebelumnya_tidak_menawarkan_lanjutkan(): void
    {
        $unit = $this->unit(['status' => 'cancelled', 'status_before_cancel' => null, 'cancelled_at' => now()]);
        $this->actingAs($this->admin)->get(route('admin.rental.orders.show', $this->order))
            ->assertOk()->assertSee('Status sebelum pembatalan tidak tersedia')
            ->assertDontSee(route('admin.rental.resume', $unit), false);
        $this->post(route('admin.rental.resume', $unit), ['reason' => 'Periksa'])
            ->assertSessionHasErrors('unit');
    }

    public function test_unit_batal_gagal_bayar_yang_lewat_masa_tenggang_menjelaskan_batas(): void
    {
        $unit = $this->unit([
            'status' => 'cancelled', 'status_before_cancel' => 'confirmed',
            'cancel_code' => 'payment_timeout', 'cancelled_at' => now(),
            'starts_on' => now()->subDays(3), 'event_on' => now()->subDays(3), 'ends_on' => now()->subDays(2),
        ]);
        $this->actingAs($this->admin)->get(route('admin.rental.orders.show', $this->order))
            ->assertOk()->assertSee('Batas melanjutkan sudah terlewati')
            ->assertDontSee(route('admin.rental.resume', $unit), false);
        $this->post(route('admin.rental.resume', $unit), ['reason' => 'Periksa'])
            ->assertSessionHasErrors('unit');
    }

    public function test_batas_toleransi_pelunasan_berlaku_hingga_tepat_pukul_dua_belas_wib(): void
    {
        try {
            \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-03 12:00:00', 'Asia/Jakarta'));
            $unit = $this->unit([
                'status' => 'cancelled', 'status_before_cancel' => 'confirmed',
                'cancel_code' => 'payment_timeout', 'cancelled_at' => now(),
                'starts_on' => '2026-12-02', 'event_on' => '2026-12-02', 'ends_on' => '2026-12-04',
            ]);
            $url = route('admin.rental.orders.show', $this->order);
            $this->actingAs($this->admin)->get($url)->assertOk()->assertSee(route('admin.rental.resume', $unit), false);

            \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-03 12:00:01', 'Asia/Jakarta'));
            $this->get($url)->assertOk()->assertSee('Batas melanjutkan sudah terlewati')
                ->assertDontSee(route('admin.rental.resume', $unit), false);
        } finally {
            \Carbon\Carbon::setTestNow();
        }
    }

    public function test_daftar_pesanan_menampilkan_tugas_dan_keadaan_bersih(): void
    {
        // Pesanan A: satu unit menunggu konfirmasi → ada tugas.
        $this->unit(['status' => 'pending']);

        $this->actingAs($this->admin)->get(route('admin.rental.orders'))
            ->assertOk()
            ->assertSee('Konfirmasi Papan Mawar')
            ->assertSee('adm-tasklist', false);

        // Pesanan B: unit dikerjakan tanpa tunggakan → kartu berkata terus terang.
        $bersih = RentalOrder::create([
            'reference' => (string) Str::uuid(),
            'customer_id' => $this->order->customer_id,
            'confirmation_deadline' => now()->addDay(),
        ]);
        $bersih->units()->create(array_merge($this->attrs, ['status' => 'confirmed', 'progress' => 'production']));

        $this->actingAs($this->admin)->get(route('admin.rental.orders'))
            ->assertOk()
            ->assertSee('Tidak ada yang menunggu admin di pesanan ini.');
    }
}
