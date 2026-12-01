<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Buku kas: janji-janji tampilan yang mudah rusak tanpa terlihat.
 *
 * Semua pemeriksaan di sini tidak butuh basis data — yang diuji adalah
 * kaitannya: markup Blade ↔ CSS ↔ JS. Uji perilaku JS yang sebenarnya
 * dijalankan di luar PHP (jsdom): 9 pemeriksaan untuk pantulan nominal,
 * sakelar pemasukan, dan tanda minus di depan "Rp".
 */
class CashBookViewTest extends TestCase
{
    private function berkasBlade(string $berkas): string
    {
        return (string) File::get(resource_path('views/rental/'.$berkas));
    }

    private function css(): string
    {
        return (string) File::get(public_path('css/berkah-admin.css'));
    }

    private function js(): string
    {
        return (string) File::get(public_path('js/berkah-admin.js'));
    }

    public function test_selisih_negatif_ditulis_minus_di_depan_rupiah(): void
    {
        $blade = $this->berkasBlade('cashbook.blade.php');

        // Pembantu rupiah: "−Rp 150.000", bukan "Rp -150.000".
        $this->assertStringContainsString("(\$nilai < 0 ? '−Rp ' : 'Rp ')", $blade);
        $this->assertStringContainsString('number_format(abs($nilai), 0', $blade);

        // Angka negatif diberi prefiks khusus supaya animasi hitung-naik
        // menulis bentuk yang sama dengan hasil server.
        $this->assertStringContainsString('data-prefix-negative="−Rp "', $blade);

        // Kode tidak boleh mencetak "Rp -": komentar justru menyebutnya sebagai
        // contoh yang salah, jadi komentar dilepas lebih dulu.
        $kode = preg_replace('/\/\*.*?\*\//s', '', $blade);
        $this->assertStringNotContainsString('Rp -', $kode);

        // JS menghormati prefiks itu dan menghitung nilai mutlaknya.
        $js = $this->js();
        $this->assertStringContainsString("el.getAttribute('data-prefix-negative')", $js);
        $this->assertStringContainsString('to = Math.abs(to);', $js);
    }

    public function test_sumber_dan_kategori_ditulis_dalam_bahasa_manusia(): void
    {
        $blade = $this->berkasBlade('cashbook.blade.php');

        foreach (['Pembayaran sewa', 'Pengembalian dana', 'Catatan manual', 'Catatan lama'] as $label) {
            $this->assertStringContainsString($label, $blade, 'Label sumber hilang: '.$label);
        }

        // Kategori mesin diterjemahkan; nilai mentah tidak pernah dicetak
        // langsung ke layar.
        $this->assertStringContainsString("'income' => 'Pemasukan sewa'", $blade);
        $this->assertStringContainsString("'pengembalian' => 'Pengembalian dana'", $blade);
        $this->assertStringNotContainsString('{{ $entry->source_type }}', $blade);
        $this->assertStringNotContainsString('{{ $entry->category ?: ', $blade);

        // Penanda otomatis/manual ada di kolom sumber.
        $this->assertStringContainsString('adm-table__tag', $blade);
        $this->assertStringContainsString('adm-table__source-label', $blade);
    }

    public function test_keadaan_kosong_menawarkan_jalan_keluar(): void
    {
        $blade = $this->berkasBlade('cashbook.blade.php');

        $this->assertStringContainsString('Lihat periode sebelumnya', $blade);
        $this->assertStringContainsString('href="#tambah-catatan"', $blade);
        $this->assertStringContainsString('id="tambah-catatan"', $blade);
        $this->assertStringContainsString('Buka periode ini', $blade);

        // Tautan ke periode sebelumnya membawa periode yang sama + tanggal awal
        // periode sebelumnya, bukan sekadar "atur ulang filter".
        $this->assertStringContainsString("\$tautanSebelum = route('admin.rental.cashbook.index', [", $blade);
        $this->assertStringContainsString("'date' => \$previousStart->toDateString(),", $blade);

        // Sasaran lompat butuh jarak topbar yang sama dengan sasaran lain.
        $this->assertMatchesRegularExpression(
            '/\.adm-app #tambah-catatan \{ scroll-margin-top: calc\(env\(safe-area-inset-top, 0px\) \+ 72px\); \}/',
            $this->css()
        );
    }

