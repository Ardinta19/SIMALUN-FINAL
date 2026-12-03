<?php

namespace Tests\Feature;

use App\Models\RentalCategory;
use App\Models\RentalProduct;
use App\Models\RentalProductImage;
use App\Models\RentalProductVariant;
use App\Support\CatalogImport;
use App\Support\CatalogImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Impor katalog dari folder foto + manifest CSV.
 *
 * Berkas gambarnya PNG 1×1 yang ditanam di tes, jadi tes ini tidak butuh foto
 * asli maupun GD. Disk `public` dipalsukan supaya tidak ada berkas yang
 * tertinggal di storage sungguhan.
 */
class CatalogImportTest extends TestCase
{
    use RefreshDatabase;

    private string $akar = '';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->akar = sys_get_temp_dir().DIRECTORY_SEPARATOR.'impor-katalog-'.getmypid().'-'.uniqid();
        mkdir($this->akar.DIRECTORY_SEPARATOR.'Wisuda', 0777, true);
        mkdir($this->akar.DIRECTORY_SEPARATOR.'Acara', 0777, true);

        file_put_contents($this->akar.'/Wisuda/papan-wisuda-01.png', base64_decode(self::PNG));
        file_put_contents($this->akar.'/Wisuda/papan-wisuda-02.png', base64_decode(self::PNG));
        file_put_contents($this->akar.'/Acara/papan-acara-01.png', base64_decode(self::PNG));
    }

    protected function tearDown(): void
    {
        foreach (['Wisuda/papan-wisuda-01.png', 'Wisuda/papan-wisuda-02.png', 'Acara/papan-acara-01.png', 'Wisuda/papan-melati-02.png', 'katalog.csv'] as $berkas) {
            @unlink($this->akar.DIRECTORY_SEPARATOR.$berkas);
        }
        @rmdir($this->akar.DIRECTORY_SEPARATOR.'Wisuda');
        @rmdir($this->akar.DIRECTORY_SEPARATOR.'Acara');
        @rmdir($this->akar);

        parent::tearDown();
    }

    private function manifest(string $isi): string
    {
        $jalur = $this->akar.DIRECTORY_SEPARATOR.'katalog.csv';
        file_put_contents($jalur, $isi);

        return $jalur;
    }

    private function importer(?string $manifest = null, array $opsi = []): CatalogImporter
    {
        return new CatalogImporter($this->akar, $opsi + ['manifest' => $manifest, 'satuan' => 'day', 'stok' => 2]);
    }

    public function test_impor_membuat_kategori_produk_foto_dan_varian(): void
    {
        $manifest = $this->manifest(
            "berkas,kategori,nama,ukuran,deskripsi,harga,satuan,stok,varian\n"
            ."Wisuda/papan-wisuda-01.png,Wisuda,Papan Wisuda Akrilik,60x120,Contoh deskripsi,225000,day,3,Merah:#c0392b;Biru:#1f6feb\n"
            ."Wisuda/papan-wisuda-02.png|Acara/papan-acara-01.png,Wisuda,Papan Wisuda Kertas,,,175000,hari,2,\n"
        );

        $hasil = $this->importer($manifest)->jalankan(false, function (string $baris) {});

        $this->assertSame(2, $hasil['ringkasan']['baru']);
        // Satu foto produk pertama + dua foto produk kedua, bukan dua produk.
        $this->assertSame(3, $hasil['ringkasan']['foto']);
        $this->assertSame(2, $hasil['ringkasan']['varian']);
        $this->assertSame(3, RentalProductImage::count());

        // Tanpa GD, impor tetap menyalin foto dan memberi peringatan per foto.
        // Jangan menganggap semua lingkungan memiliki kemampuan optimasi.
        $bisaOptimalkan = CatalogImport::optimalkan($this->akar.'/Wisuda/papan-wisuda-01.png') !== null;
        if ($bisaOptimalkan) {
            $this->assertSame([], $hasil['peringatan']);
        } else {
            $this->assertCount(3, $hasil['peringatan']);
            foreach ($hasil['peringatan'] as $peringatan) {
                $this->assertStringContainsString('foto disalin apa adanya', $peringatan);
            }
        }

        $wisuda = RentalCategory::where('name', 'Wisuda')->firstOrFail();
        $produk = RentalProduct::where('rental_category_id', $wisuda->id)->where('name', 'Papan Wisuda Akrilik')->firstOrFail();

        $this->assertSame(225000, (int) $produk->base_price);
        $this->assertSame('day', $produk->price_unit);
        $this->assertSame(3, (int) $produk->stock);
        $this->assertSame('60x120', $produk->size);
        $this->assertSame(1, RentalProductImage::where('rental_product_id', $produk->id)->count());

        $foto = RentalProductImage::where('rental_product_id', $produk->id)->firstOrFail();
        Storage::disk('public')->assertExists($foto->path);
        $this->assertStringStartsWith('catalog/photos/', $foto->path);

        $this->assertSame(['Biru', 'Merah'], RentalProductVariant::where('rental_product_id', $produk->id)
            ->orderBy('name')->pluck('name')->all(), 'Dua varian tersimpan untuk produk pertama.');

        // Produk kedua memakai dua foto sekaligus dari dua subfolder berbeda.
        $kedua = RentalProduct::where('name', 'Papan Wisuda Kertas')->firstOrFail();
        $fotoKedua = RentalProductImage::where('rental_product_id', $kedua->id)->get();
        $this->assertCount(2, $fotoKedua);
        foreach ($fotoKedua as $gambar) {
            Storage::disk('public')->assertExists($gambar->path);
        }
        $this->assertSame(175000, (int) $kedua->base_price);
    }

    public function test_impor_bisa_diulang_tanpa_menggandakan_apa_pun(): void
    {
        $manifest = $this->manifest(
            "berkas,kategori,nama,harga,satuan,stok\n"
            ."Wisuda/papan-wisuda-01.png,Wisuda,Papan Wisuda Akrilik,225000,day,3\n"
        );

        $this->importer($manifest)->jalankan(false, function (string $baris) {});
        $kedua = $this->importer($manifest)->jalankan(false, function (string $baris) {});

        $this->assertSame(1, $kedua['ringkasan']['diperbarui']);
        $this->assertSame(0, $kedua['ringkasan']['baru']);
        $this->assertSame(0, $kedua['ringkasan']['foto'], 'Path foto tujuan sama, jadi tidak disalin ulang.');
        $this->assertSame(1, RentalCategory::count());
        $this->assertSame(1, RentalProduct::count());
        $this->assertSame(1, RentalProductImage::count());
    }

    public function test_dry_run_tidak_menulis_apa_pun(): void
    {
        $manifest = $this->manifest(
            "berkas,kategori,nama,harga\n"
            ."Wisuda/papan-wisuda-01.png,Wisuda,Papan Wisuda Akrilik,225000\n"
        );

        $catatan = [];
        $hasil = $this->importer($manifest)->jalankan(true, function (string $teks) use (&$catatan) {
            $catatan[] = $teks;
        });

        $this->assertSame(1, $hasil['ringkasan']['baru']);
        $this->assertSame(0, RentalCategory::count());
        $this->assertSame(0, RentalProduct::count());
        $this->assertSame(0, RentalProductImage::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertCount(1, $catatan);
        $this->assertStringStartsWith('[baru] Papan Wisuda Akrilik', $catatan[0]);
    }

    public function test_baris_tanpa_harga_ditolak_dengan_nomor_baris(): void
    {
        $manifest = $this->manifest(
            "berkas,kategori,nama,harga\n"
            ."Wisuda/papan-wisuda-01.png,Wisuda,Papan Wisuda Akrilik,\n"
        );

        $rencana = $this->importer($manifest)->rencana($manifest);

        $this->assertNotSame([], $rencana['galat']);
        $this->assertStringContainsString('baris 2', $rencana['galat'][0]);
        $this->assertStringContainsString('harga belum diisi', $rencana['galat'][0]);
    }

    public function test_foto_yang_hilang_dilaporkan_bukan_diam_diam(): void
    {
        $manifest = $this->manifest(
            "berkas,kategori,nama,harga\n"
            ."Wisuda/tidak-ada.png,Wisuda,Papan Hilang,100000\n"
        );

        $rencana = $this->importer($manifest)->rencana($manifest);

        $this->assertStringContainsString('tidak ditemukan', implode(' ', $rencana['galat']));
    }

    /** Produk yang seluruh fotonya terikat warna tidak punya kolom `berkas`.
     *  Dulu validator menolaknya sebagai "tidak ada berkas foto" sehingga
     *  delapan baris katalog Berkah Kreatif gagal sebelum apa pun ditulis. */
    public function test_baris_dengan_foto_hanya_di_varian_tetap_diterima(): void
    {
        $manifest = $this->manifest(
            "kategori,nama,harga,satuan,varian,stok_varian\n"
            ."Wisuda,Papan Wisuda Akrilik,225000,day,"
            ."Merah:#c0392b=Wisuda/papan-wisuda-01.png;Biru:#1f6feb=Wisuda/papan-wisuda-02.png,2|3\n"
        );

        $rencana = $this->importer($manifest)->rencana($manifest);

        $this->assertSame([], $rencana['galat']);
        $this->assertSame([], $rencana['baris'][0]['berkas']);
        $this->assertCount(2, $rencana['baris'][0]['varian']);

        $this->importer($manifest)->jalankan(false, function (string $teks) {});

        $produk = RentalProduct::firstOrFail();
        $this->assertSame(5, (int) $produk->stock);
        $this->assertSame(2, RentalProductImage::where('rental_product_id', $produk->id)->count());
        $this->assertSame(2, RentalProductVariant::where('rental_product_id', $produk->id)->count());
    }

    public function test_foto_warna_yang_hilang_dilaporkan_dengan_nama_warnanya(): void
    {
        $manifest = $this->manifest(
            "kategori,nama,harga,satuan,varian\n"
            ."Wisuda,Papan Wisuda Akrilik,225000,day,Merah:#c0392b=Wisuda/tidak-ada.png\n"
        );

        $galat = implode(' ', $this->importer($manifest)->rencana($manifest)['galat']);

        $this->assertStringContainsString('warna Merah', $galat);
        $this->assertStringContainsString('tidak ditemukan', $galat);
    }

    public function test_tanpa_manifest_setiap_foto_menjadi_produk_dengan_kategori_dari_subfolder(): void
    {
        // Dua nama asli (papan-wisuda-01/02) dinormalisasi ke nama yang sama.
        // Untuk uji satu foto satu produk, gunakan nama produk yang berbeda.
        rename($this->akar.'/Wisuda/papan-wisuda-02.png', $this->akar.'/Wisuda/papan-melati-02.png');
        $importer = $this->importer(null, ['harga' => 150000]);
        $hasil = $importer->jalankan(false, function (string $baris) {});

        $this->assertSame(3, $hasil['ringkasan']['baru']);
        $this->assertSame(3, $hasil['ringkasan']['foto']);
        $this->assertSame(3, RentalProduct::count());
        $this->assertSame(2, RentalCategory::count(), 'Wisuda dan Acara.');
        $this->assertTrue(RentalProduct::where('name', 'Papan Wisuda')->exists());
        $this->assertTrue(RentalProduct::where('name', 'Papan Melati')->exists());
        $ulang = $importer->jalankan(false, function (string $baris) {});
        $this->assertSame(0, $ulang['ringkasan']['baru']);
        $this->assertSame(3, $ulang['ringkasan']['diperbarui']);
        $this->assertSame(0, $ulang['ringkasan']['foto']);
        $this->assertSame(3, RentalProduct::count());
    }

    public function test_tanpa_manifest_nama_bertabrakan_ditolak_sebelum_ada_data_tersimpan(): void
    {
        $importer = $this->importer(null, ['harga' => 150000]);
        try {
            $importer->jalankan(false, function (string $baris) {});
            $this->fail('Dua foto dengan nama produk sama harus ditolak.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Papan Wisuda', $e->getMessage());
            $this->assertStringContainsString('--template', $e->getMessage());
        }
        $this->assertSame(0, RentalCategory::count());
        $this->assertSame(0, RentalProduct::count());
        $this->assertSame(0, RentalProductImage::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_stok_varian_membagi_stok_per_warna_lalu_menjumlahkannya(): void
    {
        $manifest = $this->manifest(
            "berkas,kategori,nama,harga,satuan,stok,varian,stok_varian\n"
            ."Wisuda/papan-wisuda-01.png,Wisuda,Papan Wisuda Akrilik,225000,day,99,Merah:#c0392b;Biru:#1f6feb,2|4\n"
        );

        $this->importer($manifest)->jalankan(false, function (string $teks) {});

        $produk = RentalProduct::firstOrFail();

        $this->assertSame(6, (int) $produk->stock, 'Stok produk = jumlah stok warna, bukan angka kolom stok.');
        $this->assertSame(2, (int) RentalProductVariant::where('name', 'Merah')->value('stock'));
        $this->assertSame(4, (int) RentalProductVariant::where('name', 'Biru')->value('stock'));
    }

    public function test_replace_membersihkan_galeri_lama(): void
    {
        $pertama = $this->manifest(
            "berkas,kategori,nama,harga\n"
            ."Wisuda/papan-wisuda-01.png,Wisuda,Papan Wisuda Akrilik,225000\n"
        );
        $this->importer($pertama)->jalankan(false, function (string $baris) {});

        $produk = RentalProduct::firstOrFail();
        $fotoLama = RentalProductImage::firstOrFail()->path;

        $kedua = $this->manifest(
            "berkas,kategori,nama,harga\n"
            ."Wisuda/papan-wisuda-02.png,Wisuda,Papan Wisuda Akrilik,225000\n"
        );
        $this->importer($kedua, ['replace' => true])->jalankan(false, function (string $baris) {});

        $this->assertSame(1, RentalProductImage::where('rental_product_id', $produk->id)->count());
        Storage::disk('public')->assertMissing($fotoLama);
        $this->assertTrue(RentalProductImage::where('rental_product_id', $produk->id)->first()->path !== $fotoLama);
    }
}
