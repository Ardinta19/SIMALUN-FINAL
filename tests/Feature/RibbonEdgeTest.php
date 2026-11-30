<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Tepi pita berjalan.
 *
 * Gradien tepi dulu hanya 20 px: huruf yang sedang melewati tepi masih terbaca
 * separuh sebelum terpotong `overflow: hidden`, jadi pada tangkapan layar ia
 * tampak seperti teks yang terpotong. Sekarang gradasinya selebar satu kata
 * dan tidak ada lagi nilai 20 px yang tersisa.
 */
class RibbonEdgeTest extends TestCase
{
    private function css(): string
    {
        return (string) File::get(public_path('css/berkah-experience.css'));
    }

    public function test_gradasi_tepi_pita_selebar_satu_kata_dan_memakai_satu_nilai(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression('/--bk-ribbon-fade:\s*clamp\((\d+)px/', $css);
        preg_match('/--bk-ribbon-fade:\s*clamp\((\d+)px/', $css, $cocok);
        $this->assertGreaterThanOrEqual(28, (int) $cocok[1], 'Gradasi tepi terlalu sempit untuk menyembunyikan glyph.');

        $this->assertStringContainsString('#000 var(--bk-ribbon-fade)', $css);
        $this->assertStringContainsString('calc(100% - var(--bk-ribbon-fade))', $css);
        $this->assertStringNotContainsString('#000 20px', $css, 'Gradasi lama 20 px masih tersisa.');
    }

    public function test_keterangan_langkah_punya_ruang_untuk_ekor_huruf(): void
    {
        $css = $this->css();

        // `.bk-ribbon` memberi ruang tegak lebih dari 10 px, dan baris
        // keterangan memakai line-height longgar supaya g/y/p tidak terpangkas.
        $this->assertMatchesRegularExpression('/\.bk-ribbon \{(?:(?!\}).)*?padding: 12px 0;/s', $css);
        $this->assertMatchesRegularExpression('/\.bk-ribbon__step p \{\s*line-height: 1\.4;/s', $css);
    }
}
