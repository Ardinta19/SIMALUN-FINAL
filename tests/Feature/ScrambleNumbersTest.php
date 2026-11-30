<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * "Scramble text" untuk angka (permintaan pemilik usaha: angka ikut berubah
 * dengan efek saat jumlah ditambah/dikurangi, juga di laman pelanggan).
 *
 * Tiga hal yang harus benar dan dikunci di sini:
 * 1. Skripnya kecil, tanpa pustaka, dan hanya mengganti digit — titik, "Rp",
 *    dan spasi tetap, jadi tata letak tidak bergeser.
 * 2. Gerak yang dikurangi dihormati (`prefers-reduced-motion: reduce`).
 * 3. Pembaca layar tidak dibanjiri: `aria-live` dimatikan selama digit diacak
 *    dan dinyalakan lagi tepat sebelum angka final ditulis.
 *
 * Ditambah: tata letak keranjang yang baru (dua kolom, ringkasan menempel)
 * memakai markup yang sama dengan skrip keranjang — kelas penanda yang dipakai
 * `berkah-cart-live.js` tidak boleh hilang saat tampilan dirapikan.
 */
class ScrambleNumbersTest extends TestCase
{
    public function test_skrip_scramble_mengganti_digit_saja(): void
    {
        $js = File::get(public_path('js/berkah-scramble.js'));

        $this->assertStringContainsString('window.bkScramble = scramble', $js);
        $this->assertStringContainsString("var GLYPH = '0123456789'", $js);
        $this->assertStringContainsString('GLYPH.indexOf(char) === -1', $js, 'Karakter selain digit tidak boleh ikut diacak.');
        $this->assertStringContainsString('requestAnimationFrame', $js);
        $this->assertStringContainsString('cancelAnimationFrame', $js, 'Permintaan sebelumnya harus dibatalkan agar tidak tumpang tindih.');

        // Tanpa pustaka pihak ketiga, tanpa build step.
        foreach (['gsap', 'GSAP', 'jQuery', 'import ', 'require('] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $js);
        }
    }

    public function test_gerak_dibatasi_dan_pembaca_layar_tidak_dibanjiri(): void
    {
        $js = File::get(public_path('js/berkah-scramble.js'));

        $this->assertStringContainsString('prefers-reduced-motion: reduce', $js);
        $this->assertStringContainsString("node.setAttribute('aria-live', 'off')", $js);
        // Urutan akhir: pengumuman dinyalakan dulu, teks final ditulis sesudahnya.
        $this->assertMatchesRegularExpression(
            "/if \(live && live !== 'off'\) node\.setAttribute\('aria-live', live\);\s*node\.textContent = target;/s",
            $js,
            'Satu perubahan teks = satu pengumuman.'
        );
    }

    public function test_skrip_dimuat_sebelum_pemakainya(): void
    {
        $layout = File::get(resource_path('views/catalog/layout.blade.php'));

        $scramble = strpos($layout, "asset('js/berkah-scramble.js')");
        $cart = strpos($layout, "asset('js/berkah-cart-live.js')");
        $price = strpos($layout, "asset('js/berkah-price.js')");

        $this->assertNotFalse($scramble);
        $this->assertTrue($scramble < $cart, 'Scramble harus dimuat sebelum skrip keranjang.');
        $this->assertTrue($scramble < $price, 'Scramble harus dimuat sebelum skrip harga.');
    }

    public function test_harga_kartu_dan_detail_memakai_efek_acak(): void
    {
        $js = File::get(public_path('js/berkah-price.js'));

        $this->assertStringContainsString('window.bkScramble', $js);
        $this->assertStringContainsString('total.textContent = label', $js, 'Tanpa skrip scramble, harga tetap tampil.');
    }

    public function test_tata_letak_keranjang_baru_tetap_memuat_penanda_skrip(): void
    {
        $cart = File::get(resource_path('views/catalog/cart.blade.php'));

        // Kerangka baru: kepala, dua kolom, ringkasan.
        foreach (['cart-head', 'cart-shell', 'cart-row', 'cart-summary', 'cart-empty'] as $kelas) {
            $this->assertStringContainsString($kelas, $cart, 'Kelas tata letak keranjang hilang: '.$kelas);
        }

        // Penanda yang dipakai berkah-cart-live.js dan tes lama.
        foreach ([
            'class="card body cart-item"',
            'data-cart-group="{{ $group[\'key\'] }}"',
            'data-cart-live',
            'data-cart-count',
            'data-cart-subtotal',
            'data-cart-total aria-live="polite" aria-atomic="true"',
            'data-cart-total-count aria-live="polite"',
            'id="cart-next"',
        ] as $penanda) {
            $this->assertStringContainsString($penanda, $cart);
        }
    }

    public function test_keranjang_punya_gaya_dua_kolom_dan_tema_gelap(): void
    {
        $css = File::get(public_path('css/berkah-experience.css'));
        $theme = File::get(public_path('css/berkah-theme.css'));

        $this->assertStringContainsString('.cart-shell {', $css);
        $this->assertStringContainsString('grid-template-columns: minmax(0, 1fr) 336px;', $css);
        $this->assertStringContainsString('.cart-summary {', $css);

        $this->assertStringContainsString('html[data-theme="dark"] :is(.cart-head__count, .cart-summary)', $theme);
        $this->assertStringContainsString('html[data-theme="dark"] .cart-dates', $theme);
    }
}
