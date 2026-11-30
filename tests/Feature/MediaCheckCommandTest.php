<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * `media:check` menjawab "storage:link bilang tautannya sudah ada, tetapi foto
 * tetap rusak". Bedanya cuma bisa dilihat dari berkas yang benar-benar ada,
 * bukan dari record di basis data.
 */
class MediaCheckCommandTest extends TestCase
{
    use RefreshDatabase;

    private function papan(?string $foto): RentalProduct
    {
        $kategori = RentalCategory::create(['name' => 'Ucapan', 'is_active' => true]);

        return RentalProduct::create([
            'rental_category_id' => $kategori->id,
            'name' => 'Papan Ucapan',
            'base_price' => 350000,
            'price_unit' => 'event',
            'stock' => 2,
            'is_active' => true,
            'image_path' => $foto,
        ]);
    }

    public function test_perintah_terdaftar(): void
    {
        $this->assertArrayHasKey('media:check', Artisan::all());
    }

    public function test_foto_yang_berkasnya_ada_lulus(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('catalog/contoh.jpg', 'x');
        $this->papan('catalog/contoh.jpg');

        $this->artisan('media:check')->assertSuccessful();
    }

    public function test_berkas_yang_hilang_disebut_namanya(): void
    {
        Storage::fake('public');
        $this->papan('catalog/hilang.jpg');

        // Patokan memakai nama dan jalur, bukan nomor id: auto-increment MySQL
        // tidak mundur saat transaksi tes digulung, jadi id bisa berapa saja.
        $this->artisan('media:check')
            ->expectsOutputToContain('Berkas tidak ada')
            ->expectsOutputToContain('Papan Ucapan')
            ->expectsOutputToContain('catalog/hilang.jpg')
            ->assertFailed();
    }

    public function test_tautan_storage_yang_belum_ada_hanya_peringatan(): void
    {
        // Di lingkungan pengujian `public/storage` memang tidak dibuat; itu
        // tidak boleh dianggap kegagalan, cukup peringatan yang bisa
        // dinaikkan menjadi galat lewat --strict.
        if (file_exists(public_path('storage'))) {
            $this->markTestSkipped('public/storage sudah ada di mesin ini.');
        }

        Storage::fake('public');
        $this->papan(null);

        $this->artisan('media:check')->assertSuccessful();
        $this->artisan('media:check', ['--strict' => true])->assertFailed();
    }
}
