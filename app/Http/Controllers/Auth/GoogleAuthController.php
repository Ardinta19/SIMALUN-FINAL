<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LocalGoogleCallback;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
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
 *  - Login langsung hanya untuk google_id yang sudah tertaut. Penautan awal
 *    juga memerlukan kata sandi akun lokal, bukan sekadar email yang cocok.
 *  - Gating is_active tetap berlaku (sama seperti login biasa).
 */
class GoogleAuthController extends Controller
{
    /**
     * Arahkan user ke halaman pemilihan akun Google.
     */
    public function redirect()
    {
        $request = request();
        $request->session()->forget(['google_link_pending', 'google_local_callback']);
        $callback = $this->localCallback($request);
        $provider = Socialite::driver('google');
        if ($callback !== null) {
            $request->session()->put('google_local_callback', $callback);
            $provider->redirectUrl($callback);
        }

        return $provider->scopes(['openid', 'profile', 'email'])->redirect();
    }

    /**
     * Tangani callback dari Google.
     */
    public function callback()
    {
        $request = request();
        $callback = $this->localCallback($request);
        try {
            if ($callback !== null) {
                $expected = $request->session()->pull('google_local_callback');
                if (! is_string($expected) || ! hash_equals($expected, $callback)) {
                    throw new InvalidStateException;
                }
            }
            $provider = Socialite::driver('google');
            if ($callback !== null) $provider->redirectUrl($callback);
            $googleUser = $provider->user();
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

        if ($user->google_id === null) {
            // Pendaftaran lokal tidak memverifikasi kepemilikan email. Tanpa
            // bukti kata sandi lokal, pemilik Google bisa masuk ke akun yang
            // sebenarnya lebih dulu didaftarkan dan dikuasai orang lain.
            request()->session()->put('google_link_pending', [
                'user_id' => $user->id,
                'email' => $email,
                'google_id' => $googleId,
                'expires_at' => now()->addMinutes(5)->timestamp,
            ]);

            return redirect()->route('auth.google.confirm');
        }

        request()->session()->forget('google_link_pending');
        Auth::login($user, remember: true);
        request()->session()->regenerate();

        return $this->redirectByRole($user->role);
    }

    /** Dua asal yang dikonfigurasi secara eksplisit, hanya bila opt-in lokal. */
    private function localCallback(Request $request): ?string
    {
        if (! app()->environment(['local', 'testing']) || ! config('services.google.local_dual_origin', false)) {
            return null;
        }

        $callback = LocalGoogleCallback::resolve(
            $request,
            (string) config('app.url'),
            (string) config('services.google.local_loopback_callback'),
        );
        abort_if($callback === null, 404);

        return $callback;
    }

    /** Halaman ini hanya tersedia sesudah callback Google yang sah. */
    public function showConfirmation(Request $request)
    {
        $pending = $this->pendingLink($request);
        if ($pending === null) {
            return redirect()->route('login')->withErrors(['google' => 'Sesi penautan Google berakhir. Mulai lagi dari halaman masuk.']);
        }

        return response()->view('auth.google-confirm', ['email' => $pending['email']])
            ->header('Cache-Control', 'no-store, private');
    }

    public function confirmLink(Request $request)
    {
        $pending = $this->pendingLink($request);
        if ($pending === null) {
            return redirect()->route('login')->withErrors(['google' => 'Sesi penautan Google berakhir. Mulai lagi dari halaman masuk.']);
        }

        $data = $request->validate(['password' => ['required', 'string', 'max:1024']]);
        // Per akun selain throttle IP pada rute: pergantian alamat IP tidak
        // langsung mereset jumlah percobaan kata sandi untuk akun yang sama.
        $key = 'google-link:'.$pending['user_id'];
        // Hitung sebelum memeriksa hash agar permintaan bersamaan tidak semua
        // melewati pemeriksaan batas sebelum salah satunya dicatat.
        if (RateLimiter::increment($key, 60) > 5) {
            return back()->withErrors(['password' => 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.']);
        }

        try {
            $user = DB::transaction(function () use ($pending, $data) {
                $user = User::whereKey($pending['user_id'])->lockForUpdate()->first();
                if (! $user || ! $user->is_active
                    || strtolower((string) $user->email) !== $pending['email']
                    || ($user->google_id !== null && $user->google_id !== $pending['google_id'])
                    || ! Hash::check($data['password'], $user->password)) {
                    return null;
                }

                if ($user->google_id === null) {
                    $user->google_id = $pending['google_id'];
                    if ($user->email_verified_at === null) $user->email_verified_at = now();
                    $user->save();
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Subjek Google mungkin ditautkan akun lain secara bersamaan,
            // termasuk akun yang sudah dihapus secara lunak.
            $user = null;
        }

        if (! $user) {
            return back()->withErrors(['password' => 'Penautan tidak dapat dilanjutkan. Periksa kata sandi atau mulai lagi dari halaman masuk.']);
        }

        RateLimiter::clear($key);
        $request->session()->forget('google_link_pending');
        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return $this->redirectByRole($user->role);
    }

    /** @return array{user_id: int, email: string, google_id: string, expires_at: int}|null */
    private function pendingLink(Request $request): ?array
    {
        $pending = $request->session()->get('google_link_pending');
        if (! is_array($pending) || ! isset($pending['user_id'], $pending['email'], $pending['google_id'], $pending['expires_at'])
            || ! is_int($pending['user_id']) || ! is_string($pending['email']) || $pending['email'] === ''
            || ! is_string($pending['google_id']) || $pending['google_id'] === '' || ! is_int($pending['expires_at'])
            || $pending['expires_at'] <= now()->timestamp) {
            $request->session()->forget('google_link_pending');
            return null;
        }

        return $pending;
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
