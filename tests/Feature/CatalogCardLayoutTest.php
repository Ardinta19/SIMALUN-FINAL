<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Tinggi kartu katalog yang tidak seimbang.
 *
 * Keluhan: kartu Mirror Standing Jumbo, Flowerbox, dan Gelombang memanjang
 * karena swatch warna membawa nama, sehingga kolom grid meregang dan tombol
 * Tambah menggantung jauh dari isi kartu. Yang dijaga di sini:
 *
 *  1. Kartu dan isinya kolom flex → baris jumlah unit + Tambah menempel di dasar.
 *  2. Warna lebih dari enam tampil sebagai bulatan saja di kartu (bukan di
 *     halaman detail).
 */
class CatalogCardLayoutTest extends TestCase
{
    private function css(): string
    {
        return (string) File::get(public_path('css/berkah-experience.css'));
    }

    private function picker(): string
    {
        return (string) File::get(resource_path('views/catalog/_variant_picker.blade.php'));
    }

    public function test_kartu_dan_isi_kartu_berbentuk_kolom_flex(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression(
            '/\.bk-experience \.grid \.bk-product-card \{\s*display: flex;\s*flex-direction: column;/',
            $css,
            'Kartu katalog harus kolom flex supaya tombol Tambah menempel di dasar.'
        );

        $this->assertMatchesRegularExpression(
            '/\.bk-experience \.grid \.bk-product-card \.body \{\s*display: flex;\s*flex-direction: column;\s*flex: 1;/',
            $css,
            'Isi kartu harus meregang mengisi sisa tinggi kartu.'
        );
    }

    public function test_hanya_kartu_yang_menyembunyikan_nama_warna_saat_warna_banyak(): void
    {
        $css = $this->css();

        $this->assertStringContainsString(
            '.bk-experience .grid .bk-product-card .bk-variants--many .bk-variant__name',
            $css,
            'Aturan sembunyikan nama warna harus dibatasi ke kartu katalog.'
        );

        // Halaman detail memakai kelas yang sama, jadi selektornya tidak boleh
        // menembak `.bk-variants--many` secara global.
        $this->assertStringNotContainsString(
            "\n.bk-variants--many .bk-variant__name",
            $css
        );
    }

    public function test_kelas_padat_hanya_dipasang_saat_warna_lebih_dari_enam(): void
    {
        $picker = $this->picker();

        $this->assertStringContainsString('$variants->count() > 6', $picker);
        $this->assertStringContainsString("' bk-variants--many'", $picker);
    }

    public function test_swatch_tetap_punya_nama_untuk_pembaca_layar(): void
    {
        $picker = $this->picker();

        // Nama warna tetap ada di DOM (disembunyikan secara visual), bukan
        // dihapus — pembaca layar dan atribut title masih membacanya.
        $this->assertStringContainsString('class="bk-variant__name"', $picker);
        $this->assertStringContainsString('title="{{ $variant->name }}', $picker);
        $this->assertStringContainsString('Warna: {{ $vkInitial?->name }}', $picker);
    }
}
