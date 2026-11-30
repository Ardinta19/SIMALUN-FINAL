<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Dasbor admin: tata letak padat dan interaktif (putaran 59).
 *
 * Latar belakang: pengendali sudah mengirim 30 hari arus kas, antrean dua arah,
 * dan angka hari ini, tetapi halaman menyusunnya sebagai tujuh kartu besar
 * bertumpuk — satu kartu untuk satu angka. Tes ini menjaga bentuk barunya
 * supaya tidak kembali menjadi tumpukan:
 *
 *  - gaya khusus dasbor hidup di berkasnya sendiri dan hanya dimuat dasbor;
 *  - empat petak metrik adalah tautan, dan semuanya memakai data yang sudah
 *    dikirim pengendali (bukan kueri baru di dalam view);
 *  - antrean tugas bisa disaring tanpa popup, dengan status yang dibacakan;
 *  - CSS-nya memakai token admin, menghormati gerak dikurangi, dan tidak
 *    menyembunyikan isi saat JavaScript mati.
 *
 * Semua pemeriksaan membaca berkas, jadi berjalan tanpa basis data.
 */
class AdminDashboardLayoutTest extends TestCase
{
    private function dasbor(): string
    {
        return (string) File::get(resource_path('views/roles/admin/dashboard.blade.php'));
    }

    private function cssDasbor(): string
    {
        return (string) File::get(public_path('css/berkah-dashboard.css'));
    }

    public function test_gaya_dasbor_berkas_sendiri_dan_hanya_dimuat_dasbor(): void
    {
        $dasbor = $this->dasbor();

        $this->assertStringContainsString('css/berkah-dashboard.css', $dasbor);
        $this->assertStringContainsString("@push('head')", $dasbor);

        // Halaman admin lain tidak boleh ikut mengunduhnya.
        $this->assertStringNotContainsString(
            'berkah-dashboard.css',
            (string) File::get(public_path('css/berkah-admin.css')),
            'Berkas gaya dasbor tidak boleh dirujuk dari gaya bersama admin.'
        );

        $lain = [];
        foreach (File::allFiles(resource_path('views/roles/admin')) as $file) {
            if ($file->getFilename() === 'dashboard.blade.php') {
                continue;
            }
            if (str_contains((string) File::get($file->getPathname()), 'berkah-dashboard.css')) {
                $lain[] = $file->getFilename();
            }
        }

        $this->assertSame([], $lain, 'Hanya dasbor yang memuat gaya dasbor.');
    }

    public function test_petak_metrik_adalah_tautan_dan_tidak_menambah_kueri(): void
    {
        $dasbor = $this->dasbor();

        // Empat petak: masuk, keluar, selisih, stok — semuanya bisa dinekan.
        foreach (['dash-kpi--in', 'dash-kpi--out', 'dash-kpi--net', 'dash-kpi--stock'] as $kelas) {
            $this->assertStringContainsString($kelas, $dasbor, 'Petak metrik hilang: '.$kelas);
        }
        $this->assertSame(4, substr_count($dasbor, 'class="dash-kpi dash-kpi--'), 'Jumlah petak metrik harus empat.');
        // Kartu bisa diklik: keempat petak adalah tautan, bukan kotak mati.
        $this->assertSame(4, substr_count($dasbor, '<a class="dash-kpi '), 'Setiap petak metrik harus berupa tautan.');

        // Angka hari ini tetap memakai kait animasi yang sudah dikunci tes lain.
        $this->assertStringContainsString('data-adm-nilai="{{ (int) $pemasukanHari }}"', $dasbor);

        // View tidak boleh menambah kueri: semua angka turunan dihitung dari
        // data yang sudah dikirim pengendali.
        foreach (['DB::', '\\App\\Models\\', '->where(', '->sum('] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $dasbor, 'Dasbor menambah kueri di view: '.$terlarang);
        }

