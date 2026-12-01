<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Panel admin: gulir yang jujur, kartu lipat yang tidak menganga, dan
 * sidebar kaca yang tetap terbaca.
 *
 * Tiga keluhan pengguna yang dijaga di sini:
 *
 *  1. Gulir terasa seret/bergetar dan kadang tidak bergerak. Sebabnya dua
 *     mesin gulir di satu halaman: Lenis (dari `_form_controls`) menghalusi
 *     roda mouse sementara sidebar `position: fixed` punya gulir sendiri, dan
 *     `overscroll-behavior: contain` menahan gulir begitu menu sampai di ujung.
 *  2. "Tambah papan" tampil sebagai kotak kosong setinggi kartu kategori.
 *     Sebabnya `<details>` tertutup ditarik `align-items: stretch` milik grid.
 *  3. Sidebar berkilau tidak boleh mengorbankan kontras, menelan klik, atau
 *     membuat gulir tersendat (`backdrop-filter` di area yang selalu terlihat).
 */
class AdminSidebarGlassTest extends TestCase
{
    private function css(): string
    {
        return (string) file_get_contents(public_path('css/berkah-admin.css'));
    }

    private function layout(): string
    {
        return (string) file_get_contents(resource_path('views/layouts/admin.blade.php'));
    }

    private function js(): string
    {
        return (string) file_get_contents(public_path('js/berkah-admin.js'));
    }

    // ── 1. Gulir ──────────────────────────────────────────────────────────

    public function test_panel_admin_memakai_gulir_asli_bukan_lenis(): void
    {
        $layout = $this->layout();

        $this->assertStringContainsString('<html lang="id" data-bk-no-smooth>', $layout);
        $this->assertStringContainsString('gulir asli peramban', $layout);

        // Lapisan gerak memang membaca penanda itu.
        $motion = (string) file_get_contents(public_path('js/berkah-motion.js'));
        $this->assertStringContainsString("hasAttribute('data-bk-no-smooth')", $motion);
    }

    public function test_gulir_sidebar_tidak_menahan_roda_mouse(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression(
            '/\.adm-sidebar\s*\{[^}]*overscroll-behavior:\s*auto;/s',
            $css,
            'Sidebar harus meneruskan gulir ke halaman, bukan menahannya.'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/\.adm-sidebar\s*\{[^}]*overscroll-behavior:\s*contain;/s',
            $css
        );
    }

    public function test_kunci_gulir_yang_tertinggal_dibersihkan(): void
    {
        $js = $this->js();

        $this->assertStringContainsString('function pulihkanGulir()', $js);
        $this->assertStringContainsString("body.classList.remove('fc-scroll-lock')", $js);
        $this->assertStringContainsString("body.classList.remove('adm-layer-open')", $js);

        // Hanya dibersihkan bila memang tidak ada lapisan yang terbuka.
        $this->assertStringContainsString('.fc-layer, .bk-dialog[open]', $js);
        $this->assertStringContainsString('if (lapisanTerbuka) return;', $js);

        // Dipanggil saat halaman dipulihkan dan saat tab kembali terlihat.
        $this->assertStringContainsString("on(window, 'pageshow', pulihkanGulir);", $js);
        $this->assertStringContainsString("if (!document.hidden) pulihkanGulir();", $js);
    }

    // ── 2. Kartu lipat ────────────────────────────────────────────────────

    public function test_kartu_lipat_tidak_ditarik_setinggi_kolom_tetangga(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression(
            '/\.adm-grid--split\s*\{[^}]*align-items:\s*start;/s',
            $css,
            'Grid dua kolom tidak boleh meregangkan kartu lipat.'
        );
        $this->assertMatchesRegularExpression(
            '/\.adm-grid\s*>\s*details\.adm-card\s*\{[^}]*align-self:\s*start;/s',
            $css
        );
    }

    // ── 3. Kaca ───────────────────────────────────────────────────────────

    public function test_sidebar_tetap_punya_dua_lapis_kilau(): void
    {
        $css = $this->css();

        $this->assertStringContainsString('@keyframes adm-glass-aura', $css);
        $this->assertMatchesRegularExpression('/\.adm-sidebar::before\s*\{[^}]*pointer-events:\s*none;/s', $css);
        $this->assertMatchesRegularExpression('/\.adm-sidebar::after\s*\{[^}]*pointer-events:\s*none;/s', $css);
        $this->assertStringContainsString('isolation: isolate', $css);

        // Isi tetap di atas lapisan dekoratif.
        $this->assertMatchesRegularExpression('/\.adm-sidebar\s*>\s*\*\s*\{[^}]*z-index:\s*1;/s', $css);
    }

    /**
     * Putaran 53 — panel terasa "24 fps".
     *
     * `backdrop-filter` pada bilah sisi, kepala lengket, topbar, dan navigasi
     * bawah memaksa peramban membaca ulang latar di belakangnya setiap bingkai.
     * Ditambah aura ber-`filter: blur()` yang beranimasi tanpa henti, hasilnya
     * gulir tersendat di laptop kelas menengah. Efek kaca dipindahkan ke gradien
     * opak — rupanya sama, biayanya jauh lebih murah.
     */
    public function test_permukaan_yang_selalu_terlihat_tidak_memakai_kaca(): void
    {
        $css = $this->css();

        foreach (['.adm-sidebar', '.adm-sidebar__head', '.adm-topbar'] as $selektor) {
            $this->assertMatchesRegularExpression(
                '/'.preg_quote($selektor, '/').'\s*\{[^}]*backdrop-filter:\s*none;/s',
                $css,
                $selektor.' masih memakai backdrop-filter — ini sumber gulir tersendat.'
            );
        }

        // Aura tidak boleh memakai `filter: blur()` sama sekali.
        $this->assertDoesNotMatchRegularExpression(
            '/\.adm-sidebar::before\s*\{[^}]*filter:\s*blur\(/s',
            $css,
            'Aura ber-blur yang beranimasi terus-menerus membebani tiap bingkai.'
        );

        // Blur 18 px yang dulu dipakai bilah sisi sudah tidak ada di mana pun.
        $this->assertStringNotContainsString('backdrop-filter: blur(18px)', $css);
    }

