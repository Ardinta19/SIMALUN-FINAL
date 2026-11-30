<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Peta situs hanya memuat halaman yang memang terbuka.
 *
 * Katalog sudah memasang judul, deskripsi, dan tag Open Graph, tetapi tidak
 * punya `sitemap.xml`, sehingga mesin pencari harus menemukan tiap papan
 * lewat tautan biasa. Peta situs ini mendaftarkan beranda dan papan aktif di
 * kategori aktif saja — halaman pesanan, akun, dan panel admin tetap tidak
 * didaftarkan karena bukan untuk umum.
 */
class SitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_rute_dan_tampilan_peta_situs_ada(): void
    {
        $rute = (string) file_get_contents(base_path('routes/web.php'));
        $this->assertStringContainsString("Route::get('/sitemap.xml'", $rute);
        $this->assertStringContainsString("->name('sitemap')", $rute);

        $berkas = resource_path('views/catalog/sitemap.blade.php');
        $this->assertFileExists($berkas);

        $isi = (string) file_get_contents($berkas);
        $kendali = (string) file_get_contents(app_path('Http/Controllers/RentalCatalogController.php'));

        $this->assertStringContainsString('urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"', $isi);

        // Deklarasi XML dikirim controller sebagai `$deklarasi`. Dulu ditulis
        // langsung di Blade, dan linter PHP di editor membacanya sebagai tag
        // pembuka pendek sehingga muncul tiga galat palsu (unexpected token
        // 'version', undefined constant 'version'/'encoding') yang membuat
        // pemilik mengira peta situsnya rusak.
        $this->assertStringContainsString('{!! $deklarasi !!}', $isi);
        $this->assertStringContainsString("'<?xml version=\"1.0\" encoding=\"UTF-8\"?>'", $kendali);
        $this->assertStringNotContainsString('<?xml', $isi, 'Berkas Blade tidak boleh memuat tag pembuka XML.');
    }

    public function test_peta_situs_hanya_memuat_papan_aktif(): void
    {
        $kategori = RentalCategory::create(['name' => 'Ucapan', 'is_active' => true]);
        $papan = RentalProduct::create([
            'rental_category_id' => $kategori->id,
            'name' => 'Papan Ucapan Selamat',
            'base_price' => 350000,
            'price_unit' => 'event',
            'stock' => 2,
            'is_active' => true,
        ]);
        $nonaktif = RentalProduct::create([
            'rental_category_id' => $kategori->id,
            'name' => 'Papan Arsip',
            'base_price' => 300000,
            'price_unit' => 'event',
            'stock' => 1,
            'is_active' => false,
        ]);

        $response = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));

        $response
            ->assertSee('<loc>'.route('welcome').'</loc>', false)
            ->assertSee(route('catalog.show', $papan), false)
            ->assertDontSee(route('catalog.show', $nonaktif), false)
            ->assertDontSee('/admin', false);
    }

    private function papan(string $nama, bool $aktif = true, bool $kategoriAktif = true): RentalProduct
    {
        $kategori = RentalCategory::firstOrCreate(
            ['name' => $kategoriAktif ? 'Ucapan' : 'Arsip'],
            ['is_active' => $kategoriAktif]
        );

        return RentalProduct::create([
            'rental_category_id' => $kategori->id,
            'name' => $nama,
            'base_price' => 350000,
            'price_unit' => 'event',
            'stock' => 2,
            'is_active' => $aktif,
        ]);
    }

    /** Bentuk XML harus sah dan tidak membawa kolom yang diabaikan Google. */
    public function test_peta_situs_xml_sah_dan_ramping(): void
    {
        $papan = $this->papan('Papan Ucapan Baru');

        $isi = (string) $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertNotFalse(simplexml_load_string($isi), 'XML tidak terbaca.');
        // Deklarasi wajib di byte pertama: satu baris kosong di depannya sudah
        // cukup untuk membuat perayap menolak seluruh dokumen.
        $this->assertStringStartsWith('<?xml', $isi);
        $this->assertStringContainsString('xmlns="'.\App\Support\SitemapAudit::NAMESPACE.'"', $isi);
        $this->assertStringContainsString('<loc>'.route('catalog.show', $papan).'</loc>', $isi);

        // `changefreq`/`priority` diabaikan mesin pencari sejak 2022; menyimpannya
        // hanya menambah dua kolom yang bisa memicu keluhan validator.
        $this->assertStringNotContainsString('<changefreq>', $isi);
        $this->assertStringNotContainsString('<priority>', $isi);

        preg_match_all('#<lastmod>(.*?)</lastmod>#', $isi, $cocok);
        $this->assertNotEmpty($cocok[1]);
        foreach ($cocok[1] as $nilai) {
            $this->assertMatchesRegularExpression(
                '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}([+-]\d{2}:\d{2}|Z)$/',
                $nilai,
                'lastmod bukan ISO 8601: '.$nilai
            );
        }
    }

    /** Papan di kategori nonaktif tidak boleh ditawarkan ke perayap. */
    public function test_papan_di_kategori_nonaktif_tidak_terdaftar(): void
    {
        $papan = $this->papan('Papan Kategori Arsip', true, false);

        $this->get('/sitemap.xml')->assertDontSee(route('catalog.show', $papan), false);
    }

    /** Perayap yang sudah punya salinan cukup dibalas 304 tanpa isi. */
    public function test_perayap_dengan_salinan_lama_dibalas_304(): void
    {
        $this->papan('Papan Ucapan');

        $pertama = $this->get('/sitemap.xml')->assertOk();
        $etag = (string) $pertama->headers->get('ETag');

        $this->assertNotSame('', $etag, 'ETag wajib ada supaya crawler bisa memakai If-None-Match.');

        $kedua = $this->get('/sitemap.xml', ['If-None-Match' => $etag]);
        $kedua->assertStatus(304);
        $this->assertSame('', (string) $kedua->getContent());
    }

    /** Cache pendek: papan yang dinonaktifkan tidak boleh bertahan sejam. */
    public function test_cache_peta_situs_pendek(): void
    {
        $cache = (string) $this->get('/sitemap.xml')->headers->get('Cache-Control');

        $this->assertStringContainsString('max-age=300', $cache);
        $this->assertStringContainsString('public', $cache);
    }
}

