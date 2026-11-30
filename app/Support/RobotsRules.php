<?php

namespace App\Support;

/**
 * Isi `robots.txt` dalam satu tempat.
 *
 * Sebelumnya berkas ini statis di `public/`. Akibatnya direktif `Sitemap:`
 * tidak bisa diisi: berkas statis tidak tahu domain mana yang sedang dipakai
 * (localhost saat uji, domain toko saat produksi) dan direktif itu menuntut
 * alamat absolut. Komentarnya pun hanya menyuruh pemilik toko menambahkannya
 * sendiri sambil menyalin berkas — pekerjaan manual yang mudah terlupa,
 * padahal tanpa baris itu Google harus menebak lokasi peta situs.
 *
 * Sekarang isinya disusun per permintaan, jadi alamatnya selalu mengikuti
 * `APP_URL` yang sedang berjalan. `CheckSitemap` membaca daftar larangan dari
 * sini juga, bukan dari berkas, supaya aturan dan pemeriksanya tidak pernah
 * berbeda.
 */
final class RobotsRules
{
    /**
     * Awalan jalur yang tidak boleh dirayapi.
     *
     * Area akun dan panel admin memuat data pelanggan. Tautan berbagi
     * `/apresiasi/{token}` bisa dibuka tanpa masuk, jadi ia wajib ditutup:
     * bila terindeks, nama penerima dan foto acara muncul di hasil pencarian.
     */
    public const DISALLOW = [
        '/admin',
        '/dashboard',
        '/customer',
        '/profile',
        '/addresses',
        '/notifications',
        '/pengaturan-pembayaran-sewa',
        '/keranjang',
        '/checkout',
        '/pesanan',
        '/sewa',
        '/ringkasan-sewa',
        '/pembayaran-sewa',
        '/preview-desain',
        '/referensi-pesanan',
        '/apresiasi',
        '/login',
        '/masuk',
        '/register',
        '/daftar',
        '/forgot-password',
        '/reset-password',
        '/confirm-password',
        '/verify-email',
    ];

    /** @return array<int, string> */
    public static function disallow(): array
    {
        return self::DISALLOW;
    }

    /** Isi berkas `robots.txt`, lengkap dengan alamat peta situs absolut. */
    public static function body(string $sitemapUrl): string
    {
        $baris = [
            '# Berkah Kreatif — SIMALUN',
            '# Etalase (katalog) terbuka untuk mesin pencari; area akun, halaman pesanan,',
            '# dan panel admin memuat data pelanggan sehingga tidak boleh dirayapi.',
            '#',
            '# Tautan berbagi `/apresiasi/{token}` bisa dibuka tanpa masuk, jadi tautan itu',
            '# wajib ditutup juga: bila terindeks, nama penerima dan foto acara pelanggan',
            '# akan muncul di hasil pencarian.',
            '',
            'User-agent: *',
            'Allow: /',
            '',
            '# Panel admin dan area akun',
        ];

        foreach (self::DISALLOW as $jalur) {
            $baris[] = 'Disallow: '.$jalur;
        }

        $baris[] = '';
        $baris[] = '# Peta situs berisi etalase dan papan yang aktif saja. Alamatnya absolut';
        $baris[] = '# karena direktif `Sitemap:` menuntut begitu — disusun dari APP_URL.';
        $baris[] = 'Sitemap: '.$sitemapUrl;

        return implode("\n", $baris)."\n";
    }
}
