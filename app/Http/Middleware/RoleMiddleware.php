<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batasi rute berdasarkan peran akun: `role:admin` atau `role:customer`.
 *
 * Aturan yang dijaga di sini:
 *
 *  1. Tamu selalu diarahkan ke halaman masuk, bukan 403 — mereka bisa saja
 *     membuka tautan lama dari bookmark atau dari pesan WhatsApp.
 *  2. Peran yang salah dibelokkan ke dasbor perannya sendiri, disertai pesan
 *     supaya tidak terasa seperti tautan rusak. Tidak ada data yang dikirim
 *     lebih dulu: `$next` hanya dipanggil bila peran cocok, jadi pelanggan
 *     tidak pernah menyentuh controller admin — termasuk untuk POST/PUT/DELETE.
 *  3. Permintaan JSON/API dijawab 403 (bukan 302) supaya klien tidak
 *     menganggap permintaan tulisnya berhasil.
 *  4. Beberapa peran boleh diizinkan sekaligus: `role:admin,customer`.
 */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $izin = $this->izin($roles);

        if (! Auth::check()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Silakan masuk terlebih dahulu.'], 401);
            }

            return redirect()->route('login')->with('error', 'Silakan masuk terlebih dahulu.');
        }

        $peranAkun = (string) Auth::user()->role;

        // Rute tanpa daftar peran (salah tulis di routes/web.php) tidak dibuka
        // untuk siapa pun — lebih baik tertutup daripada bocor.
        if ($izin !== [] && in_array($peranAkun, $izin, true)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Halaman ini hanya untuk '.implode(' atau ', $izin).'.',
            ], 403);
        }

        $pesan = $peranAkun === 'admin'
            ? 'Halaman itu khusus pelanggan.'
            : 'Halaman itu khusus admin. Kamu sedang masuk sebagai pelanggan.';

        return match ($peranAkun) {
            'admin' => redirect()->route('dashboard.admin')->with('error', $pesan),
            default => redirect()->route('customer.dashboard')->with('error', $pesan),
        };
    }

    /**
     * @param  array<int, string>  $roles
     * @return array<int, string>
     */
    private function izin(array $roles): array
    {
        $hasil = [];

        foreach ($roles as $satu) {
            foreach (explode(',', (string) $satu) as $peran) {
                $peran = trim($peran);

                if ($peran !== '') {
                    $hasil[] = $peran;
                }
            }
        }

        return array_values(array_unique($hasil));
    }
}
