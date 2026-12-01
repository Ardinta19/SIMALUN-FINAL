<?php

namespace Tests\Feature;

use App\Models\RentalOrderUnit;
use App\Support\OrderRating;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * Satu aturan rating, satu sumber.
 *
 * Sebelumnya syarat "boleh dinilai" ditulis dua kali: di
 * `RentalFeedbackController` dan di `rental/show.blade.php`. Tes ini menjaga
 * dua hal sekaligus — perilaku aturannya, dan fakta bahwa hanya ada satu
 * salinan yang boleh hidup.
 */
class OrderRatingTest extends TestCase
{
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $attributes */
    private function unit(array $attributes): RentalOrderUnit
    {
        $unit = new RentalOrderUnit();
        $unit->forceFill($attributes);

        return $unit;
    }

    /**
     * Uji perilaku butuh Carbon + Eloquent. Di lingkungan yang tidak memasang
     * keduanya (harness berbasis berkas), tes dilewati dengan alasan jelas —
     * bukan gagal, supaya satu-satunya kegagalan yang tersisa tetap berarti.
     */
    private function butuhCarbonDanEloquent(): void
    {
        foreach ([\Carbon\CarbonImmutable::class, \Illuminate\Database\Eloquent\Model::class] as $kelas) {
            if (! class_exists($kelas)) {
                $this->markTestSkipped('Butuh Carbon dan Eloquent: jalankan di mesin pengguna.');
            }
        }
    }

    private function pakaiWaktu(string $waktu = '2026-11-22 10:00:00'): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($waktu, 'Asia/Jakarta'));
    }

    public function test_unit_kembali_atau_dibatalkan_dianggap_tuntas(): void
    {
        $this->butuhCarbonDanEloquent();
        $this->pakaiWaktu();

        $this->assertTrue(OrderRating::unitSettled($this->unit(['status' => 'cancelled'])));
        $this->assertTrue(OrderRating::unitSettled($this->unit(['status' => 'confirmed', 'progress' => 'returned'])));
        $this->assertFalse(OrderRating::unitSettled($this->unit(['status' => 'confirmed', 'progress' => 'production'])));
        $this->assertFalse(OrderRating::unitSettled($this->unit(['status' => 'pending'])));
    }

    public function test_tanggal_acara_lewat_jauh_tanpa_penandaan_tetap_dianggap_tuntas(): void
    {
        $this->butuhCarbonDanEloquent();
        $this->pakaiWaktu('2026-11-22 10:00:00');
        $batas = OrderRating::graceCutoff();

        // GRACE_DAYS = 7: acara 30 hari lalu sudah lewat batas, 2 hari lalu belum.
        $lama = $this->unit(['status' => 'confirmed', 'progress' => 'ready', 'event_on' => '2026-10-23']);
        $baru = $this->unit(['status' => 'confirmed', 'progress' => 'ready', 'event_on' => '2026-11-20']);

        $this->assertTrue(OrderRating::unitSettled($lama, $batas));
        $this->assertFalse(OrderRating::unitSettled($baru, $batas));
    }

    public function test_pesanan_hanya_dapat_dinilai_setelah_semua_unit_tuntas(): void
    {
        $this->butuhCarbonDanEloquent();
        $this->pakaiWaktu();

        $tuntas = [
            $this->unit(['status' => 'confirmed', 'progress' => 'returned']),
            $this->unit(['status' => 'cancelled']),
        ];
        $this->assertTrue(OrderRating::eligible($tuntas));

        $belum = [
            $this->unit(['status' => 'confirmed', 'progress' => 'returned']),
            $this->unit(['status' => 'pending']),
        ];
        $this->assertFalse(OrderRating::eligible($belum));
    }

    public function test_pesanan_yang_seluruhnya_batal_tidak_dapat_dinilai(): void
    {
        $this->butuhCarbonDanEloquent();
        $this->pakaiWaktu();

        $this->assertFalse(OrderRating::eligible([
            $this->unit(['status' => 'cancelled']),
            $this->unit(['status' => 'cancelled']),
        ]));

        $this->assertFalse(OrderRating::eligible([]), 'Pesanan tanpa unit tidak dapat dinilai.');
    }

    public function test_aturan_hanya_ada_di_satu_tempat(): void
    {
        $controller = (string) file_get_contents(base_path('app/Http/Controllers/RentalFeedbackController.php'));
        $show = (string) file_get_contents(resource_path('views/rental/show.blade.php'));

        // Keduanya memakai kelas yang sama.
        $this->assertStringContainsString('OrderRating::eligible($units)', $controller);
        $this->assertStringContainsString('OrderRating::eligible($order->units)', $show);

        // Dan tidak lagi menghitung sendiri.
        $this->assertStringNotContainsString('$settled = fn', $controller);
        $this->assertStringNotContainsString('$ratingSettled', $show);
        $this->assertStringNotContainsString('GRACE_DAYS', $show);

        // Kalimat penolakan pun satu sumber.
        $this->assertStringContainsString('OrderRating::rejectionMessage()', $controller);
        $this->assertStringContainsString('Rating pesanan tersedia setelah seluruh unit selesai', OrderRating::rejectionMessage());
    }
}
