<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Pola modern yang disalin dari panduan `modern-web-guidance` (Google Chrome)
 * wajib tetap dibungkus `@supports`.
 *
 * Aplikasi ini masih dilayani ke WebView lama. Fitur baru boleh dipakai, tetapi
 * tidak boleh menjadi satu-satunya jalan: tanpa pembungkus itu, satu baris CSS
 * bisa mematikan tata letak di peramban yang tidak mengenal fiturnya — dan
 * tidak ada galat yang muncul untuk memberi tahu.
 */
class ModernWebGuidanceTest extends TestCase
{
    private function css(string $name): string
    {
        return (string) File::get(public_path('css/'.$name));
    }

    public function test_padding_kartu_berbasis_wadah_dibungkus_supports(): void
    {
        $css = $this->css('berkah-experience.css');

        $this->assertStringContainsString('@supports (padding: 1cqi)', $css);
        $this->assertStringContainsString('container-type: inline-size;', $css);

        // Padding cadangan (vw) harus tetap ada untuk peramban tanpa cqi.
        $this->assertStringContainsString('clamp(16px, 2.6vw, 22px)', $css);
    }

    public function test_animasi_details_dibungkus_supports(): void
    {
        $css = $this->css('berkah-experience.css');

        $this->assertStringContainsString('@supports (interpolate-size: allow-keywords)', $css);
        $this->assertStringContainsString('::details-content', $css);
    }

    public function test_garis_bawah_tautan_memakai_text_decoration(): void
    {
        foreach (['berkah-admin.css', 'berkah-ui-kit.css'] as $berkas) {
            $css = $this->css($berkas);

            $this->assertStringContainsString('text-underline-offset', $css, $berkas);
            $this->assertStringNotContainsString(
                "text-decoration: none;\n    border-bottom: 1px solid rgba(122, 18, 48, .25);",
                $css,
                $berkas.' masih memakai border sebagai garis bawah tautan.'
            );
        }
    }

    public function test_pemenggalan_teks_diatur_seimbang(): void
    {
        $css = $this->css('berkah-experience.css');

        $this->assertStringContainsString('text-wrap: balance', $css);
        $this->assertStringContainsString('text-wrap: pretty', $css);
    }

    /**
     * Tidak ada kolom isian yang digambar sebagai garis bawah saja.
     *
     * Kotak isian lebih mudah dikenali: batas atas dan bawahnya terlihat, jadi
     * mata tahu di mana isian mulai dan berakhir. Aturan garis bawah hanya
     * boleh muncul pada tab (indikator pilihan), bukan pada kendali formulir.
     */
    public function test_tidak_ada_kolom_isian_bergaris_bawah_saja(): void
    {
        $pelanggaran = [];

        foreach (glob(public_path('css/*.css')) as $berkas) {
            $css = (string) File::get($berkas);

            preg_match_all('/([^{}]{0,120}(?:input|select|textarea)[^{}]{0,80})\{([^{}]*)\}/', $css, $cocok, PREG_SET_ORDER);

            foreach ($cocok as [$utuh, $selector, $isi]) {
                if (! str_contains($isi, 'border-bottom')) {
                    continue;
                }

                if (preg_match('/(?<!-)border\s*:/', $isi)) {
                    continue;
                }

                if (str_contains($selector, 'tab')) {
                    continue;
                }

                $pelanggaran[] = basename($berkas).': '.trim($selector);
            }
        }

        $this->assertSame([], $pelanggaran, 'Kolom isian digambar sebagai garis bawah.');
    }

    public function test_enter_di_layar_pembuka_aman_untuk_ime(): void
    {
        $js = (string) File::get(public_path('js/berkah-login-splash.js'));

        $this->assertStringContainsString('event.isComposing', $js);
    }

    public function test_skill_agen_tidak_ikut_masuk_git(): void
    {
        $ignore = (string) File::get(base_path('.gitignore'));

        foreach (['/.agents', '/.claude', '/skills-lock.json'] as $jalur) {
            $this->assertStringContainsString($jalur, $ignore, $jalur.' harus diabaikan git.');
        }
    }
}
