<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Sasaran sentuh di halaman tamu.
 *
 * Halaman admin punya `--adm-touch: 44px` dan penyesuaian `(pointer: coarse)`
 * sejak lama. Di sisi tamu, beberapa kendali sengaja rapat untuk desktop —
 * tombol suka 40 px, tombol warna 34 px, saran pencarian 40 px, tindakan pada
 * kartu pelacakan 36 px. Di layar sentuh ukuran itu terlalu kecil untuk ibu
 * jari, jadi semuanya dinaikkan ke 44 px **hanya** pada penunjuk kasar;
 * kerapatan desktop tidak berubah.
 */
class GuestTouchTargetTest extends TestCase
{
    private function cssPengalaman(): string
    {
        return (string) File::get(public_path('css/berkah-experience.css'));
    }

    private function cssUiKit(): string
    {
        return (string) File::get(public_path('css/berkah-ui-kit.css'));
    }

    public function test_ukuran_sentuh_baku_empat_puluh_empat_piksel(): void
    {
        $this->assertMatchesRegularExpression('/--bk-touch:\s*44px/', $this->cssUiKit());
    }

    public function test_kendali_kecil_dinaikkan_pada_penunjuk_kasar(): void
    {
        $css = $this->cssPengalaman();

        $pola = '/@media \(pointer: coarse\)\s*\{[^}]*?:is\(|@media \(pointer: coarse\)\s*\{(.*?)\n\}/s';
        $this->assertMatchesRegularExpression($pola, $css, 'Blok penunjuk kasar hilang.');

        preg_match('/@media \(pointer: coarse\)\s*\{(.*?)\n\}/s', $css, $blok);
        $isi = $blok[1] ?? '';

        foreach (['.bk-like', '.bk-variant', '.bk-search__chip', '.bk-tracking-item__actions a'] as $kendali) {
            $this->assertStringContainsString($kendali, $isi, $kendali.' belum dinaikkan pada layar sentuh.');
        }

        $this->assertStringContainsString('min-height: var(--bk-touch)', $isi);
    }

    public function test_kerapatan_desktop_tidak_ikut_membengkak(): void
    {
        $css = $this->cssPengalaman();

        // Nilai dasar tetap seperti semula; hanya media query yang menaikkan.
        $this->assertMatchesRegularExpression('/\.bk-variant\s*\{[^}]*min-height:\s*34px/s', $css);
        $this->assertMatchesRegularExpression('/\.bk-like\s*\{[^}]*min-height:\s*40px/s', $css);
        $this->assertMatchesRegularExpression('/\.bk-search__chip\s*\{[^}]*min-height:\s*40px/s', $css);
        $this->assertMatchesRegularExpression('/\.bk-tracking-item__actions a\s*\{[^}]*min-height:\s*36px/s', $css);
    }

    public function test_kendali_yang_sudah_besar_tetap_dijaga_blok_lain(): void
    {
        // Tombol utama, stepper jumlah, dan ikon kecil sudah punya aturan
        // sendiri; tes ini memastikan aturan itu tidak hilang saat disunting.
        $this->assertMatchesRegularExpression(
            '/@media \(pointer: coarse\)\s*\{[^}]*\.bk-qty__btn/s',
            File::get(public_path('css/berkah-motion.css')),
            'Stepper jumlah kehilangan sasaran sentuh 44 px.'
        );

        $uiKit = $this->cssUiKit();
        $this->assertMatchesRegularExpression(
            '/@media \(pointer: coarse\)\s*\{[^}]*:where\(\.btn,/s',
            $uiKit,
            'Tombol utama kehilangan sasaran sentuh 44 px.'
        );
    }

    public function test_halaman_tamu_memakai_kelas_yang_diatur(): void
    {
        $css = $this->cssPengalaman();

        // Kelas yang menjadi objek tes ini harus benar-benar dipakai view tamu,
        // supaya aturannya tidak menjadi CSS mati.
        $view = (string) File::get(resource_path('views/catalog/show.blade.php'))
            .(string) File::get(resource_path('views/catalog/_variant_picker.blade.php'))
            .(string) File::get(resource_path('views/catalog/product-feedback.blade.php'));

        foreach (['bk-variant', 'bk-like'] as $kelas) {
            $this->assertStringContainsString($kelas, $view, 'Kelas '.$kelas.' tidak dipakai lagi.');
            $this->assertMatchesRegularExpression('/\.'.preg_quote($kelas, '/').'(?![\w-])/', $css);
        }
    }
}
