<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8"><meta name="robots" content="noindex">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
@include('layouts.component._page_shell')
<meta name="csrf-token" content="{{ csrf_token() }}">

<title>{{ $title ?? 'Akun' }} · Berkah Kreatif</title>
<meta name="description" content="Verifikasi email dan pengaturan kata sandi akun Berkah Kreatif.">

<link rel="stylesheet" href="{{ asset('css/page-transitions.css') }}?v={{ filemtime(public_path('css/page-transitions.css')) }}">
<script src="{{ asset('js/page-transitions.js') }}?v={{ filemtime(public_path('js/page-transitions.js')) }}" defer></script>

{{-- Shell bersama layar auth utilitas. Rupa, jarak, dan warnanya sama dengan
     halaman masuk: latar wine, kartu kaca, label huruf besar, tombol pil.
     Semua gaya ada di berkas ini — tidak ada <style> sebaris di tiap view,
     jadi satu perubahan berlaku untuk keempat layar sekaligus. --}}
<link rel="stylesheet" href="{{ asset('css/berkah-auth-shell.css') }}?v={{ filemtime(public_path('css/berkah-auth-shell.css')) }}">

@include('layouts.component._tokens')
@include('layouts.component._theme_head')
</head>
<body class="auth-page">
@include('layouts.component._skip_link', ['target' => 'page'])

<div id="ambient" aria-hidden="true">
    <span class="ambient-flower bk-i" style="left:12%;top:24%">@include('layouts.component._icon', ['name' => 'flower-2', 'size' => 24])</span>
    <span class="ambient-flower bk-i" style="right:12%;top:48%;animation-delay:-2s">@include('layouts.component._icon', ['name' => 'flower-2', 'size' => 24])</span>
    <span class="ambient-flower bk-i" style="left:24%;bottom:12%;animation-delay:-4s">@include('layouts.component._icon', ['name' => 'flower-2', 'size' => 24])</span>
</div>

<a href="{{ url('/') }}" id="btn-back" title="Kembali ke katalog" aria-label="Kembali ke katalog">&#8592;</a>

<main id="page" tabindex="-1">
    <div id="header">
        <div id="drum-wrap">
            <img src="{{ asset('images/logo-104.png') }}" width="104" height="104" alt="Logo Berkah Kreatif" decoding="async">
        </div>
        <div class="wm-name">Berkah Kreatif</div>
        {{-- Tagline dibaca dari config, bukan ditulis ulang: mengganti
             BUSINESS_TAGLINE cukup satu baris `.env`. --}}
        <div class="wm-sub wm-sub--line">{{ \App\Support\Laundry::tagline() }}</div>
        <div class="wm-bar"></div>
    </div>

    <div id="card">
        {{ $slot }}
    </div>

    <div id="footer">
        <span>&copy; {{ date('Y') }} Berkah Kreatif · Papan bunga</span>
        @if(config('app.pilot_mode'))
            <span>Mode pengujian — belum untuk transaksi nyata</span>
        @endif
    </div>
</main>

@include('layouts.component._form_controls')
<script src="{{ asset('js/auth-forms.js') }}?v={{ file_exists(public_path('js/auth-forms.js')) ? filemtime(public_path('js/auth-forms.js')) : '1' }}" defer></script>
@include('layouts.component._ui_kit')
</body>
</html>
