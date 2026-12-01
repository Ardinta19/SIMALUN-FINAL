<?php

namespace Tests\Feature;

use App\Support\MigrationCheck;
use Tests\TestCase;

/**
 * Pemeriksa migrasi (`php artisan simalun:check-migrations`).
 *
 * Asalnya dari galat nyata di mesin pengembangan: tabel
 * `rental_product_images` belum dibuat karena `php artisan migrate` belum
 * dijalankan, dan halaman katalog publik langsung 500 dengan
 * "Base table or view not found". Halaman lain normal, sehingga gejalanya
 * terbaca seperti "katalog rusak" alih-alih "satu migrasi tertinggal".
 *
 * Bagian yang diuji di sini murni logika: membandingkan daftar dan membaca
 * nama tabel dari isi berkas migrasi. Perintah artisan-nya sendiri hanya
 * pembungkus yang menyentuh koneksi basis data.
 */
class MigrationCheckTest extends TestCase
{
    private function baca(string $relatif): string
    {
        return (string) file_get_contents(base_path($relatif));
    }

    public function test_migrasi_yang_belum_tercatat_dilaporkan(): void
    {
        $berkas = ['2026_11_22_000026_create_rental_product_variants', '2026_11_22_000028_create_rental_product_images'];
        $sudah = ['2026_11_22_000026_create_rental_product_variants'];

        $this->assertSame(
            ['2026_11_22_000028_create_rental_product_images'],
            MigrationCheck::belumJalan($berkas, $sudah)
        );
    }

    public function test_migrasi_yang_sudah_tercatat_tidak_dilaporkan(): void
    {
        $berkas = ['2026_11_22_000027_add_rental_unit_variant'];

        $this->assertSame([], MigrationCheck::belumJalan($berkas, $berkas));
        // Tercatat lebih banyak daripada berkas juga bukan masalah.
        $this->assertSame([], MigrationCheck::belumJalan([], ['lama']));
    }

    public function test_nama_tabel_dibaca_dari_isi_migrasi(): void
    {
        $galeri = $this->baca('database/migrations/2026_11_22_000028_create_rental_product_images.php');

        $this->assertSame(['rental_product_images'], MigrationCheck::tabelDibuat($galeri));
        // Migrasi pengubah kolom tidak membuat tabel, jadi tidak menyumbang apa pun.
        $this->assertSame([], MigrationCheck::tabelDibuat("Schema::table('rental_orders', function () {});"));
    }

    public function test_tabel_hilang_dilaporkan_tanpa_terpengaruh_awalan_basis_data(): void
    {
        $this->assertSame(
            ['rental_product_images'],
            MigrationCheck::tabelHilang(['rental_orders', 'rental_product_images'], ['rental_orders'])
        );
        $this->assertSame([], MigrationCheck::tabelHilang(['rental_orders'], ['rental_orders', 'sessions']));
    }

    public function test_perintah_artisan_terdaftar_dan_menyebut_perbaikannya(): void
    {
        $perintah = $this->baca('app/Console/Commands/CheckMigrations.php');

        $this->assertStringContainsString("protected \$signature = 'simalun:check-migrations'", $perintah);
        $this->assertStringContainsString('php artisan migrate', $perintah);
        // Pemeriksaan memakai isi migrasi, bukan daftar tabel yang ditulis tangan.
        $this->assertStringContainsString('MigrationCheck::tabelDibuat', $perintah);
        $this->assertStringContainsString('MigrationCheck::belumJalan', $perintah);
        $this->assertStringContainsString('Schema::getTableListing()', $perintah);
    }

    public function test_setiap_tabel_yang_dibuat_migrasi_memang_dibaca_dari_berkas(): void
    {
        // Penjaga: daftar tabel di perintah tidak boleh di-hardcode.
        $perintah = $this->baca('app/Console/Commands/CheckMigrations.php');

        $this->assertStringNotContainsString("'rental_product_images'", $perintah, 'Daftar tabel untuk diperiksa tidak boleh ditulis tangan.');
    }
}
