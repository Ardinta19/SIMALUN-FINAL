<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\Rules;

class ResetPasswordController extends Controller
{
    public function showForm(Request $request, string $token)
    {
        return view('auth.forgot-password', [
            'token' => $token,
            'email' => $request->email,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $pemilik = null;
        $credentials = $request->only('email', 'password', 'password_confirmation', 'token');
        $credentials['email'] = strtolower(trim($credentials['email']));

        // Pencarian awal tidak mengunci rentang indeks untuk email yang tidak
        // ada. Sebelum broker dipakai, baca ulang dan kunci akun berdasarkan ID.
        $candidate = User::where('email', $credentials['email'])->first();
        $invalidUser = fn () => (new Timebox)->call(fn () => Password::INVALID_USER, config('auth.timebox_duration', 200000));
        $status = $candidate ? DB::transaction(function () use ($candidate, $credentials, &$pemilik, $invalidUser) {
            $locked = User::whereKey($candidate->getKey())->lockForUpdate()->first();
            if (! $locked || strtolower((string) $locked->email) !== $credentials['email']) {
                return $invalidUser();
            }

            // Perubahan email juga mengunci baris ini sebelum membatalkan token;
            // dua reset tidak boleh sama-sama memakai token yang sudah diperiksa.
            return Password::reset($credentials, function ($user, $password) use (&$pemilik) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    // Pemulihan juga memutus penautan Google lama: tautan itu
                    // mungkin dibuat sebelum pemilik email mengambil alih akun.
                    'google_id' => null,
                    'remember_token' => Str::random(60),
                ])->save();
                $pemilik = $user;
            });
        }) : $invalidUser();

        if ($status === Password::PASSWORD_RESET) {
            if ($pemilik instanceof User) {
                // Beri tahu listener setelah transaksi reset berhasil. Jika
                // ada transaksi luar, commit akhirnya masih bergantung padanya.
                event(new PasswordReset($pemilik));
                $this->lupakanSesiLain($pemilik);
            }

            return redirect()->route('password.request')
                ->with('password_reset_success', true);
        }

        // Status INVALID_USER dan INVALID_TOKEN harus terlihat sama agar
        // percobaan token palsu tidak mengungkap email yang terdaftar.
        return back()->withErrors(['email' => __('passwords.token')]);
    }

    /**
     * Kata sandi biasanya direset justru karena akun diduga dibobol. Mengganti
     * kata sandi saja tidak memutus sesi yang sudah terbuka di perangkat lain,
     * jadi baris sesi milik pengguna itu dihapus. `remember_token` sudah
     * dirotasi di dalam transaksi reset, sehingga cookie "ingat saya" lama
     * juga tidak lagi berlaku.
     *
     * Hanya berlaku untuk driver `database`; driver lain (file, array, redis)
     * tidak punya tabel yang bisa disapu dengan cara ini.
     */
    private function lupakanSesiLain(User $user): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->delete();
    }
}
