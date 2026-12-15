<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Angka uang di keranjang mendarat dengan efek acak (putaran ini).
 *
 * Riwayat keputusan: putaran 39 mencabut animasi "pop" pada total keranjang
 * (kelas `is-updated` + keyframes `bk-total-pop`) karena angkanya melompat dan
 * menggeser mata. Pemilik usaha sekarang meminta efek *scramble text* saat
 * jumlah ditambah/dikurangi: digitnya berputar ± 0,4 detik lalu berhenti di
 * angka sebenarnya — tanpa skala, tanpa kedip warna, tanpa menggeser tata
 * letak (digit saja yang diganti, `tabular-nums`).
 *
 * Yang dijaga tes ini: efek pop lama tetap mati, efek acak yang baru terpasang,
 * dan pembaca layar tetap menerima satu pengumuman di akhir.
 */
class CartQuietNumbersTest extends TestCase
{
    public function test_skrip_keranjang_memakai_efek_acak_bukan_animasi_pop(): void
    {
        $script = (string) file_get_contents(public_path('js/berkah-cart-live.js'));

        // Efek lama tetap dicabut.
        $this->assertStringNotContainsString('is-updated', $script);
        $this->assertStringNotContainsString('pulse', $script);
        $this->assertStringNotContainsString('bk-total-pop', $script);

        // Angka ditulis lewat satu pintu: `write()` memakai bkScramble bila ada.
        $this->assertStringContainsString("document.querySelector('[data-cart-total]')", $script);
        $this->assertStringContainsString("write(document.querySelector('[data-cart-total]'), payload.total_label", $script);
        $this->assertStringContainsString("write(document.querySelector('[data-cart-total-count]'), payload.count + ' unit'", $script);
        $this->assertStringContainsString('window.bkScramble', $script);
        // Tanpa skrip scramble, angka tetap berganti seketika.
        $this->assertStringContainsString('node.textContent = text;', $script);
    }

    public function test_css_tidak_memuat_keyframes_angka_keranjang(): void
    {
        $css = (string) file_get_contents(public_path('css/berkah-experience.css'));

        $this->assertStringNotContainsString('bk-total-pop', $css);
        $this->assertStringNotContainsString('[data-cart-total].is-updated', $css);
        // Kelas efek acak hanya menjaga lebar digit, tidak mengubah ukuran.
        $this->assertStringContainsString('.is-scrambling {', $css);
    }

    public function test_angka_keranjang_diumumkan_ke_pembaca_layar(): void
    {
        $cart = (string) file_get_contents(resource_path('views/catalog/cart.blade.php'));

        $this->assertStringContainsString('data-cart-total aria-live="polite" aria-atomic="true"', $cart);
        $this->assertStringContainsString('data-cart-total-count aria-live="polite"', $cart);
    }
}
