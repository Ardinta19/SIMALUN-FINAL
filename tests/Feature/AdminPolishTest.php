<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Perapian panel admin: satu skala, satu cara masuk kartu, satu ukuran sentuh.
 *
 * Tiga hal yang dulu berbeda diam-diam:
 *
 *  * radius kontrol ditulis sebagai angka lepas (8/10/12/14/18/24 px) padahal
 *    token `--adm-r-*` sudah ada — dua piksel selisihnya tidak terlihat
 *    satu per satu, tetapi membuat tombol dan kolom isian tidak pernah benar
 *    benar sebangun;
 *  * satu-satunya jalan masuk kartu pesanan adalah tombol kecil di kanan
 *    bawah, sementara nama pelanggan di judul — sasaran paling besar — mati;
 *  * tombol aksi baris 38 px dan chip saran 32 px hanya nyaman untuk kursor.
 */
class AdminPolishTest extends TestCase
{
    private function css(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    public function test_radius_admin_hanya_dari_skala_atau_bulat(): void
    {
        $css = preg_replace('!/\*.*?\*/!s', '', $this->css());

        preg_match_all('/border-radius:\s*([^;}]+)/', $css, $cocok);

        $asing = [];

        foreach ($cocok[1] as $nilai) {
            $nilai = trim($nilai);

            // Token skala, pil, lingkaran, atau sudut kendali kecil yang
            // sengaja menempel pada kotak centang / cincin fokus.
            if (str_starts_with($nilai, 'var(--adm-r')
                || in_array($nilai, ['4px', '6px', '99px', '999px', '50%', 'inherit', '0'], true)) {
                continue;
            }

            // Bentuk asimetris (mis. tab yang menempel pada panel) memang
            // tidak bisa diambil dari satu token; nilainya tetap kecil.
            if (preg_match('/^[0-9]+px\s+[0-9]+px\s+[0-9]+px\s+[0-9]+px$/', $nilai)) {
                continue;
            }

            $asing[] = $nilai;
        }

        $this->assertSame([], $asing, 'Radius di luar skala: '.implode(', ', $asing));
    }

    public function test_kontrol_bersama_memakai_radius_skala_admin(): void
    {
        $this->assertStringContainsString('--fc-radius: var(--adm-r-md);', $this->css(),
            'Kontrol bersama (kalender, lembar pilihan) harus 14 px seperti tombol admin.');
    }

    public function test_judul_kartu_pesanan_menjadi_pintu_masuk(): void
    {
        $view = (string) File::get(resource_path('views/rental/admin.blade.php'));

        $this->assertMatchesRegularExpression(
            '/<h2 id="adm-order-\{\{ \$order->id \}\}"><a class="adm-card__link" href="\{\{ route\(\'admin\.rental\.orders\.show\', \$order\) \}\}">/',
            $view,
            'Nama pelanggan di judul kartu harus menaut ke detail pesanan.'
        );

        // Seluruh kartu sengaja TIDAK dijadikan tautan teregang: chip tugas di
        // dalamnya punya alamat sendiri dan akan tertutup lapisan itu.
        $css = $this->css();
        $this->assertStringNotContainsString('.adm-card__link::after', $css,
            'Jangan menutup kartu dengan tautan teregang.');
        $this->assertStringContainsString('adm-tasklist', $view,
            'Chip tugas harus tetap ada di dalam kartu.');
    }

    public function test_kendali_kecil_cukup_besar_di_perangkat_sentuh(): void
    {
        $css = preg_replace('/\s+/', ' ', $this->css());

        $this->assertStringContainsString('@media (pointer: coarse) {', $css);
        $this->assertMatchesRegularExpression(
            '/@media \(pointer: coarse\) \{ \.adm-app :is\(\.adm-btn--sm, \.adm-chip--link, \.adm-quietdays summary, \.adm-chart__segbtn, \.adm-suggest__item, \.adm-suggest__chip, \.adm-page-note summary, \.adm-faq summary\) \{ min-height: var\(--adm-touch\); \}/',
            $css,
            'Kendali kecil harus naik ke 44 px di perangkat sentuh.'
        );
    }

    public function test_aksen_gelap_admin_tidak_menyala(): void
    {
        $css = $this->css();

        preg_match('/html\[data-theme="dark"\]\s*\{(.*?)\n\}/s', $css, $blok);
        $this->assertNotEmpty($blok, 'Blok gelap admin tidak ditemukan.');

        foreach (['--adm-solid' => 72.0, '--adm-danger-solid' => 67.0] as $token => $maks) {
            preg_match('/'.preg_quote($token, '/').':\s*(#[0-9a-f]{6});/', $blok[1], $cocok);
            $this->assertNotEmpty($cocok, $token.' tidak ditemukan di blok gelap.');

            [$r, $g, $b] = array_map(
                fn ($i) => hexdec(substr(ltrim($cocok[1], '#'), $i, 2)) / 255,
                [0, 2, 4]
            );
            $m = max($r, $g, $b);
            $n = min($r, $g, $b);
            $l = ($m + $n) / 2;
            $saturasi = $m === $n ? 0.0 : ($m - $n) / (1 - abs(2 * $l - 1)) * 100;

            $this->assertLessThanOrEqual($maks, $saturasi, $token.' terlalu menyala di latar gelap.');
        }
    }

    public function test_semua_judul_admin_dipenggal_seimbang(): void
    {
        $this->assertStringContainsString('text-wrap: balance', $this->css());
    }
}
