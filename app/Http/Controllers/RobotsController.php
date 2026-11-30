<?php

namespace App\Http\Controllers;

use App\Support\RobotsRules;
use Illuminate\Http\Response;

/**
 * `robots.txt` dilayani Laravel, bukan berkas statis di `public/`.
 *
 * Hanya begitu direktif `Sitemap:` bisa memuat alamat absolut yang benar:
 * localhost saat pengembangan, domain toko saat produksi. Berkas statis akan
 * menulis salah satu dari keduanya dan salah di tempat lain.
 */
class RobotsController extends Controller
{
    public function show(): Response
    {
        return response(
            RobotsRules::body(url('/sitemap.xml')),
            200,
            [
                'Content-Type' => 'text/plain; charset=UTF-8',
                // Perayap boleh menyimpannya sebentar; isinya hanya berubah
                // bila domain berubah.
                'Cache-Control' => 'public, max-age=3600',
            ]
        );
    }
}
