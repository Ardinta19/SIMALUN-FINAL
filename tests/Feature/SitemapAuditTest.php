<?php

namespace Tests\Feature;

use App\Support\SitemapAudit;
use Tests\TestCase;

/**
 * Pemeriksa peta situs diuji dengan string XML apa adanya — tanpa basis data
 * dan tanpa permintaan jaringan, karena seluruh aturannya murni atas teks.
 *
 * Tes ini yang membuat `sitemap:check` bisa dipercaya: setiap kelas galat yang
 * pernah muncul di Search Console punya contohnya di sini.
 */
class SitemapAuditTest extends TestCase
{
    private function bungkus(string $isi): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n".$isi."\n</urlset>";
    }

    public function test_peta_situs_yang_sehat_tidak_menghasilkan_galat(): void
    {
        $xml = $this->bungkus(
            '<url><loc>https://contoh.test</loc><lastmod>2026-11-22T13:45:00+07:00</lastmod></url>'
            .'<url><loc>https://contoh.test/katalog/7</loc></url>'
        );

        $hasil = SitemapAudit::periksa($xml, 'https://contoh.test');

        $this->assertSame([], $hasil['galat']);
        $this->assertSame([], $hasil['peringatan']);
        $this->assertCount(2, $hasil['url']);
        $this->assertSame('2026-11-22T13:45:00+07:00', $hasil['url'][0]['lastmod']);
        $this->assertNull($hasil['url'][1]['lastmod']);
    }

    public function test_alamat_relatif_ditolak(): void
    {
        $hasil = SitemapAudit::periksa($this->bungkus('<url><loc>/katalog/7</loc></url>'), 'https://contoh.test');

        $this->assertCount(1, $hasil['galat']);
        $this->assertStringContainsString('bukan alamat absolut', $hasil['galat'][0]);
    }

    public function test_host_lain_ditolak(): void
    {
        $hasil = SitemapAudit::periksa($this->bungkus('<url><loc>https://situs-lain.test/katalog/7</loc></url>'), 'https://contoh.test');

        $this->assertCount(1, $hasil['galat']);
        $this->assertStringContainsString('berbeda dengan alamat dasar', $hasil['galat'][0]);
    }

    public function test_http_ditolak_saat_alamat_dasar_https(): void
    {
        $hasil = SitemapAudit::periksa($this->bungkus('<url><loc>http://contoh.test/katalog/7</loc></url>'), 'https://contoh.test');

        $this->assertCount(1, $hasil['galat']);
        $this->assertStringContainsString('padahal alamat dasar HTTPS', $hasil['galat'][0]);
    }

    public function test_alamat_ganda_dilaporkan_sebagai_peringatan(): void
    {
        $isi = '<url><loc>https://contoh.test/katalog/7</loc></url><url><loc>https://contoh.test/katalog/7/</loc></url>';

        $hasil = SitemapAudit::periksa($this->bungkus($isi), 'https://contoh.test');

        $this->assertSame([], $hasil['galat']);
        $this->assertCount(1, $hasil['peringatan']);
        $this->assertStringContainsString('ganda', $hasil['peringatan'][0]);
    }

    public function test_lastmod_bukan_iso_8601_ditolak(): void
    {
        $hasil = SitemapAudit::periksa(
            $this->bungkus('<url><loc>https://contoh.test</loc><lastmod>22 November 2026</lastmod></url>'),
            'https://contoh.test'
        );

        $this->assertCount(1, $hasil['galat']);
        $this->assertStringContainsString('ISO 8601', $hasil['galat'][0]);
    }

    public function test_xml_rusak_dan_akar_salah_ditolak(): void
    {
        $rusak = SitemapAudit::periksa('<urlset><url><loc>https://contoh.test</loc></urlset>', 'https://contoh.test');
        $this->assertCount(1, $rusak['galat']);
        $this->assertStringContainsString('XML tidak bisa dibaca', $rusak['galat'][0]);

        $akar = SitemapAudit::periksa('<?xml version="1.0"?><daftar/>', 'https://contoh.test');
        $this->assertCount(1, $akar['galat']);
        $this->assertStringContainsString('harus <urlset>', $akar['galat'][0]);
    }

    public function test_loc_kosong_ditolak(): void
    {
        $hasil = SitemapAudit::periksa($this->bungkus('<url><loc> </loc></url>'), 'https://contoh.test');

        $this->assertCount(1, $hasil['galat']);
        $this->assertStringContainsString('<loc> kosong', $hasil['galat'][0]);
        $this->assertSame([], $hasil['url']);
    }

    public function test_dokumen_tanpa_namespace_tetap_terbaca(): void
    {
        $xml = '<?xml version="1.0"?><urlset><url><loc>https://contoh.test/katalog/1</loc></url></urlset>';

        $hasil = SitemapAudit::periksa($xml, 'https://contoh.test');

        $this->assertSame([], $hasil['galat']);
        $this->assertCount(1, $hasil['url']);
    }
}
