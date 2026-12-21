<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Set HTTP security headers untuk semua response web.
 *
 * Tujuan masing-masing:
 *  - X-Content-Type-Options: nosniff — browser gak boleh ngira-ngira
 *    MIME type, mencegah MIME confusion attack (mis. .jpg di-render
 *    sebagai HTML/JS karena content-nya kelihatan begitu).
 *
 *  - X-Frame-Options: DENY — mencegah clickjacking. Halaman SIMALUN
 *    tidak punya use case di-embed di iframe situs lain.
 *
 *  - Referrer-Policy: strict-origin-when-cross-origin — saat user klik
 *    link keluar (mis. ke maps.app.goo.gl), cuma origin yang dikirim,
 *    bukan path lengkap dengan order_code dll.
 *
 *  - Permissions-Policy: matikan API browser yang gak dipakai (camera,
 *    microphone, geolocation). Mengurangi attack surface kalau ada
 *    XSS yang lolos.
 *
 *  - Strict-Transport-Security — hanya dikirim pada respons HTTPS. Tanpa
 *    HSTS, kunjungan pertama lewat http:// masih bisa disadap sebelum
 *    dialihkan; header ini menyuruh browser langsung memakai https untuk
 *    setahun ke depan. `includeSubDomains` sengaja tidak dipakai karena
 *    subdomain lain (mis. webmail di domain yang sama) belum tentu HTTPS.
 *
 *  - X-XSS-Protection: 0 — sengaja di-disable. Filter XSS lawas browser
 *    sekarang jadi vektor serangan tambahan (XS-Leaks). Kita andalkan
 *    Blade auto-escape + SanitizeInput middleware + CSP via nginx kalau
 *    perlu di production.
 *
 * CSP TIDAK dipasang di sini — terlalu disruptif untuk inline <style>
 * yang banyak dipakai role views. Pasang di reverse proxy (nginx)
 * dengan nonce-based supaya bisa digarap incremental.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        // Tautan apresiasi, reset, dan izin demo mengandung token: jangan
        // kirim URL sebagai referrer, termasuk ke aset di origin yang sama.
        $response->headers->set('Referrer-Policy', $request->routeIs('rental.likes.public', 'rental.order.like', 'password.reset', 'rental.demo.secure.*')
            ? 'no-referrer'
            : 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('X-XSS-Protection', '0');

        // HSTS hanya bermakna di koneksi HTTPS; browser mengabaikannya kalau
        // dikirim lewat http, tetapi mengirimnya di http juga membingungkan
        // saat diperiksa dengan curl. Karena itu syaratnya eksplisit.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // Kurangi penyimpanan respons terautentikasi, token reset, dan
        // respons tautan apresiasi dan demo (termasuk tamu) di cache HTTP.
        // no-store bukan jaminan tampilan lama tak dipulihkan dari bfcache.
        if (Auth::check() || $request->routeIs('password.reset', 'rental.likes.public', 'rental.order.like', 'rental.demo.secure.*')) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        return $response;
    }
}
