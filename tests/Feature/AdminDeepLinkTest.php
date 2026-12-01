<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Tautan tugas di daftar pesanan menunjuk bagian tertentu di halaman detail
 * (`#pembayaran-12`, `#ongkos-12`, `#desain-12`, `#riwayat-12`, `#unit-12`).
 * Empat yang pertama adalah `<details>` yang tertutup, dan topbar admin
 * lengket — tanpa dua hal yang dijaga di sini, admin mendarat di kartu yang
 * tampak kosong dan bagiannya tertutup di bawah topbar:
 *
 *  1. `berkah-admin.js` membuka `<details>` yang dituju (beserta induknya) dan
 *     merapikan posisi gulir setelah bagian itu benar-benar terbuka;
 *  2. `berkah-admin.css` memberi `scroll-margin-top` pada semua sasaran itu.
 */
class AdminDeepLinkTest extends TestCase
{
    private function skrip(): string
    {
        return (string) File::get(public_path('js/berkah-admin.js'));
    }

    private function css(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    public function test_skrip_membuka_bagian_yang_dituju(): void
    {
        $js = $this->skrip();

        $this->assertStringContainsString('function hashTarget()', $js);
        $this->assertStringContainsString("if (target.tagName === 'DETAILS') target.open = true;", $js);
        // Induk yang juga <details> ikut dibuka, karena bagian bersarang.
        $this->assertStringContainsString("if (induk.tagName === 'DETAILS') induk.open = true;", $js);
        // Dipanggil saat halaman dimuat, saat hash berubah, dan saat tautan yang
        // sama diketuk ulang (hash-nya tidak berubah sehingga tidak ada event).
        $this->assertStringContainsString('hashTarget();', $js);
        $this->assertStringContainsString("on(window, 'hashchange', hashTarget);", $js);
        $this->assertStringContainsString("link.hash === window.location.hash", $js);

        // Gerak gulir tetap menghormati preferensi pengguna.
        $this->assertStringContainsString("behavior: reduced ? 'auto' : 'smooth'", $js);
    }

    public function test_semua_sasaran_lompat_punya_jarak_topbar(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression(
            '/\.adm-app :is\(#main-content,\s*\[id\^="unit-"\],\s*\[id\^="ongkos-"\],\s*\[id\^="pembayaran-"\],\s*\[id\^="desain-"\],\s*\[id\^="riwayat-"\]/s',
            $css
        );
        $this->assertStringContainsString('scroll-margin-top:', $css);
    }

    public function test_tautan_tugas_dan_id_bagian_bertemu(): void
    {
        $daftar = (string) File::get(resource_path('views/rental/admin.blade.php'));
        $detail = (string) File::get(resource_path('views/rental/admin-detail.blade.php'));

        // Daftar pesanan membuat tautan …
        foreach (["'pembayaran-'.\$unit->id", "'ongkos-'.\$unit->id", "'desain-'.\$unit->id", "'riwayat-'.\$unit->id", "'unit-'.\$unit->id"] as $anchor) {
            $this->assertStringContainsString($anchor, $daftar, 'Tautan tugas hilang: '.$anchor);
        }

        // … dan halaman detail memakai id yang sama.
        foreach (['ongkos', 'riwayat', 'pembayaran', 'desain'] as $bagian) {
            $this->assertStringContainsString('id="'.$bagian.'-{{ $unit->id }}"', $detail, 'Bagian tanpa id: '.$bagian);
        }
        $this->assertStringContainsString('id="unit-{{ $unit->id }}"', $detail);
    }

    public function test_total_tagihan_tampil_sebagai_bidang_sendiri(): void
    {
        $css = $this->css();
        $detail = (string) File::get(resource_path('views/rental/admin-detail.blade.php'));

        $this->assertStringContainsString('<p class="adm-total adm-mt-3"><strong>Total tagihan:</strong>', $detail);
        $this->assertStringContainsString('class="adm-total__note"', $detail);

        $this->assertMatchesRegularExpression('/\.adm-total \{[^}]*font-variant-numeric: tabular-nums;/s', $css);
        $this->assertMatchesRegularExpression('/\.adm-total \{[^}]*border-left: 3px solid var\(--adm-wine\);/s', $css);

        // Kata-katanya tidak berubah saat tampilannya dirapikan.
        $this->assertStringContainsString('potongan voucher Rp', $detail);
        $this->assertStringContainsString('Menunggu persetujuan ongkos', $detail);
    }
}
