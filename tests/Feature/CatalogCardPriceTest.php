<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Harga kartu katalog: total mengikuti jumlah unit (dan jumlah hari bila
 * tanggal dipilih), foto tidak dipotong, dan kisi kartu mengatur kolomnya
 * sendiri tanpa titik henti yang membuat kartu melebar tiba-tiba.
 *
 * Permintaan pemilik usaha: "kalau ditambah jadi 2, harganya juga berubah
 * jadi total sesuai jumlahnya" dan "tampilannya full size, gambar tidak
 * terpotong, otomatis terlayout".
 */
class CatalogCardPriceTest extends TestCase
{
    public function test_harga_kartu_memakai_partial_dengan_total_hidup(): void
    {
        $price = File::get(resource_path('views/catalog/_price.blade.php'));

        foreach ([
            'class="price"',
            'data-bk-price',
            'data-unit-price',
            'data-unit-days',
            'data-bk-price-total',
            'data-bk-price-per',
            'data-bk-price-calc',
            'aria-live="polite"',
        ] as $penanda) {
            $this->assertStringContainsString($penanda, $price, 'Partial harga kehilangan: '.$penanda);
        }

        // Tanpa JavaScript angka awal tetap ditulis server (termasuk bila
        // tanggal dipilih: harga × jumlah hari).
        $this->assertStringContainsString('number_format($priceTotal', $price);
        $this->assertStringContainsString('diffInDays', $price);

        // Satu partial dipakai katalog dan halaman detail.
        foreach (['index', 'show'] as $view) {
            $this->assertStringContainsString(
                "@include('catalog._price'",
                File::get(resource_path('views/catalog/'.$view.'.blade.php')),
                'Halaman '.$view.' harus memakai partial harga.'
            );
        }
    }

    public function test_skrip_harga_memakai_intl_tanpa_animasi(): void
    {
        $js = File::get(public_path('js/berkah-price.js'));

        $this->assertStringContainsString("Intl.NumberFormat('id-ID')", $js);
        $this->assertStringContainsString("addEventListener('input'", $js);
        $this->assertStringContainsString("addEventListener('change'", $js);
        $this->assertStringContainsString('data-unit-days', $js);
        $this->assertStringContainsString('pageshow', $js, 'Nilai lama dari cache peramban harus digambar ulang.');

        // Angka uang tidak dianimasikan: diganti seketika lewat textContent.
        foreach (['innerHTML', 'requestAnimationFrame', 'setInterval', 'GSAP'] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $js, 'Angka uang tidak boleh memakai '.$terlarang);
        }

        $layout = File::get(resource_path('views/catalog/layout.blade.php'));
        $this->assertStringContainsString("asset('js/berkah-price.js')", $layout);
    }

    public function test_kisi_otomatis_dan_foto_tidak_dipotong(): void
    {
        $layout = File::get(resource_path('views/catalog/layout.blade.php'));

        $this->assertStringContainsString('repeat(auto-fill', $layout, 'Kisi katalog harus mengatur kolomnya sendiri.');
        $this->assertStringNotContainsString('repeat(3,minmax(0,1fr))', $layout, 'Titik henti kolom lama harus dicabut.');

        $css = File::get(public_path('css/berkah-experience.css'));

        $this->assertMatchesRegularExpression(
            '/\.bk-product-card \.photo \{.*?height: auto;.*?object-fit: contain;.*?\}/s',
            $css,
            'Foto kartu harus utuh (contain) dan tidak ditarik memenuhi tinggi kartu.'
        );
        $this->assertStringContainsString('.bk-product-card .bk-atc__label-short {', $css);
        $this->assertStringContainsString('.price__calc', $css);
    }
}
