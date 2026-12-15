<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['bail', 'required', 'string'],
            'password' => ['bail', 'required', 'string', Password::defaults(), 'confirmed'],
        ]);

        // Baca ulang di bawah kunci yang juga dipakai reset kata sandi. Jangan
        // membandingkan dengan salinan user di sesi yang mungkin sudah usang.
        DB::transaction(function () use ($request, $validated) {
            $user = User::whereKey($request->user()->getAuthIdentifier())->lockForUpdate()->firstOrFail();
            if (! Hash::check($validated['current_password'], $user->getAuthPassword())) {
                throw ValidationException::withMessages([
                    'current_password' => __('validation.current_password'),
                ])->errorBag('updatePassword');
            }

            // Tautan pemulihan lama tidak boleh mengembalikan akses setelah
            // pemilik secara sengaja mengganti kata sandi.
            if ($user->email !== null) PasswordBroker::broker()->deleteToken($user);

            // Rotasi remember token tidak menutup seluruh sesi aktif lain.
            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'remember_token' => Str::random(60),
            ])->save();
        });

        return back()->with('status', 'password-updated');
    }
}
