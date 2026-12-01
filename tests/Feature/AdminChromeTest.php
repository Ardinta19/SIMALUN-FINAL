<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Dua hal di lapisan "kerangka" panel admin yang mudah rusak tanpa terlihat
 * di layar:
 *
 *  1. **Cetak dari tema gelap.** `berkah-theme.css` mengembalikan token
 *     `--theme-*` ke nilai terang saat dicetak, tetapi panel admin memakai
 *     token `--adm-*` miliknya sendiri — tanpa pengembalian yang sama, kartu
 *     tercetak gelap (tinta tebal) atau teks terang di atas kertas putih.
 *     Bilah bawah ponsel juga harus hilang saat dicetak.
 *  2. **Cincin fokus di dalam wadah bergulir.** `berkah-ui-kit.css` dimuat
 *     setelah `berkah-admin.css` dan memasang cincin fokus global; aturan
 *     admin untuk chip antrean harus lebih kuat, kalau tidak cincinnya
 *     terpotong tepi `.adm-chipbar` yang bisa digeser.
 */
class AdminChromeTest extends TestCase
{
    private function css(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    public function test_cetak_admin_terang_dan_tanpa_bilah_bawah(): void
    {
        $css = preg_replace('/\s+/', ' ', $this->css());

        // Berkas ini punya beberapa blok cetak (buku kas, jadwal, lalu blok
        // utama). Yang diuji adalah blok utama, dikenali dari daftar
        // penyembunyiannya — bukan blok cetak pertama di berkas.
        $start = strpos($css, '@media print { .adm-sidebar, .adm-topbar');
        $this->assertNotFalse($start, 'Blok @media print utama hilang dari CSS admin.');

        $blok = substr($css, $start, 4000);

        // Navigasi bawah ponsel tidak ikut tercetak.
        $this->assertMatchesRegularExpression('/\.adm-bottomnav \{ display: none !important; \}/', $blok);

        // Token admin dikembalikan ke nilai terang saat dicetak.
        $this->assertMatchesRegularExpression(
            '/html\[data-theme="dark"\] \{ color-scheme: light; --adm-cream: #ffffff;/',
            $blok,
            'Token --adm-* tidak dikembalikan ke nilai terang saat dicetak.'
        );

        foreach (['--adm-surface: #ffffff;', '--adm-ink: #1d1116;', '--adm-line: #d9c7cc;'] as $token) {
            $this->assertStringContainsString($token, $blok, 'Token cetak hilang: '.$token);
        }
    }

    public function test_cincin_fokus_chip_antrean_lebih_kuat_dari_aturan_global(): void
    {
        $css = $this->css();

        // Selektor (0,3,3) mengalahkan `html body :is(...)` (0,3,1) milik ui-kit.
        $this->assertMatchesRegularExpression(
            '/html body \.adm-app \.adm-chipbar :is\(a, button\):focus-visible \{ outline-offset: -3px; \}/',
            $css,
            'Cincin fokus chip antrean akan terpotong wadah bergulir.'
        );
    }
}
