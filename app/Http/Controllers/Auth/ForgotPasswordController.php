<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Timebox;

class ForgotPasswordController extends Controller
{
    public function showForm()
    {
        return view('auth.forgot-password');
    }

    public function sendLink(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        $email = strtolower(trim($validated['email']));
        $candidate = User::where('email', $email)->first();
        $delivery = null;

        if ($candidate) {
            DB::transaction(function () use ($candidate, $email, &$delivery) {
                // Gunakan kunci yang sama dengan perubahan email dan reset.
                // Email mungkin sudah berubah sejak pencarian awal.
                $locked = User::whereKey($candidate->getKey())->lockForUpdate()->first();
                if (! $locked || strtolower((string) $locked->email) !== $email) {
                    (new Timebox)->call(fn () => null, config('auth.timebox_duration', 200000));
                    return;
                }

                // Tetap gunakan broker agar jeda per akun dan pembuatan token
                // berlaku. Tunda pengiriman sampai transaksi ini selesai;
                // transaksi luar, bila ada, masih dapat melakukan rollback.
                Password::broker()->sendResetLink(['email' => $email], function ($user, $token) use (&$delivery) {
                    $delivery = [$user, $token];
                });
            });
        } else {
            (new Timebox)->call(fn () => null, config('auth.timebox_duration', 200000));
        }

        if ($delivery !== null) {
            [$user, $token] = $delivery;
            $user->sendPasswordResetNotification($token);
            // Broker tidak mengirim event ini bila memakai callback kustom.
            event(new PasswordResetLinkSent($user));
        }

        // Jangan membocorkan apakah email terdaftar atau sedang dibatasi.
        return back()->with('status', __('passwords.sent'));
    }
}
