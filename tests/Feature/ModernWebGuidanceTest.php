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
