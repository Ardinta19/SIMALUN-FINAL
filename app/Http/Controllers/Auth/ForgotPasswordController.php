<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    public function showForm()
    {
        return view('auth.forgot-password');
    }

    public function sendLink(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Broker menerapkan jeda per akun sebelum membuat token baru dan tetap
        // memanggil notifikasi bahasa Indonesia pada model User. Memanggil
        // createToken langsung melewati jeda itu dan membatalkan tautan lama.
        Password::broker()->sendResetLink(['email' => $request->email]);

        // Jangan membocorkan apakah email terdaftar atau sedang dibatasi.
        return back()->with('status', __('passwords.sent'));
    }
}
