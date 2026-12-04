<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

/**
 * Login "Sign in with Google" — mode SIGN-IN ONLY (paling aman).
 *
 * Prinsip:
 *  - TIDAK membuat akun baru lewat Google. User harus sudah terdaftar
 *    (customer daftar lewat form; admin dibuat via `user:create`).
 *  - Role SELALU diambil dari record yang sudah ada di DB, tidak pernah
 *    dari Google — tidak ada celah privilege escalation.
 *  - Pencocokan via google_id, lalu fallback ke email Google yang sudah
 *    terverifikasi. Kalau tidak ketemu → ditolak.
 *  - Gating is_active tetap berlaku (sama seperti login biasa).
 */
class GoogleAuthController extends Controller
{
    /**
     * Arahkan user ke halaman pemilihan akun Google.
     */
    public function redirect()
    {
        return Socialite::driver('google')
            ->scopes(['openid', 'profile', 'email'])
            ->redirect();
    }

    /**
     * Tangani callback dari Google.
     */
    public function callback()
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            // Jangan melewati pemeriksaan state: sesi dan callback harus cocok.
            return redirect()->route('login')->withErrors([
                'google' => 'Sesi masuk Google tidak cocok atau sudah berakhir. Mulai lagi dari halaman ini dan gunakan alamat situs yang sama.',
            ]);
        } catch (\Throwable $e) {
            // Jangan catat pesan exception, request, respons, atau URL: semuanya
            // bisa mengandung kredensial OAuth. Hanya kode numerik untuk diagnosis.
            $diagnosis = ['exception_class' => get_class($e), 'http_status' => null, 'curl_errno' => null];
            if ($e instanceof RequestException || $e instanceof ConnectException) {
                $errno = $e->getHandlerContext()['errno'] ?? null;
                $diagnosis['curl_errno'] = is_int($errno) ? $errno : null;
            }
            if ($e instanceof RequestException && $e->hasResponse()) {
                $diagnosis['http_status'] = $e->getResponse()->getStatusCode();
            }
            Log::warning('Callback masuk Google gagal', $diagnosis);

            return redirect()->route('login')->withErrors([
                'google' => 'Gagal masuk dengan Google. Login mungkin dibatalkan atau terjadi masalah saat menghubungi Google. Silakan coba lagi.',
            ]);
        }

        $email = strtolower((string) $googleUser->getEmail());
        $googleId = (string) $googleUser->getId();

        if ($email === '' || $googleId === '') {
            return redirect()->route('login')->withErrors([
                'google' => 'Data akun dari Google tidak lengkap. Silakan coba lagi.',
            ]);
        }

        // Hanya terima email yang sudah diverifikasi Google.
        $emailVerified = $googleUser->user['email_verified'] ?? false;
        if ($emailVerified !== true) {
            return redirect()->route('login')->withErrors([
                'google' => 'Email Google kamu belum terverifikasi.',
            ]);
        }

        // Cari akun: utamakan google_id yang sudah tertaut, lalu email.
        $user = User::where('google_id', $googleId)->first()
            ?? User::where('email', $email)->first();

        // SIGN-IN ONLY: tidak ada akun → tolak, jangan buat baru.
        if (! $user) {
            return redirect()->route('login')->withErrors([
                'google' => 'Akun dengan email ini belum terdaftar. Silakan daftar terlebih dahulu.',
            ]);
        }

        // Email yang kini sama tidak boleh mengambil alih akun yang sudah
        // ditautkan ke subjek Google lain.
        if ($user->google_id !== null && $user->google_id !== $googleId) {
            return redirect()->route('login')->withErrors([
                'google' => 'Akun ini sudah terhubung dengan akun Google lain. Silakan masuk dengan metode yang sebelumnya digunakan.',
            ]);
        }

        // Akun nonaktif tidak boleh masuk (sama seperti login biasa).
        if (! $user->is_active) {
            return redirect()->route('login')->withErrors([
                'google' => 'Akun kamu sedang dinonaktifkan. Silakan hubungi admin.',
            ]);
        }

        // Tautkan hanya jika masih kosong. Callback lain tidak boleh menimpa
        // tautan yang dibuat bersamaan oleh subjek Google yang berbeda.
        // `email_verified_at` ikut diisi: Google sudah membuktikan bahwa akun
        // itu benar pemilik alamat email tersebut, dan kolom ini sebelumnya
        // selalu kosong karena pendaftaran lokal tidak memverifikasi email.
        if ($user->google_id === null) {
            $tautan = ['google_id' => $googleId];
            if ($user->email_verified_at === null) {
                $tautan['email_verified_at'] = now();
            }

            User::whereKey($user->id)->whereNull('google_id')->update($tautan);
            $user->refresh();
            if ($user->google_id !== $googleId || ! $user->is_active) {
                return redirect()->route('login')->withErrors([
                    'google' => 'Akun tidak dapat ditautkan. Silakan masuk dengan metode yang sebelumnya digunakan.',
                ]);
            }
        }

        Auth::login($user, remember: true);
        request()->session()->regenerate();

        return $this->redirectByRole($user->role);
    }

    /**
     * Redirect ke dashboard sesuai role (selaras dengan LoginController).
     */
    private function redirectByRole(string $role)
    {
        $fallback = match ($role) {
            'admin' => route('dashboard.admin'),
            default => route('customer.dashboard'),
        };

        return redirect()->intended($fallback);
    }
}
