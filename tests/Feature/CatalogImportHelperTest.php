<?php

namespace Tests\Feature;

use App\Support\CatalogImport;
use App\Support\CatalogImporter;
use Tests\TestCase;

/**
 * Aturan penamaan dan pembacaan manifest impor katalog.
 *
 * Semua yang diuji di sini murni berkas teks — tanpa basis data, tanpa Storage —
 * jadi tes ini juga berjalan di lingkungan yang tidak punya MySQL (harness).
 * Perilaku DB-nya diuji terpisah di CatalogImportTest.
 */
class CatalogImportHelperTest extends TestCase
{
    public function test_nama_produk_ditebak_dari_nama_berkas(): void
    {
        $this->assertSame('Papan Wisuda Merah', CatalogImport::judul('/foto/Wisuda/papan-wisuda-merah-02.jpg'));
        $this->assertSame('Bunga Meja', CatalogImport::judul('bunga_meja.png'));
        $this->assertSame('Tanpa Nama', CatalogImport::judul('---.jpg'));
    }

    public function test_subfolder_menjadi_kategori(): void
    {
        $this->assertSame('Wisuda', CatalogImport::kategoriDari('Wisuda/papan.jpg'));
        $this->assertNull(CatalogImport::kategoriDari('papan.jpg'));
    }

    public function test_manifest_dengan_header_dibaca_per_kolom(): void
    {
        $csv = "berkas,kategori,nama,ukuran,deskripsi,harga,satuan,stok,varian\n"
            ."a.jpg,Wisuda,Papan Wisuda A,60x120,Deskripsi,225000,day,3,Merah:#85092d;Biru:#1f6feb\n"
            ."b.jpg,Wisuda,Papan Wisuda B,,,Rp 1.250.000,hari,1,\n";

        $baris = CatalogImport::bacaManifest($csv);

        $this->assertCount(2, $baris);
        $this->assertSame('Papan Wisuda A', $baris[0]['nama']);
        $this->assertSame(225000, CatalogImport::harga($baris[0]['harga']));
        $this->assertSame(1250000, CatalogImport::harga($baris[1]['harga']), 'Titik ribuan dari Excel harus diabaikan.');
        $this->assertSame('day', CatalogImport::satuan($baris[1]['satuan']));
        $this->assertSame(3, (int) $baris[0]['stok']);
    }

    public function test_manifest_tanpa_header_dibaca_menurut_urutan_kolom(): void
    {
        $baris = CatalogImport::bacaManifest("c.jpg\n");

        $this->assertCount(1, $baris);
        $this->assertSame('c.jpg', $baris[0]['berkas']);
        $this->assertSame('', $baris[0]['nama']);
    }

    public function test_kolom_stok_varian_terbaca_sejajar_dengan_varian(): void
    {
        $baris = CatalogImport::bacaManifest(
            "berkas,kategori,nama,harga,varian,stok_varian\n"
            ."a.jpg,Wisuda,Papan A,225000,Merah:#c0392b;Biru:#1f6feb,2|4\n"
        );

        $this->assertSame('2|4', $baris[0]['stok_varian']);
        $this->assertCount(2, CatalogImport::varian($baris[0]['varian']));
        $this->assertSame(['2', '4'], explode('|', $baris[0]['stok_varian']));
    }

    public function test_pemisah_titik_koma_dikenali_otomatis(): void
    {
        $baris = CatalogImport::bacaManifest("berkas;kategori;nama;harga\nx.jpg;Acara;Papan Acara;300000\n");

        $this->assertSame('Acara', $baris[0]['kategori']);
        $this->assertSame('Papan Acara', $baris[0]['nama']);
        $this->assertSame(300000, CatalogImport::harga($baris[0]['harga']));
    }

    public function test_varian_dibaca_dari_teks_satu_kolom(): void
    {
        $varian = CatalogImport::varian('Merah:#C0392B;Biru:#1f6feb=foto-biru.jpg;Emas');

        $this->assertCount(3, $varian);
        $this->assertSame('#c0392b', $varian[0]['color'], 'Kode warna dinormalkan ke huruf kecil.');
        $this->assertSame('foto-biru.jpg', $varian[1]['berkas']);
        $this->assertNull($varian[2]['berkas']);
        $this->assertSame('#85092d', $varian[2]['color'], 'Tanpa kode warna, dipakai warna merek.');
    }

