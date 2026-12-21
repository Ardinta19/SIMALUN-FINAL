<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Aturan pembayaran tidak boleh tinggal di Blade.
 *
 * Halaman detail unit dulu memanggil `app(RentalPaymentDeadline::class)` dan
 * `app(RentalDesignDeadline::class)` langsung dari tampilan, lalu memakai hasil
 * hitungannya di belasan tempat. Aturan bisnis yang hidup di tampilan tidak bisa
 * diuji tanpa merender halaman, dan pengendali tidak punya cara mengetahui
 * keadaan yang sama dengan yang dilihat pelanggan.
 *
 * Tes ini memaku pemindahannya ke `App\Support\UnitPaymentState`.
 */
class UnitPaymentRuleTest extends TestCase
{
    private function baca(string $relatif): string
    {
        return (string) file_get_contents(base_path($relatif));
    }

    public function test_tampilan_unit_tidak_lagi_memanggil_layanan(): void
    {
        $view = $this->baca('resources/views/rental/unit.blade.php');

        $this->assertStringNotContainsString('app(\App\Services', $view);
        $this->assertStringNotContainsString('$deadlinePolicy', $view);
        $this->assertStringNotContainsString('$designPolicy', $view);
        $this->assertStringNotContainsString('eligibleForLatePayment($unit)', $view);
        $this->assertStringContainsString('$bayar->', $view, 'Tampilan harus membaca hasil hitungan pengendali.');
    }

    public function test_pengendali_menghitung_sekali_dan_mengirimkannya(): void
    {
        $controller = $this->baca('app/Http/Controllers/RentalOrderController.php');

        $awal = strpos($controller, 'public function customerUnit(');
        $this->assertNotFalse($awal);
        // Baca seluruh badan metode, bukan potongan karakter tetap: blok
        // pemeriksaan sesi Xendit membuat metode ini lebih panjang dari
        // potongan lama, padahal penanda yang dipaku tetap berada di metode
        // yang sama.
        $akhir = strpos($controller, "\n    public function ", $awal + 1);
        $badan = $akhir === false ? substr($controller, $awal) : substr($controller, $awal, $akhir - $awal);

        $this->assertStringContainsString('UnitPaymentState::for($unit)', $badan);
        $this->assertStringContainsString("'bayar'", $badan);
        $this->assertStringContainsString("'latestPreview'", $badan);
    }

    public function test_state_memuat_seluruh_aturan_yang_dulu_dihitung_di_tampilan(): void
    {
        $kelas = $this->baca('app/Support/UnitPaymentState.php');

        foreach ([
            'eligibleForLatePayment($unit)',
            '$payment->isDue($unit)',
            'payment_review_hold',
            'graceDeadline($unit)',
            "cancel_code === 'payment_timeout'",
            'design->deadline($unit)',
            'designOverrideActive()',
            'payableAmount()',
        ] as $penanda) {
            $this->assertStringContainsString($penanda, $kelas, 'UnitPaymentState kehilangan: '.$penanda);
        }
    }

    public function test_masa_tenggang_hanya_diisi_untuk_batal_karena_tenggat(): void
    {
        $kelas = $this->baca('app/Support/UnitPaymentState.php');

        // Batas kirim bukti selalu ada; batas khusus pembatalan hanya bila
        // unit batal karena tenggat — dua hal berbeda, jangan digabung.
        $this->assertStringContainsString('graceDeadlineBatas:', $kelas);
        $this->assertStringContainsString('graceDeadline: $unit->cancel_code', $kelas);
    }
}
