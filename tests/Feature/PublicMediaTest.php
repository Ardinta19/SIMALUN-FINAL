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
}