    public function test_harga_dan_satuan_yang_tidak_dikenal_ditolak(): void
    {
        $this->assertNull(CatalogImport::harga(''));
        $this->assertNull(CatalogImport::harga('hubungi kami'));
        $this->assertSame('event', CatalogImport::satuan('Acara'));
        $this->assertSame('day', CatalogImport::satuan('per hari'));
        $this->assertNull(CatalogImport::satuan('mingguan'));
    }

    public function test_slug_aman_untuk_nama_berkas(): void
    {
        $this->assertSame('papan-wisuda-merah', CatalogImport::slug('Papan Wisuda — Merah!'));
        $this->assertSame('foto', CatalogImport::slug('***'));
    }

    public function test_pindai_folder_hanya_mengambil_gambar(): void
    {
        $akar = sys_get_temp_dir().DIRECTORY_SEPARATOR.'uji-katalog-'.getmypid();
        @mkdir($akar.DIRECTORY_SEPARATOR.'Wisuda', 0777, true);
        file_put_contents($akar.DIRECTORY_SEPARATOR.'Wisuda'.DIRECTORY_SEPARATOR.'papan-a.jpg', 'x');
        file_put_contents($akar.DIRECTORY_SEPARATOR.'catatan.txt', 'x');

        try {
            $gambar = CatalogImport::gambar($akar);

            $this->assertCount(1, $gambar);
            $this->assertSame('Wisuda/papan-a.jpg', CatalogImport::relatif($gambar[0], $akar));

            $template = CatalogImport::template($gambar, $akar);
            $baris = array_values(array_filter(explode("\n", $template)));

            $this->assertSame(implode(',', CatalogImport::KOLOM), $baris[0]);
            $this->assertCount(2, $baris);
            $this->assertStringContainsString('Wisuda/papan-a.jpg,Wisuda,Papan A,', $baris[1]);
        } finally {
            @unlink($akar.DIRECTORY_SEPARATOR.'Wisuda'.DIRECTORY_SEPARATOR.'papan-a.jpg');
            @unlink($akar.DIRECTORY_SEPARATOR.'catatan.txt');
            @rmdir($akar.DIRECTORY_SEPARATOR.'Wisuda');
            @rmdir($akar);
        }
    }
    public function test_rencana_menolak_benturan_nama_dengan_petunjuk_yang_tepat(): void
    {
        $akar = sys_get_temp_dir().DIRECTORY_SEPARATOR.'uji-benturan-'.getmypid().'-'.uniqid();
        mkdir($akar.DIRECTORY_SEPARATOR.'Wisuda', 0777, true);
        $pertama = $akar.'/Wisuda/papan-wisuda-01.png';
        $kedua = $akar.'/Wisuda/papan-wisuda-02.png';
        $unik = $akar.'/Wisuda/papan-melati-02.png';
        $csv = $akar.'/katalog.csv';
        file_put_contents($pertama, 'x');
        file_put_contents($kedua, 'x');

        try {
            $importer = new CatalogImporter($akar, ['harga' => 150000]);
            $rencana = $importer->rencana();
            $this->assertCount(2, $rencana['baris']);
            $this->assertCount(1, $rencana['galat']);
            $this->assertStringContainsString('Papan Wisuda', $rencana['galat'][0]);
            $this->assertStringContainsString('--template', $rencana['galat'][0]);

            file_put_contents($csv, "berkas,kategori,nama,harga\nWisuda/papan-wisuda-01.png,Wisuda,Sama,150000\nWisuda/papan-wisuda-02.png,Wisuda,Sama,150000\n");
            $saranCsv = $importer->rencana($csv)['galat'];
            $this->assertCount(1, $saranCsv);
            $this->assertStringContainsString('Beri nama berbeda di CSV', $saranCsv[0]);

            rename($kedua, $unik);
            $rencana = $importer->rencana();
            $this->assertSame([], $rencana['galat']);
            $this->assertCount(2, $rencana['baris']);
        } finally {
            @unlink($pertama); @unlink($kedua); @unlink($unik); @unlink($csv);
            @rmdir($akar.DIRECTORY_SEPARATOR.'Wisuda'); @rmdir($akar);
        }
    }

}
