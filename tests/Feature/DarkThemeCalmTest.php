<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Aksen mode gelap harus tenang, bukan menyala.
 *
 * Merah pekat di atas latar hitam tampak lebih menyala daripada warnanya
 * sendiri: mata menganggapnya sumber cahaya. Tombol selebar kartu dengan
 * aksen 69% jenuh karena itu melelahkan, terutama dipakai malam hari.
 *
 * Token aksen diturunkan saturasinya ~10% tanpa mengubah lightness, sehingga
 * kontras teks putih di atasnya justru naik. Tes ini mengunci dua hal:
 * saturasi tidak kembali naik, dan kontras tetap lolos.
 */
class DarkThemeCalmTest extends TestCase
{
    /** Batas saturasi untuk isian aksen besar di mode gelap. */
    private const SATURASI_MAKS = 63.0;

    private function blokGelap(): string
    {
        $css = (string) File::get(public_path('css/berkah-theme.css'));

        preg_match('/html\[data-theme="dark"\]\s*\{(.*?)\n\}/s', $css, $cocok);

        $this->assertNotEmpty($cocok, 'Blok tema gelap tidak ditemukan.');

        return $cocok[1];
    }

    private function token(string $nama): string
    {
        preg_match('/'.preg_quote($nama, '/').':\s*(#[0-9a-fA-F]{6});/', $this->blokGelap(), $cocok);

        $this->assertNotEmpty($cocok, 'Token '.$nama.' tidak ada di blok gelap.');

        return $cocok[1];
    }

    private function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [
            hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255,
            hexdec(substr($hex, 4, 2)) / 255,
        ];
    }

    private function saturasi(string $hex): float
    {
        [$r, $g, $b] = $this->rgb($hex);
        $maks = max($r, $g, $b);
        $min = min($r, $g, $b);

        if ($maks === $min) {
            return 0.0;
        }

        $l = ($maks + $min) / 2;

        return ($maks - $min) / (1 - abs(2 * $l - 1)) * 100 / 1.0;
    }

    private function luminansi(string $hex): float
    {
        $kanal = array_map(function (float $x): float {
            return $x <= 0.03928 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4;
        }, $this->rgb($hex));

        return 0.2126 * $kanal[0] + 0.7152 * $kanal[1] + 0.0722 * $kanal[2];
    }

    private function kontras(string $a, string $b): float
    {
        $la = $this->luminansi($a);
        $lb = $this->luminansi($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    public function test_aksen_gelap_tidak_menyala_berlebihan(): void
    {
        foreach (['--theme-brand', '--theme-brand-strong'] as $nama) {
            $nilai = $this->token($nama);

            $this->assertLessThanOrEqual(
                self::SATURASI_MAKS,
                $this->saturasi($nilai),
                $nama.' ('.$nilai.') terlalu menyala untuk latar gelap.'
            );
        }
    }

    public function test_teks_di_atas_aksen_gelap_tetap_terbaca(): void
    {
        // Label tombol memakai putih gading; itu yang harus lolos 4,5:1.
        foreach (['--theme-brand', '--theme-brand-strong'] as $nama) {
            $this->assertGreaterThanOrEqual(
                4.5,
                $this->kontras('#fff6f2', $this->token($nama)),
                'Label putih di atas '.$nama.' tidak terbaca.'
            );
        }
    }

    public function test_teks_aksen_tetap_terbaca_di_atas_kartu_gelap(): void
    {
        $kartu = $this->token('--theme-card');

        foreach (['--theme-accent-text', '--theme-danger-ink', '--theme-warning-ink'] as $nama) {
            $this->assertGreaterThanOrEqual(
                4.5,
                $this->kontras($this->token($nama), $kartu),
                $nama.' tidak terbaca di atas kartu gelap.'
            );
        }
    }

    public function test_judul_setiap_langkah_pendaftaran_terlihat(): void
    {
        $view = (string) File::get(resource_path('views/auth/register.blade.php'));

        // Tiga titik 1-2-3 hanya memberi tahu "ada tiga langkah", bukan langkah
        // apa. Judul ini yang menjawabnya, sekaligus dibaca pembaca layar.
        preg_match_all('/<h2 class="step-title">([^<]+)<\/h2>/', $view, $cocok);

        $this->assertSame(
            ['Data diri', 'Akun dan kata sandi', 'Alamat dan persetujuan'],
            $cocok[1],
            'Judul langkah pendaftaran berubah atau hilang.'
        );
    }
}
