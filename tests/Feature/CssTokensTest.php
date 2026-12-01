<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Variabel CSS yang dipakai harus punya definisi.
 *
 * `var(--token)` yang tidak pernah didefinisikan tidak menimbulkan galat —
 * peramban diam-diam memakai nilai cadangan atau mewarisi nilai induk. Karena
 * itu salah tulis seperti `--adm-fs-13` (seharusnya `--adm-fs-xs`) hanya
 * terlihat sebagai ukuran huruf yang "aneh", bukan sebagai kesalahan.
 *
 * Tes ini mengumpulkan semua `--token:` di `public/css` lalu memastikan setiap
 * `var(--token` yang dipakai berasal dari daftar itu. Sebagian kecil token
 * memang sengaja dipasang dari markup atau skrip (posisi pointer, indeks
 * animasi, durasi toast); daftar putih di bawah menyebutkannya satu per satu
 * supaya pengecualian tetap terlihat di code review.
 */
class CssTokensTest extends TestCase
{
    /**
     * Token yang nilainya ditulis sebaris oleh Blade atau JavaScript.
     *
     * @var list<string>
     */
    private const DYNAMIC = [
        '--bp',                  // posisi radial pelanggan (blade partial)
        '--mx',                  // posisi bayangan kursor (berkah-motion.js)
        '--my',
        '--adm-i',               // indeks baris animasi admin (admin-dashboard.js)
        '--adm-toast-life',      // lama toast (berkah-admin.js)
        '--bk-ribbon-duration',  // kecepatan pita kontak (berkah-ribbon.js)
        '--bk-ribbon-shift',
        '--dash-hud-top',        // tinggi HUD dasbor (admin-dashboard.js)
        '--bk-swatch',           // warna varian papan (catalog/admin + _variant_picker)
        '--i',                   // indeks huruf animasi masuk/daftar (register, dashboard)
        '--spark-len',           // panjang garis grafik dasbor (roles/admin/dashboard)
        '--surface-raised',      // permukaan terangkat, ditulis di _tokens.blade.php
        '--bk-danger-ink',       // warna galat yang bisa ditimpa halaman (berkah-controls)
    ];

    /** @return array{defined: array<string, true>, used: array<string, array<string, true>>} */
    private function scan(): array
    {
        $defined = [];
        $used = [];

        foreach (File::glob(public_path('css/*.css')) as $path) {
            $css = (string) File::get($path);

            preg_match_all('/(--[a-zA-Z0-9_-]+)\s*:/', $css, $defs);
            foreach ($defs[1] as $name) {
                $defined[$name] = true;
            }

            preg_match_all('/var\(\s*(--[a-zA-Z0-9_-]+)/', $css, $uses);
            foreach ($uses[1] as $name) {
                $used[$name][basename($path)] = true;
            }
        }

        return ['defined' => $defined, 'used' => $used];
    }

    public function test_setiap_var_css_punya_definisi(): void
    {
        ['defined' => $defined, 'used' => $used] = $this->scan();

        $missing = [];
        foreach ($used as $name => $files) {
            if (isset($defined[$name]) || in_array($name, self::DYNAMIC, true)) {
                continue;
            }

            $missing[] = $name.' ('.implode(', ', array_keys($files)).')';
        }

        sort($missing);

        $this->assertSame([], $missing, "Variabel CSS tanpa definisi:\n- ".implode("\n- ", $missing));
    }

    public function test_token_tema_yang_dipakai_lapisan_pelanggan_ada(): void
    {
        $theme = (string) File::get(public_path('css/berkah-theme.css'));

        // Dipakai chip keranjang dan ringkasan; tanpa definisi nilainya jatuh ke
        // cadangan sehingga aksen pink di tema gelap hilang.
        foreach (['--theme-accent-light', '--theme-line-strong'] as $token) {
            $this->assertMatchesRegularExpression(
                '/'.preg_quote($token, '/').':\s*#[0-9a-fA-F]{3,8};/',
                $theme,
                'Token tema belum didefinisikan: '.$token
            );
        }
    }

    public function test_ukuran_huruf_dasbor_memakai_skala_admin(): void
    {
        $dashboard = (string) File::get(public_path('css/berkah-dashboard.css'));

        // `--adm-fs-13` tidak pernah ada; nilai 13 px turun dari `--adm-fs-xs`.
        $this->assertStringNotContainsString('--adm-fs-13', $dashboard);
        $this->assertStringContainsString('var(--adm-fs-xs', $dashboard);
    }
}