        // Ringkasan 30 hari memakai larik yang sama dengan grafik.
        $this->assertStringContainsString("array_column(\$arusBulanan, 'masuk')", $dasbor);
        $this->assertStringContainsString('dash-grid dash-grid--main', $dasbor);
    }

    public function test_antrean_tugas_bisa_disaring_tanpa_popup(): void
    {
        $dasbor = $this->dasbor();
        $js = (string) File::get(public_path('js/adm-dashboard.js'));

        // Tombol saring berupa chip asli, bukan div yang diberi peran.
        $this->assertStringContainsString('data-dash-chip=', $dasbor);
        $this->assertStringContainsString('aria-pressed="false"', $dasbor);
        $this->assertStringContainsString('role="status"', $dasbor);

        // Penyaring berjalan di klien: sembunyikan baris lain, bacakan status,
        // dan kembalikan semuanya dengan Escape.
        $this->assertStringContainsString("querySelectorAll('[data-dash-chip]')", $js);
        $this->assertStringContainsString("querySelectorAll('[data-dash-row]')", $js);
        $this->assertStringContainsString('li.hidden =', $js);
        $this->assertStringContainsString("event.key === 'Escape'", $js);
        $this->assertStringContainsString("setAttribute('aria-pressed'", $js);

        // Tanpa JavaScript, semua baris tetap dirender server.
        $this->assertStringContainsString('@forelse($menungguPelanggan as $baris)', $dasbor);
        $this->assertStringContainsString('Tidak ada unit yang menunggu persetujuan pelanggan saat ini.', $dasbor);
    }

    public function test_ponsel_dan_tablet_memakai_urutan_pemantauan(): void
    {
        $css = $this->cssDasbor();

        // Di layar sempit wadah dua-kolom dibuka supaya semua blok menjadi satu
        // tumpukan; urutannya lalu ditata untuk pemantauan di ponsel:
        // tugas dulu, grafik menyusul, hari ini setelahnya.
        $this->assertMatchesRegularExpression(
            '/@container dash \(max-width: 820px\) \{.*?\.dash-stack \{ display: contents; \}/s',
            $css
        );
        $this->assertMatchesRegularExpression('/\.dash-queue-card \{ order: 1; \}/', $css);
        $this->assertMatchesRegularExpression('/\.dash-chart-card \{ order: 2; \}/', $css);
        $this->assertMatchesRegularExpression('/\.dash-today-card \{ order: 3; \}/', $css);

        // Empat petak tetap 2×2 di ponsel: empat angka utama terlihat sekaligus.
        $this->assertMatchesRegularExpression(
            '/@container dash \(max-width: 520px\) \{\s*\.dash-kpis \{ grid-template-columns: repeat\(2, minmax\(0, 1fr\)\);/s',
            $css
        );

        // "Hari ini" tetap tiga kolom di ponsel; hanya petunjuk panjang yang hilang.
        $this->assertMatchesRegularExpression(
            '/@container dash \(max-width: 640px\) \{.*?\.dash-today \{ grid-template-columns: repeat\(3, minmax\(0, 1fr\)\);/s',
            $css
        );

        // Kelas penanda urutan memang dipakai view.
        $dasbor = $this->dasbor();
        foreach (['dash-stack', 'dash-chart-card', 'dash-today-card', 'dash-waiting-card', 'dash-orders-card'] as $kelas) {
            $this->assertStringContainsString($kelas, $dasbor, 'Kelas tata letak hilang: '.$kelas);
        }
    }

    public function test_detail_dasbor_terjaga_dari_regresi(): void
    {
        $dasbor = $this->dasbor();
        $css = $this->cssDasbor();
        $js = (string) File::get(public_path('js/adm-dashboard.js'));

        // CTA menyebut tindakan, bukan sekadar keadaan.
        $this->assertStringContainsString("'Tangani '.\$rentalPending.' unit'", $dasbor);
        $this->assertStringContainsString("'Cek antrean pesanan'", $dasbor);

        // Catatan pembatalan hanya dirender bila barisnya ada.
        $this->assertStringContainsString('$adaBatalPenjual', $dasbor);
        $this->assertMatchesRegularExpression('/@if\(\$adaBatalPenjual\).*?seller_cancelled|@if\(\$adaBatalPenjual\)/s', $dasbor);

        // Kalimat penutup halaman memberi jalan keluar.
        $this->assertStringContainsString('adm-note__foot', $dasbor);
        $this->assertStringContainsString("route('admin.help')", $dasbor);

        // Satu kalimat satu rentang: tidak ada lagi total tujuh hari yang
        // berdampingan dengan "hari terbaik" 30 hari.
        $this->assertStringNotContainsString('Tujuh hari: masuk', $dasbor);
        $this->assertStringContainsString('Hari terbaik 30 hari', $dasbor);

        // Grafik interaktif tetap punya nama untuk pembaca layar.
        $this->assertStringContainsString('role="group"', $js);
        $this->assertStringContainsString("'Grafik arus kas ' + rentang + ' hari, '", $js);

        // Ponsel: pintasan dua kolom dan umpan balik tekan.
        $this->assertStringContainsString('grid-template-columns: repeat(2, minmax(0, 1fr));', $css);
        $this->assertStringContainsString('.dash-queue__link:active,', $css);
        $this->assertStringContainsString('.dash-jump:active,', $css);

        // Di tema gelap aurora diturunkan, bukan dibiarkan menyala.
        $this->assertStringContainsString('html[data-theme="dark"] .dash-atmos__blob--1', $css);
    }

    public function test_lapisan_hidup_memakai_scroll_driven_bawaan(): void
    {
        $css = $this->cssDasbor();
        $js = (string) File::get(public_path('js/adm-dashboard.js'));
        $dasbor = $this->dasbor();

        // Parallax memakai CSS Scroll-Driven Animations, bukan pendengar scroll
        // atau pustaka tambahan. Kedua gerbang @supports wajib ada, termasuk
        // pemeriksaan `animation-range` yang menyaring dukungan separuh jadi.
        $this->assertStringContainsString('@supports ((animation-timeline: scroll()) and (animation-range: 0% 100%))', $css);
        $this->assertStringContainsString('@supports ((animation-timeline: view()) and (animation-range: exit))', $css);
        $this->assertStringContainsString('animation-timeline: scroll(root block)', $css);

        // Keyframe hanya boleh menggerakkan properti kompositor.
        preg_match_all('/@keyframes (dash-[a-z-]+)\s*\{(.*?)\n\}/s', $css, $kf, PREG_SET_ORDER);
        $this->assertNotEmpty($kf, 'Keyframe dasbor hilang.');
        foreach ($kf as $blok) {
            preg_match_all('/(?:^|[;{])\s*([a-z-]+)\s*:/', $blok[2], $properti);
            foreach ($properti[1] as $nama) {
                $this->assertContains($nama, ['transform', 'translate', 'opacity', 'filter', 'stroke-dashoffset'], $blok[1].' menggerakkan '.$nama);
            }
        }

        // Aurora hanyalah hiasan: tersembunyi dari pembaca layar dan tidak menangkap klik.
        $this->assertStringContainsString('class="dash-atmos" aria-hidden="true"', $dasbor);
        $this->assertMatchesRegularExpression('/\.dash-atmos \{[^}]*pointer-events: none;/s', $css);

        // HUD pantau: menempel setelah petak lewat, dan tidak pernah tampil tanpa JS.
        $this->assertStringContainsString('data-dash-hud', $dasbor);
        $this->assertStringContainsString('dash-hud" data-dash-hud aria-hidden="true"', $dasbor);
        $this->assertStringContainsString("hud.setAttribute('data-siap', 'true')", $js);
        $this->assertStringContainsString("hud.setAttribute('data-on'", $js);
        $this->assertStringContainsString('IntersectionObserver', $js);
        $this->assertStringContainsString("hud.style.setProperty('--dash-hud-top'", $js);

        // Sorot grafik: wadah batang menandai keadaannya untuk CSS.
        $this->assertStringContainsString("data-sorot=\${aktif >= 0 ? 'true' : 'false'}", $js);
    }

    public function test_css_dasbor_memakai_token_dan_hormati_preferensi_pengguna(): void
    {
        $css = $this->cssDasbor();
        $tanpaKomentar = preg_replace('!/\*.*?\*/!s', '', $css);

        // Tata letak padat: container query, bukan media query lebar layar,
        // supaya petak tetap rapi ketika sidebar menutup.
        $this->assertStringContainsString('container-type: inline-size', $tanpaKomentar);
        $this->assertStringContainsString('@container dash', $tanpaKomentar);

        // Warna hanya dari token admin — tidak ada nilai heksadesimal lepas.
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-f]{3,8}\b/i', $tanpaKomentar);

        // Setiap transisi menyebut properti (bukan `all`).
        $this->assertStringNotContainsString('transition: all', $tanpaKomentar);

        // Gerak dan kontras: dua preferensi pengguna yang wajib dihormati.
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $tanpaKomentar);
        $this->assertStringContainsString('forced-colors: active', $tanpaKomentar);
        $this->assertStringNotContainsString('forced-color-adjust: none', $tanpaKomentar);

        // Ukuran teks di luar skala admin tidak boleh muncul.
        preg_match_all('/font-size:\s*([^;}]+)/', $tanpaKomentar, $cocok);
        $asing = [];
        foreach ($cocok[1] as $nilai) {
            $nilai = trim($nilai);
            if (str_starts_with($nilai, 'var(--adm-fs-')
                || str_starts_with($nilai, 'clamp(')
                || str_starts_with($nilai, 'max(')
                || $nilai === 'inherit'
                || str_ends_with($nilai, 'em')) {
                continue;
            }
            $asing[] = $nilai;
        }
        $this->assertSame([], $asing, 'Ukuran teks di luar skala: '.implode(', ', $asing));
    }
}
