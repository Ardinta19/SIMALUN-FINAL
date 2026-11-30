<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Perapian panel admin: satu skala, satu cara masuk kartu, satu ukuran sentuh.
 *
 * Tiga hal yang dulu berbeda diam-diam:
 *
 *  * radius kontrol ditulis sebagai angka lepas (8/10/12/14/18/24 px) padahal
 *    token `--adm-r-*` sudah ada — dua piksel selisihnya tidak terlihat
 *    satu per satu, tetapi membuat tombol dan kolom isian tidak pernah benar
 *    benar sebangun;
 *  * satu-satunya jalan masuk kartu pesanan adalah tombol kecil di kanan
 *    bawah, sementara nama pelanggan di judul — sasaran paling besar — mati;
 *  * tombol aksi baris 38 px dan chip saran 32 px hanya nyaman untuk kursor.
 */
class AdminPolishTest extends TestCase
{
    private function css(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    public function test_radius_admin_hanya_dari_skala_atau_bulat(): void
    {
        $css = preg_replace('!/\*.*?\*/!s', '', $this->css());

        preg_match_all('/border-radius:\s*([^;}]+)/', $css, $cocok);

        $asing = [];

        foreach ($cocok[1] as $nilai) {
            $nilai = trim($nilai);

            // Token skala, pil, lingkaran, atau sudut kendali kecil yang
            // sengaja menempel pada kotak centang / cincin fokus.
            if (str_starts_with($nilai, 'var(--adm-r')
                || in_array($nilai, ['4px', '6px', '99px', '999px', '50%', 'inherit', '0'], true)) {
                continue;
            }

            // Bentuk asimetris (mis. tab yang menempel pada panel) memang
            // tidak bisa diambil dari satu token; nilainya tetap kecil.
            if (preg_match('/^[0-9]+px\s+[0-9]+px\s+[0-9]+px\s+[0-9]+px$/', $nilai)) {
                continue;
            }

            $asing[] = $nilai;
        }

        $this->assertSame([], $asing, 'Radius di luar skala: '.implode(', ', $asing));
    }

    public function test_kontrol_bersama_memakai_radius_skala_admin(): void
    {
        $this->assertStringContainsString('--fc-radius: var(--adm-r-md);', $this->css(),
            'Kontrol bersama (kalender, lembar pilihan) harus 14 px seperti tombol admin.');
    }

    public function test_judul_kartu_pesanan_menjadi_pintu_masuk(): void
    {
        $view = (string) File::get(resource_path('views/rental/admin.blade.php'));

        $this->assertMatchesRegularExpression(
            '/<h2 id="adm-order-\{\{ \$order->id \}\}"><a class="adm-card__link" href="\{\{ route\(\'admin\.rental\.orders\.show\', \$order\) \}\}">/',
            $view,
            'Nama pelanggan di judul kartu harus menaut ke detail pesanan.'
        );

        // Seluruh kartu sengaja TIDAK dijadikan tautan teregang: chip tugas di
        // dalamnya punya alamat sendiri dan akan tertutup lapisan itu.
        $css = $this->css();
        $this->assertStringNotContainsString('.adm-card__link::after', $css,
            'Jangan menutup kartu dengan tautan teregang.');
        $this->assertStringContainsString('adm-tasklist', $view,
            'Chip tugas harus tetap ada di dalam kartu.');
    }

    public function test_kendali_kecil_cukup_besar_di_perangkat_sentuh(): void
    {
        $css = preg_replace('/\s+/', ' ', $this->css());

        $this->assertStringContainsString('@media (pointer: coarse) {', $css);
        $this->assertMatchesRegularExpression(
            '/@media \(pointer: coarse\) \{ \.adm-app :is\(\.adm-btn--sm, \.adm-chip--link, \.adm-quietdays summary, \.adm-chart__segbtn, \.adm-suggest__item, \.adm-suggest__chip, \.adm-page-note summary, \.adm-faq summary\) \{ min-height: var\(--adm-touch\); \}/',
            $css,
            'Kendali kecil harus naik ke 44 px di perangkat sentuh.'
        );
    }

    public function test_aksen_gelap_admin_tidak_menyala(): void
    {
        $css = $this->css();

        preg_match('/html\[data-theme="dark"\]\s*\{(.*?)\n\}/s', $css, $blok);
        $this->assertNotEmpty($blok, 'Blok gelap admin tidak ditemukan.');

        foreach (['--adm-solid' => 72.0, '--adm-danger-solid' => 67.0] as $token => $maks) {
            preg_match('/'.preg_quote($token, '/').':\s*(#[0-9a-f]{6});/', $blok[1], $cocok);
            $this->assertNotEmpty($cocok, $token.' tidak ditemukan di blok gelap.');

            [$r, $g, $b] = array_map(
                fn ($i) => hexdec(substr(ltrim($cocok[1], '#'), $i, 2)) / 255,
                [0, 2, 4]
            );
            $m = max($r, $g, $b);
            $n = min($r, $g, $b);
            $l = ($m + $n) / 2;
            $saturasi = $m === $n ? 0.0 : ($m - $n) / (1 - abs(2 * $l - 1)) * 100;

            $this->assertLessThanOrEqual($maks, $saturasi, $token.' terlalu menyala di latar gelap.');
        }
    }

    public function test_semua_judul_admin_dipenggal_seimbang(): void
    {
        $this->assertStringContainsString('text-wrap: balance', $this->css());
    }

    public function test_warna_keadaan_admin_memakai_token_bukan_heksa_terang(): void
    {
        // Warna heksa tidak ikut berubah saat tema gelap: chip berlatar krem
        // akan tetap krem di atas kartu hitam (menyala), dan tinta wine pekat
        // di atas kartu gelap nyaris hilang. Semua warna keadaan harus token.
        $css = preg_replace('!/\*.*?\*/!s', '', $this->css());

        $selector = '\.adm-state|\.adm-chip--stage|\.bk-items__count|\.bk-items__num|'
            .'\.adm-tasklist__item|\.adm-stages__item|\.bk-status-chip|'
            .'\.bk-disclosure|\.adm-danger__note|\.adm-danger__body|\.adm-unitline__meta';

        preg_match_all('/([^{}]*)\{([^{}]*)\}/s', $css, $aturan, PREG_SET_ORDER);

        $pelanggaran = [];

        foreach ($aturan as [$utuh, $sel, $isi]) {
            if (! preg_match('/'.$selector.'/', $sel)) {
                continue;
            }

            if (preg_match('/#[0-9a-fA-F]{3,8}\b/', $isi)) {
                $pelanggaran[] = trim(preg_replace('/\s+/', ' ', $sel));
            }
        }

        $this->assertSame([], $pelanggaran, 'Warna heksa di aturan keadaan: '.implode(' | ', $pelanggaran));
    }

    public function test_teks_di_atas_keadaan_admin_tetap_terbaca(): void
    {
        // Pasangan token yang dipakai chip keadaan, diuji di dua tema.
        $pasangan = [
            ['#0b7a55', '#e4f4ec', 'selesai (terang)'],
            ['#b3261e', '#fdecea', 'batal (terang)'],
            ['#9a6009', '#fdf1dc', 'perlu tindakan (terang)'],
            ['#26608f', '#e7f0f8', 'jalan (terang)'],
            ['#85092d', '#f7e7ec', 'wine (terang)'],
            ['#62d3a8', '#1c332a', 'selesai (gelap)'],
            ['#ff9a92', '#3a1f1f', 'batal (gelap)'],
            ['#f0c274', '#362a17', 'perlu tindakan (gelap)'],
            ['#9dc6ea', '#1c2a36', 'jalan (gelap)'],
            ['#e9a7b8', '#33222a', 'wine (gelap)'],
        ];

        foreach ($pasangan as [$tinta, $latar, $nama]) {
            $this->assertGreaterThanOrEqual(4.5, $this->kontras($tinta, $latar), $nama);
        }
    }

    private function luminansi(string $hex): float
    {
        $hex = ltrim($hex, '#');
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

    public function test_ukuran_teks_admin_hanya_dari_skala(): void
    {
        // Sebelum putaran 57 ada 9 nilai .75rem, 3 nilai .82rem, dan beberapa
        // angka lepas lain di samping token skala yang sudah ada. Selisih satu
        // piksel tidak terlihat satu per satu, tetapi membuat label dan judul
        // tidak pernah benar-benar sebaris.
        $css = preg_replace('!/\*.*?\*/!s', '', $this->css());

        preg_match_all('/font-size:\s*([^;}]+)/', $css, $cocok);

        $asing = [];

        foreach ($cocok[1] as $nilai) {
            $nilai = trim($nilai);

            // Token skala, nol, atau ukuran relatif terhadap induk.
            if (str_starts_with($nilai, 'var(--adm-fs-')
                || in_array($nilai, ['0', '1rem'], true)
                || str_ends_with($nilai, 'em')) {
                continue;
            }

            // Judul memakai clamp(); nilainya sudah diuji batas bawahnya 12 px.
            if (str_starts_with($nilai, 'clamp(') || str_starts_with($nilai, 'max(')) {
                continue;
            }

            $asing[] = $nilai;
        }

        $this->assertSame([], $asing, 'Ukuran teks di luar skala: '.implode(', ', $asing));
    }

    public function test_geser_menutup_sidebar_di_ponsel(): void
    {
        $js = (string) File::get(public_path('js/berkah-admin.js'));

        $this->assertStringContainsString("on(sidebar, 'pointerdown'", $js);
        $this->assertStringContainsString("on(sidebar, 'pointermove'", $js);
        $this->assertStringContainsString("on(sidebar, 'pointerup', akhiriGeser)", $js);

        // Hanya gerakan mendatar; gulir vertikal di dalam menu tidak diambil.
        $this->assertStringContainsString('Math.abs(dx) < Math.abs(dy) * 1.2', $js);
        $this->assertStringContainsString('-lebar * 0.35', $js);
        // Sidebar tetap statis di layar lebar.
        $this->assertStringContainsString('window.innerWidth > 700', $js);
        // Pengguna yang meminta gerak dikurangi tidak digeser-geser.
        $this->assertStringContainsString('if (!reduced) {', $js);
    }

    public function test_dasbor_tidak_menampilkan_angka_yang_menggantung(): void
    {
        $dasbor = (string) File::get(resource_path('views/roles/admin/dashboard.blade.php'));
        $css = preg_replace('/\s+/', ' ', preg_replace('!/\*.*?\*/!s', '', $this->css()));

        // `display: grid` pada .adm-attention__text memecah teks inline jadi dua
        // baris: angka "1" sendirian di atas, kalimatnya di bawah.
        $this->assertStringContainsString('<span class="adm-attention__line">', $dasbor);
        $this->assertStringContainsString('.adm-attention__line { display: block; }', $css);
    }

    public function test_dasbor_tidak_menampilkan_baris_berangka_nol(): void
    {
        $dasbor = (string) File::get(resource_path('views/roles/admin/dashboard.blade.php'));

        // Tiga baris "0 unit" dulu selalu tampil; sekarang disaring dan diganti
        // satu kalimat tenang.
        $this->assertStringContainsString("fn (array \$baris) => \$baris['count'] > 0", $dasbor);
        $this->assertStringContainsString('Tidak ada unit yang menunggu persetujuan pelanggan saat ini.', $dasbor);
        $this->assertStringContainsString('@forelse($menungguPelanggan as $baris)', $dasbor);
    }

    /**
     * Antrean toleransi pembayaran tetap disebut walau jumlahnya nol.
     *
     * Baris berangka nol memang tidak dipajang, tetapi antrean ini punya batas
     * waktu (H+1 pukul 12.00 WIB): admin perlu tahu bahwa antreannya kosong,
     * bukan lupa diperiksa. Kalimatnya hanya muncul bila kartu tidak sedang
     * memakai kalimat kosong, supaya tidak ada dua kalimat "tidak ada".
     */
    public function test_antrean_toleransi_pembayaran_tetap_disebut_saat_nol(): void
    {
        $dasbor = (string) File::get(resource_path('views/roles/admin/dashboard.blade.php'));

        $this->assertStringContainsString('Tidak ada unit dalam toleransi pembayaran saat ini.', $dasbor);
        $this->assertStringContainsString(
            "(int) \$rentalWaitingGrace === 0 && \$menungguPelanggan !== []",
            $dasbor,
            'Kalimat cadangan hanya boleh muncul saat kartu berisi baris lain.'
        );

        // Aturan baris antrean tinggal di berkas dasbor, bukan berkah-admin.css.
        $css = preg_replace('/\s+/', ' ', preg_replace('!/\*.*?\*/!s', '', (string) File::get(public_path('css/berkah-dashboard.css'))));
        $this->assertStringContainsString('.dash-queue__idle {', $css);
        $this->assertStringContainsString('.dash-queue__idle::before {', $css);
    }
}
