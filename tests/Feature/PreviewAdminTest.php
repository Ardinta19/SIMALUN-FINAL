<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Pratinjau pesanan admin (docs/preview/admin-pesanan.html).
 *
 * Pratinjau ini dipakai untuk menilai tata letak tanpa menyalakan aplikasi,
 * jadi ia harus memakai berkas asli — bukan salinan CSS — dan tidak boleh
 * memuat sintaks Blade (yang akan tercetak apa adanya sebagai teks) atau aset
 * dari CDN. Isinya juga dijaga tetap sama dengan halaman sungguhan: antrean
 * kerja, daftar tugas, tahap pengerjaan, kerangka sidebar/topbar, dan bilah
 * bawah ponsel.
 */
class PreviewAdminTest extends TestCase
{
    private function isi(): string
    {
        return (string) File::get(base_path('docs/preview/admin-pesanan-isi.html'));
    }

    private function pembungkus(): string
    {
        return (string) File::get(base_path('docs/preview/admin-pesanan.html'));
    }

    public function test_pratinjau_memakai_berkas_asli(): void
    {
        $html = $this->isi();

        foreach ([
            '../../public/css/berkah-admin.css',
            '../../public/css/berkah-theme.css',
            '../../public/css/berkah-ui-kit.css',
            '../../public/css/berkah-fonts.css',
        ] as $berkas) {
            $this->assertStringContainsString($berkas, $html, 'Pratinjau tidak memuat: '.$berkas);
        }

        // Urutan kaskade sama dengan layouts/admin.blade.php: CSS admin dulu,
        // tema dan ui-kit sesudahnya (supaya override gelap menang).
        $this->assertLessThan(
            strpos($html, '../../public/css/berkah-theme.css'),
            strpos($html, '../../public/css/berkah-admin.css'),
            'CSS admin harus dimuat sebelum CSS tema.'
        );

        // Panel admin memakai token --adm-*; berkas tema pelanggan tidak boleh
        // menggantikan berkas admin.
        $this->assertStringContainsString('class="adm-app"', $html);
    }

    public function test_pratinjau_bebas_sintaks_blade_dan_cdn(): void
    {
        $html = $this->isi();

        foreach (['{{', '@php', '@include', '@foreach', 'cdn.', 'unpkg.com', 'jsdelivr'] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $html, 'Pratinjau memuat: '.$terlarang);
        }

        $this->assertStringNotContainsString('fonts.googleapis', $this->pembungkus());
    }

    public function test_pratinjau_memuat_bagian_penting_halaman_pesanan(): void
    {
        $html = $this->isi();

        // Kerangka shell admin, termasuk bilah bawah ponsel.
        foreach (['adm-sidebar', 'adm-topbar', 'adm-crumbs', 'adm-bottomnav', 'adm-skip'] as $kelas) {
            $this->assertStringContainsString($kelas, $html, 'Kerangka admin hilang: '.$kelas);
        }

        // Isi halaman: antrean kerja, penyaring, keadaan filter, kartu pesanan.
        foreach ([
            'adm-chipbar--queue',
            'adm-chip__count',
            'adm-filterstate__chip',
            'adm-card__link',
            'adm-tasklist__item',
            'adm-stages__item',
            'adm-badge--pending',
            'adm-badge--cancelled',
            'bk-page-nav',
        ] as $kelas) {
            $this->assertStringContainsString($kelas, $html, 'Bagian halaman hilang: '.$kelas);
        }

        // Ikon memakai tabel Lucide asli, bukan kotak kosong.
        $this->assertGreaterThanOrEqual(10, substr_count($html, 'class="lucide lucide-'));
        $this->assertStringContainsString('lucide-clipboard-list', $html);
    }

    public function test_pembungkus_menampilkan_tiga_lebar_dan_tema_gelap(): void
    {
        $html = $this->pembungkus();

        foreach (['375', '1024', '1280'] as $lebar) {
            $this->assertStringContainsString('width="'.$lebar.'"', $html, 'Bingkai '.$lebar.' px hilang.');
        }

        $this->assertStringContainsString('admin-pesanan-isi.html?dark=1', $html);
        $this->assertSame(4, substr_count($html, '<iframe'), 'Pratinjau harus punya empat bingkai.');
    }
}