    public function test_ringkasan_membedakan_periode_sekarang_dan_pembanding(): void
    {
        $blade = $this->berkasBlade('cashbook.blade.php');
        $css = $this->css();

        // Kartu pembanding turun derajat: latar sewarna halaman, tanpa bayangan.
        $this->assertStringContainsString('adm-cash-prev', $blade);
        $this->assertMatchesRegularExpression(
            '/\.adm-cash-prev \{ background: var\(--adm-surface\); box-shadow: none; \}/',
            $css
        );

        // Penanda arah netral; hanya "baru ada" yang bernada.
        $this->assertStringContainsString("\$kelasDelta", $blade);
        $this->assertStringContainsString(".adm-delta--baru {", $css);
        $this->assertStringNotContainsString('.adm-delta--naik', $css);
        $this->assertStringNotContainsString('.adm-delta--turun', $css);

        // Persentase untuk mata, angka lengkap untuk pembaca layar.
        $this->assertStringContainsString('bk-sr-only">Dibanding', $blade);

        // Defisit adalah satu-satunya angka yang diberi warna.
        $this->assertStringContainsString('adm-stat--minus', $blade);
        $this->assertMatchesRegularExpression('/\.adm-stat--minus \.adm-stat__value \{ color: var\(--adm-danger\); \}/', $css);
    }

    public function test_nominal_dipantulkan_dan_sakelar_mengikuti_jenis(): void
    {
        $fields = $this->berkasBlade('cashbook-fields.blade.php');
        $js = $this->js();
        $css = $this->css();

        $this->assertStringContainsString('data-adm-money', $fields);
        $this->assertStringContainsString('data-adm-money-out', $fields);
        $this->assertStringContainsString('aria-hidden="true" hidden', $fields);
        $this->assertStringContainsString('data-adm-needs-income', $fields);

        $this->assertStringContainsString('function cash(scope)', $js);
        $this->assertStringContainsString('cash(area);', $js);

        // Kolom sakelar yang disembunyikan skrip harus benar-benar hilang,
        // bukan hanya "hidden" yang dikalahkan `display: flex` milik .adm-switch.
        $this->assertStringContainsString('.adm-switch[hidden] { display: none !important; }', $css);
        $this->assertStringContainsString('.adm-money-echo[hidden] { display: none; }', $css);
    }

    public function test_cetak_buku_kas_hanya_memuat_ringkasan_dan_tabel(): void
    {
        $css = preg_replace('/\s+/', ' ', $this->css());
        $start = strpos($css, '@media print { .adm-app .adm-toolbar');
        $this->assertNotFalse($start, 'Blok cetak buku kas hilang.');

        $blok = substr($css, $start, 900);

        foreach (['.adm-app .adm-toolbar', '.adm-app .adm-cash-entry', ', .pagination,', '.adm-app .adm-filterstate'] as $selektor) {
            $this->assertStringContainsString($selektor, $blok, 'Tidak disembunyikan saat cetak: '.$selektor);
        }

        // `.adm-app .pagination` sengaja tidak dipakai: itu aturan paginasi lama
        // yang dicabut oleh tes kendali sentuh 44 px.
        $this->assertStringNotContainsString('.adm-app .pagination', $blok);

        $this->assertStringContainsString('.adm-table th { position: static; }', $blok);
        $this->assertStringContainsString('.adm-table__tag { display: none; }', $blok);
    }

    public function test_pratinjau_buku_kas_memakai_aset_asli_dan_lima_keadaan(): void
    {
        $isi = (string) File::get(base_path('docs/preview/admin-kas-isi.html'));

        $this->assertStringContainsString('../../public/css/berkah-admin.css', $isi);
        $this->assertStringContainsString('../../public/js/berkah-admin.js', $isi);
        foreach (['{{', '@php', 'cdn.', 'jsdelivr'] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $isi, 'Pratinjau memuat: '.$terlarang);
        }
        $this->assertStringContainsString('adm-filterstate', $isi);
        $this->assertStringContainsString('adm-money-echo', $isi);

        $defisit = (string) File::get(base_path('docs/preview/admin-kas-defisit-isi.html'));
        $this->assertStringContainsString('−Rp 265.000', $defisit);
        $this->assertStringContainsString('adm-stat--minus', $defisit);

        $kosong = (string) File::get(base_path('docs/preview/admin-kas-kosong-isi.html'));
        $this->assertStringContainsString('Belum ada catatan pada periode ini', $kosong);
        $this->assertStringContainsString('Lihat periode sebelumnya', $kosong);

        $wrapper = (string) File::get(base_path('docs/preview/admin-kas.html'));
        $this->assertSame(5, substr_count($wrapper, '<iframe'));
        $this->assertStringContainsString('admin-kas-isi.html?dark=1', $wrapper);
        $this->assertStringContainsString('admin-kas-defisit-isi.html', $wrapper);
        $this->assertStringContainsString('admin-kas-kosong-isi.html', $wrapper);
    }
}
