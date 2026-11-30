<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Halaman pesanan pelanggan memakai bahasa visual yang sama dengan checkout.
 *
 * Yang dijaga di sini mudah rusak tanpa disadari: satu aturan CSS yang
 * terhapus membuat seluruh kartu berhenti bisa diklik, atau sudutnya kembali
 * berbeda dari halaman sebelumnya. Tidak ada galat yang muncul — hanya tampilan
 * yang berangsur tidak konsisten.
 */
class OrderPageAppearanceTest extends TestCase
{
    private function css(): string
    {
        return (string) File::get(public_path('css/berkah-experience.css'));
    }

    public function test_seluruh_kartu_pesanan_bisa_diklik(): void
    {
        $css = $this->css();

        $this->assertStringContainsString('.bk-order-card {', $css);
        $this->assertStringContainsString('.bk-order-card__link::after', $css);
        $this->assertStringContainsString('position: relative;', $css, 'Kartu pesanan harus menjadi acuan lapisan tautan.');
    }

    public function test_kartu_halaman_pesanan_berradius_sama_dengan_checkout(): void
    {
        $css = $this->css();

        $this->assertStringContainsString('.bk-order-filter,', $css);
        $this->assertStringContainsString('.bk-order-detail .card {', $css);
        $this->assertMatchesRegularExpression('/\.bk-order-detail \.card \{[^}]*border-radius: 22px;/s', $css);
    }

    public function test_detail_pesanan_dibungkus_kelas_yang_mengatur_kartunya(): void
    {
        $view = (string) File::get(resource_path('views/rental/show.blade.php'));

        $this->assertStringContainsString('class="bk-order-detail"', $view);
    }

    public function test_kartu_pesanan_tidak_menampilkan_status_bernilai_nol(): void
    {
        $view = (string) File::get(resource_path('views/rental/index.blade.php'));

        $this->assertStringContainsString("_units_count'} > 0", $view, 'Status dengan jumlah nol harus dilewati.');
    }
}
