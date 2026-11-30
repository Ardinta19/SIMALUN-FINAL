<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * `sitemap:check` adalah jawaban atas laporan "3 error" dari alat luar yang
 * tidak menyebut URL mana. Perintah ini harus menyebut alamat, status, dan
 * sebabnya — dan gagal (kode keluar 1) begitu ada satu saja yang tidak beres.
 */
class CheckSitemapCommandTest extends TestCase
{
    use RefreshDatabase;

    private function papan(): RentalProduct
    {
        $kategori = RentalCategory::create(['name' => 'Ucapan', 'is_active' => true]);

        return RentalProduct::create([
            'rental_category_id' => $kategori->id,
            'name' => 'Papan Ucapan',
            'base_price' => 350000,
            'price_unit' => 'event',
            'stock' => 2,
            'is_active' => true,
        ]);
    }

    public function test_perintah_terdaftar(): void
    {
        $this->assertArrayHasKey('sitemap:check', Artisan::all());
    }

    public function test_peta_situs_sehat_lulus(): void
    {
        $this->papan();

        // Alamat dasar dipatok: di lingkungan pengujian, klien HTTP memakai
        // host `localhost`, sedangkan APP_URL bisa berbeda di `.env` pemilik.
        $this->artisan('sitemap:check', ['--no-fetch' => true, '--basis' => 'http://localhost'])
            ->expectsOutputToContain('0 galat')
            ->assertSuccessful();
    }

    public function test_alamat_dasar_yang_berbeda_dilaporkan_sebagai_galat(): void
    {
        $this->papan();

        // Alamat di dalam sitemap memakai host pengujian; membandingkannya
        // dengan domain lain harus langsung menunjuk host yang tidak cocok.
        $this->artisan('sitemap:check', ['--no-fetch' => true, '--basis' => 'https://domain-lain.test'])
            ->expectsOutputToContain('berbeda dengan alamat dasar')
            ->assertFailed();
    }
}
