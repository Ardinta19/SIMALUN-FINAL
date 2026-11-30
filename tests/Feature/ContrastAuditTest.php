<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Audit kontras menyeluruh: setiap token yang dipakai sebagai warna teks
 * harus lolos 4,5:1 di tema tempat ia dipakai.
 *
 * Kenapa tes ini ada: dasbor admin sempat menampilkan nomor pesanan dengan
 * warna garis batas (`--adm-line`) — 1,5:1 di atas kartu gelap. Warna garis
 * dan warna tinta sama-sama "token", jadi tidak ada yang menangkapnya sampai
 * layar dilihat. Tes ini menutup celah itu dengan membaca token + pemakaiannya
 * langsung dari CSS, bukan dari daftar yang ditulis tangan.
 *
 * Batas yang dipakai (WCAG 2.2 AA):
 *   4,5:1 teks normal, 3:1 teks besar/ikon/garis kendali.
 */
class ContrastAuditTest extends TestCase
{
    /** Berkas yang memuat token dan pemakaiannya. */
    private const BERKAS = [
        'berkah-theme.css',
        'berkah-admin.css',
        'berkah-experience.css',
        'berkah-ui-kit.css',
        'berkah-controls.css',
    ];

    /** Token yang memang dipakai di atas warna isi (putih di atas wine). */
    private const DI_ATAS_ISI = [
        '--bk-page-nav-on',
        '--bk-on-wine',
        '--fc-on-accent',
    ];

    private function berkas(string $nama): string
    {
        return (string) File::get(public_path('css/'.$nama));
    }

    /** Isi blok `selektor { ... }` pertama yang cocok, dengan pencocokan kurawal. */
    private function blok(string $css, string $pola): ?string
    {
        if (! preg_match($pola, $css, $cocok, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $awal = strpos($css, '{', $cocok[0][1]);
        $dalam = 0;

        for ($i = $awal, $n = strlen($css); $i < $n; $i++) {
            if ($css[$i] === '{') {
                $dalam++;
            } elseif ($css[$i] === '}' && --$dalam === 0) {
                return substr($css, $awal + 1, $i - $awal - 1);
            }
        }

        return null;
    }

    /** @return array<string, string> */
    private function token(string $blok): array
    {
        preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;]+);/i', $blok, $cocok, PREG_SET_ORDER);

        $hasil = [];

        foreach ($cocok as [$utuh, $nama, $nilai]) {
            $hasil[$nama] = trim($nilai);
        }

        return $hasil;
    }

    /** @return array<string, string> token terang */
    private function tokenTerang(): array
    {
        $semua = [];

        foreach (self::BERKAS as $berkas) {
            $css = $this->berkas($berkas);

            foreach ([':root'] as $pola) {
                $blok = $this->blok($css, '/'.$pola.'\s*\{/');

                if ($blok) {
                    $semua += $this->token($blok);
                }
            }
        }

        return $semua;
    }

    /** @return array<string, string> token gelap */
    private function tokenGelap(): array
    {
        $semua = [];

        foreach (self::BERKAS as $berkas) {
            $css = $this->berkas($berkas);
            $offset = 0;

            while (($blok = $this->blok(substr($css, $offset), '/html\[data-theme="dark"\][^{]*\{/')) !== null) {
                $semua += $this->token($blok);

                $posisi = strpos(substr($css, $offset), $blok);

                if ($posisi === false) {
                    break;
                }

                $offset += $posisi + strlen($blok);
                break;
            }
        }

        return $semua;
    }

    /** Token yang dipakai sebagai `color:` di berkas mana pun. */
    private function tinta(): array
    {
        $dipakai = [];

        foreach (self::BERKAS as $berkas) {
            $css = preg_replace('!/\*.*?\*/!s', '', $this->berkas($berkas));

            preg_match_all('/\{([^{}]*)\}/', $css, $blok);

            foreach ($blok[1] as $isi) {
                preg_match_all('/(?<![-a-z])color:\s*([^;}]+)/', $isi, $deklarasi);

                foreach ($deklarasi[1] as $nilai) {
                    preg_match_all('/(--[a-z0-9-]+)/', $nilai, $nama);

                    foreach ($nama[1] as $token) {
                        $dipakai[$token] = true;
                    }
                }
            }
        }

        return array_keys($dipakai);
    }

