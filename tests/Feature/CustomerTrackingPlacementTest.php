<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Penempatan bagian "Progres pesananmu".
 *
 * Bagian ini dulu menempel di beranda pelanggan. Masalahnya bukan sekadar
 * selera: pelanggan melihat "sedang berjalan" di satu halaman, lalu harus
 * berpindah ke halaman lain untuk melihat pesanan yang sama. Sekarang ia
 * tinggal di halaman **Pesanan saya** (`/sewa`), tepat di atas daftar
 * pesanan — dan beranda tidak lagi memuatnya sama sekali.
 *
 * Tes ini menjaga tiga hal yang mudah rusak tanpa terlihat:
 *
 *  1. isinya hanya satu sumber (partial `rental/_tracking`), bukan dua salinan;
 *  2. beranda benar-benar bersih dari bagian itu, termasuk dari query-nya;
 *  3. daftar pesanan menghitungnya di luar filter, supaya unit yang sedang
 *     dikerjakan tidak hilang gara-gara kata kunci pencarian.
 */
class CustomerTrackingPlacementTest extends TestCase
{
    private function baca(string $relatif): string
    {
        return (string) file_get_contents(base_path($relatif));
    }

    public function test_partial_progres_ada_dan_berisi_isinya(): void
    {
        $partial = $this->baca('resources/views/rental/_tracking.blade.php');

        $this->assertStringContainsString('Progres pesananmu', $partial);
        $this->assertStringContainsString('aria-labelledby="tracking-title"', $partial);
        $this->assertStringContainsString('class="bk-tracking-item"', $partial);
        // Ringkasan satu baris, bukan stepper lima lingkaran.
        $this->assertStringContainsString("@include('rental._progress_bar'", $partial);
        $this->assertStringContainsString('Buka unit', $partial);
    }

    public function test_beranda_tidak_lagi_memuat_progres(): void
    {
        $view = $this->baca('resources/views/roles/customer/dashboard.blade.php');

        $this->assertStringNotContainsString('_tracking', $view, 'Beranda tidak boleh menyertakan partial progres.');
        $this->assertStringNotContainsString('bk-tracking-item', $view);
        $this->assertStringNotContainsString('trackedUnits', $view);
        $this->assertStringNotContainsString('Progres pesananmu', $view);
        // Jalan ke pesanan tetap tersedia dari beranda.
        $this->assertStringContainsString("route('rental.orders.index')", $view);
    }

    public function test_pengendali_beranda_berhenti_menghitung_unit_berjalan(): void
    {
        $controller = $this->baca('app/Http/Controllers/DashboardController.php');

        // Metode customer() tidak lagi menyiapkan data progres.
        $awal = strpos($controller, 'public function customer(');
        $this->assertNotFalse($awal, 'Metode customer() tidak ditemukan.');
        $badan = substr($controller, $awal, 1200);

        $this->assertStringNotContainsString('trackedUnits', $badan);
        $this->assertStringNotContainsString("'progress', '!=', 'returned'", $badan);
    }

    public function test_daftar_pesanan_yang_menghitung_dan_menampilkannya(): void
    {
        $controller = $this->baca('app/Http/Controllers/RentalOrderController.php');
        $view = $this->baca('resources/views/rental/index.blade.php');

        $this->assertStringContainsString("@include('rental._tracking', ['trackedUnits' => \$trackedUnits])", $view);

        $awal = strpos($controller, 'public function index(');
        $badan = substr($controller, $awal, 8000);

        $this->assertStringContainsString('$trackedUnits = $trackingTampil', $badan);
        $this->assertStringContainsString('$trackedUnits', $badan, 'Controller harus meneruskan $trackedUnits ke view.');
    }

    /**
     * Bagian ringkasan tidak boleh membocorkan pesanan di luar hasil saringan.
     *
     * Kasus nyata (`RentalCustomerSearchTest`): membuka
     * `/sewa?status=cancelled` tetap mencetak referensi pesanan **confirmed**
     * karena bagian "Progres pesananmu" dihitung tanpa memedulikan filter.
     * Daftar yang disaring harus berisi hasil saringan saja — termasuk bagian
     * ringkasan di atasnya.
     */
    public function test_ringkasan_hanya_tampil_saat_tanpa_filter_dan_di_halaman_pertama(): void
    {
        $controller = $this->baca('app/Http/Controllers/RentalOrderController.php');
        $badan = substr($controller, strpos($controller, 'public function index('), 8000);

        $this->assertStringContainsString(
            '$trackingTampil = empty($filters[\'q\']) && empty($filters[\'status\']) && $orders->onFirstPage();',
            $badan,
            'Ringkasan wajib mengikuti filter dan nomor halaman.'
        );

        // Kueri hanya dijalankan saat bagian itu memang tampil.
        $this->assertMatchesRegularExpression(
            '/\$trackedUnits = \$trackingTampil\s*\?\s*RentalOrderUnit::with\(/s',
            $badan,
            'Kueri unit berjalan tidak boleh dijalankan saat bagiannya disembunyikan.'
        );
        $this->assertStringContainsString(': collect();', $badan);

        // Perhitungannya memakai `$orders` yang sudah final (setelah koreksi
        // kata kunci), bukan paginator sebelum koreksi.
        $this->assertTrue(
            strpos($badan, '$trackingTampil =') > strpos($badan, '$koreksi = null;'),
            'Ringkasan harus dihitung setelah hasil pencarian/koreksi final.'
        );
    }

    public function test_beranda_masih_punya_jalan_ke_pesanan(): void
    {
        $view = $this->baca('resources/views/roles/customer/dashboard.blade.php');
        $css = $this->baca('public/css/berkah-experience.css');

        $this->assertStringContainsString('bk-dashboard-welcome__actions', $view);
        $this->assertStringContainsString('.bk-dashboard-welcome__actions {', $css);
        // Dua tombol sejajar, bukan bertumpuk dengan jarak berbeda.
        $this->assertMatchesRegularExpression('/\.bk-dashboard-welcome__actions \{[^}]*display: flex;/s', $css);
    }

    public function test_css_tidak_menyisakan_penamaan_lama(): void
    {
        $css = $this->baca('public/css/berkah-experience.css');

        $this->assertStringContainsString('.bk-tracking {', $css);
        $this->assertStringNotContainsString('.bk-dashboard-tracking', $css, 'Penamaan lama sebaiknya tidak ditinggal sebagai CSS mati.');
    }
}
