<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Foto yang berkasnya sudah tidak ada tidak boleh tampil sebagai ikon gambar
 * rusak di etalase.
 *
 * Kasus nyatanya: basis data menunjuk `catalog/lama.jpg`, berkasnya sudah
 * dihapus admin (atau basis data disalin dari komputer lain). Sebelum ini,
 * pelanggan melihat kotak bergambar patah tanpa penjelasan; sekarang bidang
 * kosong berikon seperti produk yang memang belum berfoto.
 */
class CatalogImageFallbackTest extends TestCase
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

    public function test_foto_yang_hilang_tidak_dirender_sebagai_gambar(): void
    {
        Storage::fake('public');
        $this->papan('catalog/foto-hilang.jpg');

        $this->get('/')
            ->assertOk()
            ->assertDontSee('storage/catalog/foto-hilang.jpg', false);
    }

    public function test_foto_yang_ada_tetap_dirender(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('catalog/foto-ada.jpg', 'x');
        $this->papan('catalog/foto-ada.jpg');

        $this->get('/')
            ->assertOk()
            ->assertSee('storage/catalog/foto-ada.jpg', false);
    }
}
