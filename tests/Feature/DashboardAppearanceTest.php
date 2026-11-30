<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Dasbor pelanggan memakai bahasa visual yang sama dengan pesanan dan checkout,
 * dan tetap terbaca di tema gelap.
 *
 * Dua hal yang mudah hilang tanpa disadari: kartu progres yang tetap putih di
 * halaman gelap (karena tidak punya nilai tema), dan geometri kartu yang
 * menyimpang dari halaman lain.
 */
class DashboardAppearanceTest extends TestCase
{
    private function css(): string
    {
        return (string) File::get(public_path('css/berkah-experience.css'));
    }

    public function test_kartu_dasbor_berradius_sama_dengan_kartu_pesanan(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression('/\.bk-tracking-item \{[^}]*border-radius: 22px;/s', $css);
        $this->assertMatchesRegularExpression('/\.bk-dashboard-welcome \{[^}]*border-radius: 26px;/s', $css);
        $this->assertStringContainsString('.bk-dashboard {', $css);
    }

    public function test_tautan_buka_unit_melebar_penuh_di_dasar_kartu(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression('/\.bk-tracking-item__link \{[^}]*justify-self: stretch;/s', $css);
    }

    public function test_kartu_progres_punya_warna_tema_gelap(): void
    {
        $tema = (string) File::get(public_path('css/berkah-theme.css'));

        // Tanpa aturan ini kartu progres tetap putih di halaman gelap.
        $this->assertMatchesRegularExpression(
            '/html\[data-theme="dark"\] \.bk-tracking-item \{[^}]*background: var\(--theme-surface\);/s',
            $tema
        );
        $this->assertStringContainsString('html[data-theme="dark"] .bk-tracking-item__actions a {', $tema);
    }
}
