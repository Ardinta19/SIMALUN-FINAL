<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Output\BufferedOutput;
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

    public function test_foto_galeri_yang_hilang_disebut_namanya(): void
    {
        Storage::fake('public');
        $papan = $this->papan(null);
        $papan->images()->create(['path' => 'catalog/galeri-hilang.jpg', 'sort_order' => 0]);

        $output = new BufferedOutput;
        $kode = Artisan::call('media:check', [], $output);
        $teks = $output->fetch();

        $this->assertSame(1, $kode, "media:check seharusnya gagal untuk galeri hilang.\n".$teks);
        $this->assertStringContainsString('catalog/galeri-hilang.jpg', $teks);
        $this->assertStringContainsString('Papan Ucapan', $teks, "Nama papan galeri tidak disebut. Keluaran perintah:\n".$teks);
    }

    public function test_berkas_yang_hilang_disebut_namanya(): void
    {
        Storage::fake('public');
        $this->papan('catalog/hilang.jpg');

        /*
         * Output sungguhan, bukan `FakeBufferedOutput` milik Laravel.
         *
         * `expectsOutputToContain()` mencocokkan tiap potongan tulisan, bukan
         * keluaran utuh: kalau satu baris ditulis dalam beberapa bagian
         * (pembungkusan baris, gaya `<error>`), teks yang melintasi batas
         * potongan tidak pernah cocok walaupun tercetak. Di sini yang
         * dibandingkan adalah seluruh keluaran — persis yang dilihat admin.
         */
        $output = new BufferedOutput;
        $kode = Artisan::call('media:check', [], $output);
        $teks = $output->fetch();

        $this->assertSame(1, $kode, "media:check seharusnya gagal.\n".$teks);
        $this->assertStringContainsString('Berkas tidak ada', $teks);
        $this->assertStringContainsString('catalog/hilang.jpg', $teks);
        $this->assertStringContainsString('Papan Ucapan', $teks, "Nama papan tidak disebut. Keluaran perintah:\n".$teks);
    }
}
