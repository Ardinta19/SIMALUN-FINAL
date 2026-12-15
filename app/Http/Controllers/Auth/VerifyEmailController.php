<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class VerifyEmailController extends Controller
{
    /**
     * Mark the authenticated user's email address as verified.
     */
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        // EmailVerificationRequest memeriksa hash pada model yang sudah dimuat.
        // Perubahan email dapat terjadi sesudah pemeriksaan itu; baca ulang dan
        // cocokkan di bawah kunci yang sama dengan perubahan email profil.
        $verified = DB::transaction(function () use ($request) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->getKey());
            $email = $user->getEmailForVerification();
            abort_unless(is_string($email) && $email !== ''
                && hash_equals(sha1($email), (string) $request->route('hash')), 403);

            if ($user->hasVerifiedEmail() || ! $user->markEmailAsVerified()) {
                return null;
            }

            return $user;
        });

        if ($verified) event(new Verified($verified));

        return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
    }
}
