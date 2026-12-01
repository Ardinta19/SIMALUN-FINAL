<?php

namespace App\Support;

/**
 * Pemeriksa migrasi: "apakah basis data sudah sepakat dengan kode?"
 *
 * Latar belakang nyata: tabel `rental_product_images` ditambahkan untuk galeri
 * foto, tetapi `php artisan migrate` belum dijalankan di mesin pengembangan.
 * Akibatnya halaman **katalog publik** — halaman pertama yang dibuka orang —
 * langsung 500:
 *
 *   SQLSTATE[42S02]: Base table or view not found: 1146 Table
 *   'berkah_preview_dev.rental_product_images' doesn't exist
 *
 * Halaman lain tetap normal, jadi gejalanya terlihat seperti "katalog rusak",
 * padahal yang tertinggal hanya satu langkah pemasangan. Kelas ini memisahkan
 * bagian yang bisa diuji tanpa basis data (membaca berkas migrasi, membandingkan
 * daftar) dari perintah artisan yang menyentuh koneksi.
 */
final class MigrationCheck
{
    /**
     * Nama migrasi yang belum tercatat di tabel `migrations`.
     *
     * @param  array<int, string>  $berkas  nama berkas tanpa `.php`
     * @param  array<int, string>  $sudahJalan  isi kolom `migration`
     * @return array<int, string> urut sesuai nama berkas
     */
    public static function belumJalan(array $berkas, array $sudahJalan): array
    {
        $tercatat = array_flip($sudahJalan);
        $belum = [];

        foreach ($berkas as $nama) {
            if (! isset($tercatat[$nama])) {
                $belum[] = $nama;
            }
        }

        sort($belum);

        return $belum;
    }

    /**
     * Nama tabel yang dibuat oleh isi berkas migrasi.
     *
     * @return array<int, string> unik, urut abjad
     */
    public static function tabelDibuat(string $isi): array
    {
        $tabel = [];

        if (preg_match_all('/Schema::create\(\s*[\'"]([a-z0-9_]+)[\'"]/i', $isi, $cocok)) {
            $tabel = $cocok[1];
        }

        $tabel = array_values(array_unique($tabel));
        sort($tabel);

        return $tabel;
    }

    /**
     * Tabel yang seharusnya ada tetapi tidak ditemukan di basis data.
     *
     * @param  array<int, string>  $seharusnya
     * @param  array<int, string>  $ada
     * @return array<int, string>
     */
    public static function tabelHilang(array $seharusnya, array $ada): array
    {
        $ada = array_flip($ada);
        $hilang = [];

        foreach ($seharusnya as $nama) {
            if (! isset($ada[$nama])) {
                $hilang[] = $nama;
            }
        }

        sort($hilang);

        return $hilang;
    }
}
