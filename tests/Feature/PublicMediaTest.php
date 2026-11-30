<?php

namespace Tests\Feature;

use App\Support\PublicMedia;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Penilaian "tautan storage siap" tidak boleh bergantung pada `is_dir()` atau
 * `is_link()` pada tautannya sendiri.
 *
 * Di Windows keduanya pernah menjawab false untuk symlink yang sehat, sehingga
 * `media:check` menyebutnya "berkas lain" dan panel katalog memberi tahu admin
 * bahwa foto belum tertaut padahal semuanya baik. Patokannya sekarang
 * `realpath()` — dan tes ini mengunci sifat itu.
 */
class PublicMediaTest extends TestCase
{
    public function test_tautan_siap_sejalan_dengan_realpath(): void
    {
        $nyata = realpath(public_path('storage'));
        $seharusnya = realpath(storage_path('app/public'));

        $harapan = $nyata !== false && $seharusnya !== false && $nyata === $seharusnya;

        $this->assertSame($harapan, PublicMedia::tautanSiap());
    }

    public function test_tautan_seharusnya_menunjuk_folder_unggahan_yang_ada(): void
    {
        $this->assertDirectoryExists(PublicMedia::tautanSeharusnya());
        $this->assertSame(realpath(storage_path('app/public')), PublicMedia::tautanSeharusnya());
    }

    public function test_tautan_nyata_null_bila_belum_dibuat(): void
    {
        if (file_exists(public_path('storage'))) {
            $this->assertNotNull(PublicMedia::tautanNyata());

            return;
        }

        $this->assertNull(PublicMedia::tautanNyata());
    }

    public function test_url_null_untuk_berkas_yang_tidak_ada(): void
    {
        Storage::fake('public');

        $this->assertNull(PublicMedia::url(null));
        $this->assertNull(PublicMedia::url(''));
        $this->assertNull(PublicMedia::url('catalog/url-tidak-ada.jpg'));

        Storage::disk('public')->put('catalog/url-ada.jpg', 'x');

        $this->assertStringEndsWith('/storage/catalog/url-ada.jpg', (string) PublicMedia::url('catalog/url-ada.jpg'));
    }

    private function folderSementara(string $nama): string
    {
        $jalur = sys_get_temp_dir().DIRECTORY_SEPARATOR.'berkah-'.$nama.'-'.uniqid();
        mkdir($jalur, 0777, true);

        return $jalur;
    }

    /** Skenario "belum ada" bisa diuji tanpa menyentuh public/storage. */
    public function test_nilai_tautan_belum_ada(): void
    {
        $putusan = PublicMedia::nilaiTautan(sys_get_temp_dir().DIRECTORY_SEPARATOR.'tidak-ada-'.uniqid(), sys_get_temp_dir());

        $this->assertSame('belum-ada', $putusan['status']);
        $this->assertNull($putusan['nyata']);
    }

    public function test_nilai_tautan_siap_bila_menunjuk_folder_yang_sama(): void
    {
        $folder = $this->folderSementara('siap');

        $this->assertSame('siap', PublicMedia::nilaiTautan($folder, $folder)['status']);

        rmdir($folder);
    }

    public function test_nilai_tautan_salah_tujuan(): void
    {
        $a = $this->folderSementara('a');
        $b = $this->folderSementara('b');

        $this->assertSame('salah-tujuan', PublicMedia::nilaiTautan($a, $b)['status']);

        rmdir($a);
        rmdir($b);
    }

    public function test_nilai_tautan_bukan_folder(): void
    {
        $berkas = (string) tempnam(sys_get_temp_dir(), 'berkah-berkas-');

        $this->assertSame('bukan-folder', PublicMedia::nilaiTautan($berkas, sys_get_temp_dir())['status']);

        unlink($berkas);
    }
}