    public function test_reveal_tidak_memaksa_lapisan_komposit_per_elemen(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression(
            '/html\.adm-js \[data-adm-reveal\]\s*\{[^}]*\}/s',
            $css
        );

        preg_match('/html\.adm-js \[data-adm-reveal\]\s*\{([^}]*)\}/s', $css, $cocok);

        $this->assertStringNotContainsString(
            'will-change:',
            $cocok[1] ?? '',
            'will-change pada semua elemen reveal menambah puluhan lapisan komposit.'
        );
    }

    public function test_ada_jalan_keluar_saat_backdrop_filter_tidak_didukung(): void
    {
        $css = $this->css();

        $this->assertStringContainsString('@supports not ((backdrop-filter: blur(2px)) or (-webkit-backdrop-filter: blur(2px)))', $css);
        // Preferensi transparansi dikurangi: panel kembali pekat.
        $this->assertStringContainsString('@media (prefers-reduced-transparency: reduce)', $css);
        $this->assertStringContainsString('#6d0a25 0%, var(--adm-wine-deep) 58%, #33010f 100%', $css);
    }

    public function test_kepala_dan_kaki_sidebar_lengket(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression('/\.adm-sidebar__head\s*\{[^}]*position:\s*sticky;/s', $css);
        $this->assertMatchesRegularExpression('/\.adm-user\s*\{[^}]*position:\s*sticky;/s', $css);

        // Di rel ikon tablet keduanya kembali statis dan tanpa margin negatif.
        $this->assertMatchesRegularExpression('/\.adm-sidebar__head\s*\{\s*position:\s*static;/s', $css);
        $this->assertMatchesRegularExpression('/\.adm-user\s*\{\s*position:\s*static;/s', $css);
    }

    public function test_gerak_minimal_mematikan_aura_kaca(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression(
            '/@media \(prefers-reduced-motion: reduce\)\s*\{\s*\.adm-sidebar::before\s*\{\s*animation:\s*none;/s',
            $css
        );
    }

    // ── 4. Kontras ────────────────────────────────────────────────────────

    /**
     * Teks di atas kaca harus tetap lolos WCAG AA (4,5:1 untuk teks kecil).
     *
     * Kasus terburuk adalah kaca paling terang: lapisan wine 88% di atas
     * halaman krem terang. Bila nilai itu lolos, bagian kaca yang lebih gelap
     * otomatis lebih baik.
     */
    public function test_kontras_teks_di_atas_kaca_cukup(): void
    {
        $css = $this->css();

        // Putaran 53: bilah sisi memakai gradien opak (tanpa kaca), jadi warna
        // tergelap-tetangnya yang diuji adalah titik terang pertama #7e0a2b.
        $this->assertStringContainsString('linear-gradient(168deg, #7e0a2b 0%, #54051f 58%, #300211 100%)', $css, 'Latar bilah sisi berubah.');
        $this->assertStringContainsString('rgba(255, 255, 255, .8);', $css, 'Label kelompok nav berubah.');

        $kaca = [126, 10, 43];

        // Teks utama putih.
        $this->assertGreaterThanOrEqual(4.5, $this->kontras([255, 255, 255], $kaca), 'Teks utama sidebar kurang kontras.');

        // Label kelompok & teks sekunder memakai putih 80%.
        $label = $this->campur([255, 255, 255], 0.8, $kaca);
        $this->assertGreaterThanOrEqual(4.5, $this->kontras($label, $kaca), 'Label kelompok sidebar kurang kontras.');

        // Butir nav yang tidak aktif: putih 88%.
        $idle = $this->campur([255, 255, 255], 0.88, $kaca);
        $this->assertGreaterThanOrEqual(4.5, $this->kontras($idle, $kaca), 'Butir nav idle kurang kontras.');
    }

    /** @param array{0:int,1:int,2:int} $atas @param array{0:int,1:int,2:int} $bawah @return array{0:int,1:int,2:int} */
    private function campur(array $atas, float $alpha, array $bawah): array
    {
        return [
            (int) round($atas[0] * $alpha + $bawah[0] * (1 - $alpha)),
            (int) round($atas[1] * $alpha + $bawah[1] * (1 - $alpha)),
            (int) round($atas[2] * $alpha + $bawah[2] * (1 - $alpha)),
        ];
    }

    /** @param array{0:int,1:int,2:int} $a @param array{0:int,1:int,2:int} $b */
    private function kontras(array $a, array $b): float
    {
        $la = $this->luminansi($a);
        $lb = $this->luminansi($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** @param array{0:int,1:int,2:int} $rgb */
    private function luminansi(array $rgb): float
    {
        $kanal = array_map(function (int $nilai): float {
            $c = $nilai / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $kanal[0] + 0.7152 * $kanal[1] + 0.0722 * $kanal[2];
    }
}
