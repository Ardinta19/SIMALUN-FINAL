<?php

namespace Tests\Feature;

use App\Support\RobotsRules;
use Tests\TestCase;

/**
 * `robots.txt` disusun per permintaan, bukan berkas statis.
 *
 * Alasannya direktif `Sitemap:`: ia menuntut alamat absolut. Berkas statis
 * menulis satu alamat untuk semua tempat — salah di lokal atau salah di
 * produksi. Tes ini menjaga alamatnya mengikuti domain yang sedang berjalan,
 * dan menjaga semua larangan lama tetap ada.
 */
class RobotsTest extends TestCase
{
    public function test_robots_dilayani_dengan_direktif_lengkap_dan_alamat_peta_situs_absolut(): void
    {
        $response = $this->get('/robots.txt')->assertOk();
        $isi = (string) $response->getContent();

        $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $this->assertStringContainsString('User-agent: *', $isi);
        $this->assertStringContainsString('Allow: /', $isi);
        $this->assertStringContainsString('Sitemap: '.url('/sitemap.xml'), $isi);
        $this->assertStringStartsWith('http', url('/sitemap.xml'));

        foreach (RobotsRules::disallow() as $jalur) {
            $this->assertStringContainsString('Disallow: '.$jalur, $isi, 'robots.txt harus menutup '.$jalur.'.');
        }

        // Peta situs sendiri tidak boleh tertutup.
        $this->assertStringNotContainsString('Disallow: /sitemap', $isi);
    }

    public function test_tidak_ada_lagi_berkas_robots_statis(): void
    {
        // Berkas statis akan dilayani server web lebih dulu dan menutupi rute,
        // sehingga direktif `Sitemap:` kembali menjadi tebakan pemilik toko.
        $this->assertFileDoesNotExist(public_path('robots.txt'));
    }
}