    private function luminansi(string $hex): float
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        $kanal = [];

        foreach ([0, 2, 4] as $i) {
            $x = hexdec(substr($hex, $i, 2)) / 255;
            $kanal[] = $x <= 0.03928 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $kanal[0] + 0.7152 * $kanal[1] + 0.0722 * $kanal[2];
    }

    private function kontras(string $a, string $b): float
    {
        $la = $this->luminansi($a);
        $lb = $this->luminansi($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    public function test_setiap_token_tinta_lolos_4_5_di_tema_terang(): void
    {
        $token = $this->tokenTerang();
        $permukaan = array_values(array_filter([
            $token['--theme-bg'] ?? null,
            $token['--theme-surface'] ?? null,
            $token['--theme-surface-2'] ?? null,
            $token['--adm-cream'] ?? null,
            $token['--adm-surface'] ?? null,
            $token['--adm-surface-2'] ?? null,
            $token['--adm-surface-3'] ?? null,
            $token['--fc-cream'] ?? null,
        ], fn ($v) => is_string($v) && str_starts_with($v, '#')));

        $this->assertNotEmpty($permukaan, 'Permukaan tema terang tidak ditemukan.');
        $this->assertGreaterThanOrEqual(5, count($permukaan), 'Permukaan tema terang kurang lengkap.');
        $this->assertGreaterThanOrEqual(20, count($this->tinta()), 'Token tinta tidak terbaca dari CSS.');

        $gagal = [];

        foreach ($this->tinta() as $nama) {
            $nilai = $token[$nama] ?? null;

            if (! $nilai || ! str_starts_with($nilai, '#') || in_array($nama, self::DI_ATAS_ISI, true)) {
                continue;
            }

            $terbaik = max(array_map(fn ($p) => $this->kontras($nilai, $p), $permukaan));

            if ($terbaik < 4.5) {
                $gagal[] = sprintf('%s (%s) %.2f:1', $nama, $nilai, $terbaik);
            }
        }

        $this->assertSame([], $gagal, 'Token tinta gagal kontras di tema terang: '.implode(', ', $gagal));
    }

    public function test_setiap_token_tinta_lolos_4_5_di_tema_gelap(): void
    {
        $token = $this->tokenGelap();
        $permukaan = array_values(array_filter([
            $token['--theme-bg'] ?? null,
            $token['--theme-surface'] ?? null,
            $token['--theme-surface-2'] ?? null,
            $token['--theme-card'] ?? null,
            $token['--adm-cream'] ?? null,
            $token['--adm-surface'] ?? null,
            $token['--adm-surface-2'] ?? null,
            $token['--adm-surface-3'] ?? null,
        ], fn ($v) => is_string($v) && str_starts_with($v, '#')));

        $this->assertNotEmpty($permukaan, 'Permukaan tema gelap tidak ditemukan.');
        $this->assertGreaterThanOrEqual(6, count($permukaan), 'Permukaan tema gelap kurang lengkap.');

        $gagal = [];

        foreach ($this->tinta() as $nama) {
            $nilai = $token[$nama] ?? null;

            if (! $nilai || ! str_starts_with($nilai, '#') || in_array($nama, self::DI_ATAS_ISI, true)) {
                continue;
            }

            $terbaik = max(array_map(fn ($p) => $this->kontras($nilai, $p), $permukaan));

            if ($terbaik < 4.5) {
                $gagal[] = sprintf('%s (%s) %.2f:1', $nama, $nilai, $terbaik);
            }
        }

        $this->assertSame([], $gagal, 'Token tinta gagal kontras di tema gelap: '.implode(', ', $gagal));
    }

    /** Garis batas dan tint bukan tinta: jangan pernah dipakai sebagai `color:`. */
    public function test_garis_dan_tint_tidak_dipakai_sebagai_warna_teks(): void
    {
        $terlarang = [
            '--adm-line', '--adm-line-strong',
            '--theme-line', '--theme-line-soft',
            '--theme-surface', '--theme-surface-2', '--theme-surface-3',
            '--adm-surface', '--adm-surface-2', '--adm-surface-3',
        ];

        $pelanggaran = [];

        foreach (self::BERKAS as $berkas) {
            $css = preg_replace('!/\*.*?\*/!s', '', $this->berkas($berkas));
            preg_match_all('/([^{}]*)\{([^{}]*)\}/s', $css, $aturan, PREG_SET_ORDER);

            foreach ($aturan as [$utuh, $selector, $isi]) {
                preg_match_all('/(?<![-a-z])color:\s*([^;}]+)/', $isi, $deklarasi);

                foreach ($deklarasi[1] as $nilai) {
                    foreach ($terlarang as $token) {
                        if (str_contains($nilai, 'var('.$token)) {
                            $pelanggaran[] = basename($berkas).' → '.trim(preg_replace('/\s+/', ' ', $selector)).' = '.trim($nilai);
                        }
                    }
                }
            }
        }

        $this->assertSame([], $pelanggaran, "Garis/tint dipakai sebagai warna teks:\n".implode("\n", $pelanggaran));
    }

    /** Info penting dasbor admin memakai tinta yang jelas, bukan yang tersamar. */
    public function test_informasi_penting_dasbor_memakai_tinta_jelas(): void
    {
        $css = preg_replace('/\s+/', ' ', preg_replace('!/\*.*?\*/!s', '', $this->berkas('berkah-admin.css')));

        // Batas konfirmasi: fakta paling menentukan di kartu "Perlu tindakanmu".
        $this->assertMatchesRegularExpression(
            '/\.adm-attention__text small \{ color: var\(--adm-ink-2\);/',
            $css,
            'Catatan tenggat harus memakai --adm-ink-2.'
        );

        // Nomor pesanan: penanda, bukan petunjuk samar.
        $this->assertMatchesRegularExpression('/\.adm-ref \{[^}]*color: var\(--adm-ink-2\);/', $css);

        $dasbor = (string) File::get(resource_path('views/roles/admin/dashboard.blade.php'));

        $this->assertStringContainsString('class="adm-ref adm-block"', $dasbor);
        // Nomor panjang (UUID) dipotong; 36 karakter tidak terbaca sekilas.
        $this->assertStringContainsString("Str::limit(\$refPenuh, 16, '…')", $dasbor);
        // Nomor penuh tetap tersedia untuk pembaca layar dan kursor.
        $this->assertStringContainsString('title="{{ $refPenuh }}"', $dasbor);
    }

    /** Mode kontras paksa: token dipetakan ke kata kunci sistem. */
    public function test_kontras_paksa_memetakan_token_ke_warna_sistem(): void
    {
        $css = preg_replace('/\s+/', ' ', preg_replace('!/\*.*?\*/!s', '', $this->berkas('berkah-admin.css')));

        $this->assertMatchesRegularExpression('/@media \(forced-colors: active\) \{ \.adm-app \{/', $css);
        $this->assertStringContainsString('--adm-ink: CanvasText;', $css);
        $this->assertStringContainsString('--adm-ink-3: GrayText;', $css);
        $this->assertStringContainsString('--adm-line: ButtonBorder;', $css);
        $this->assertStringContainsString('--adm-link: LinkText;', $css);
        $this->assertStringContainsString('background: ButtonFace;', $css);
        $this->assertStringContainsString('color: ButtonText;', $css);
        // Jangan matikan pewarnaan sistem hanya demi tampilan.
        $this->assertStringNotContainsString('forced-color-adjust: none', $css);
    }
}
