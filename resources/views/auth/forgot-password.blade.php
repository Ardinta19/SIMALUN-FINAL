@php
$oldText = function (string $key, $fallback = '') {
    $value = old($key, $fallback);
    return is_scalar($value) ? (string) $value : '';
};
@endphp

<x-guest-layout :title="isset($token) ? 'Buat kata sandi baru' : 'Pemulihan kata sandi'">
    <a class="auth-back" href="{{ route('login') }}">
        @include('layouts.component._icon', ['name' => 'arrow-left', 'size' => 18])
        <span>Kembali ke masuk</span>
    </a>

    @if(session('password_reset_success'))
        {{-- Layar selesai: satu kalimat, satu tombol. Tidak ada formulir yang
             bisa dikirim ulang tanpa sengaja. --}}
        <h1 class="card-title">Kata sandi berhasil diubah</h1>
        <p class="card-sub">Kamu sudah bisa masuk memakai kata sandi yang baru. Jika sebelumnya memakai Google, tautkan kembali dengan email yang sesuai dan kata sandi baru.</p>
        <a class="auth-submit" href="{{ route('login') }}">Masuk ke akun</a>

    @elseif(isset($token))
        <h1 class="card-title">Buat kata sandi baru</h1>
        <p class="card-sub">Isi email akunmu, lalu pilih kata sandi baru. Minimal 8 karakter. Setelah kata sandi dipulihkan, tautan Google lama dilepas dan dapat ditautkan kembali.</p>

        @if($errors->any())
            <div class="alert alert-error" role="alert">
                @include('layouts.component._icon', ['name' => 'alert-triangle', 'size' => 20])
                <span>Ada isian yang perlu diperbaiki. Periksa pesan di bawah tiap kolom.</span>
            </div>
        @endif

        <form method="post" action="{{ route('password.update.reset') }}" data-auth-form>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <div class="form-group">
                <label class="form-label" for="reset-email">Email akun</label>
                <div class="input-wrap">
                    <span class="input-icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'mail', 'size' => 20])</span>
                    <input
                        class="form-input"
                        id="reset-email"
                        type="email"
                        name="email"
                        value="{{ $oldText('email', $email ?? '') }}"
                        autocomplete="email"
                        inputmode="email"
                        autocapitalize="none"
                        spellcheck="false"
                        required
                        placeholder="Contoh: nama@email.com"
                        @error('email') aria-invalid="true" aria-describedby="reset-email-error" @enderror
                    >
                </div>
                @error('email')
                    <p class="field-error" id="reset-email-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-group">
                <label class="form-label" for="new-password">Kata sandi baru</label>
                <div class="input-wrap">
                    <span class="input-icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'lock', 'size' => 20])</span>
                    <input
                        class="form-input"
                        id="new-password"
                        type="password"
                        name="password"
                        autocomplete="new-password"
                        minlength="8"
                        required
                        placeholder="Minimal 8 karakter"
                        @error('password') aria-invalid="true" aria-describedby="reset-password-error" @enderror
                    >
                    <button type="button" class="pw-toggle" data-auth-toggle="new-password" hidden
                            title="Tampilkan kata sandi" aria-label="Tampilkan kata sandi" aria-pressed="false">
                        <span data-glyph="eye">@include('layouts.component._icon', ['name' => 'eye', 'size' => 20])</span>
                        <span data-glyph="eye-off" hidden>@include('layouts.component._icon', ['name' => 'eye-off', 'size' => 20])</span>
                    </button>
                </div>
                <p class="field-hint" data-caps-hint hidden>Caps Lock sedang menyala.</p>
                @error('password')
                    <p class="field-error" id="reset-password-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-group" data-auth-match="new-password">
                <label class="form-label" for="confirm-password">Ulangi kata sandi baru</label>
                <div class="input-wrap">
                    <span class="input-icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'lock', 'size' => 20])</span>
                    <input
                        class="form-input"
                        id="confirm-password"
                        type="password"
                        name="password_confirmation"
                        autocomplete="new-password"
                        minlength="8"
                        required
                        placeholder="Tulis ulang kata sandi baru"
                    >
                    <button type="button" class="pw-toggle" data-auth-toggle="confirm-password" hidden
                            title="Tampilkan kata sandi" aria-label="Tampilkan kata sandi" aria-pressed="false">
                        <span data-glyph="eye">@include('layouts.component._icon', ['name' => 'eye', 'size' => 20])</span>
                        <span data-glyph="eye-off" hidden>@include('layouts.component._icon', ['name' => 'eye-off', 'size' => 20])</span>
                    </button>
                </div>
                <p class="field-error" data-match-msg aria-live="polite" hidden></p>
            </div>

            <button type="submit" class="auth-submit">
                <span class="btn-spinner" aria-hidden="true"></span>
                <span class="btn-text">Simpan kata sandi</span>
            </button>
        </form>

    @else
        <h1 class="card-title">Lupa kata sandi?</h1>
        <p class="card-sub">
            Masukkan email yang kamu pakai untuk akun ini. Kami kirimkan tautan untuk
            membuat kata sandi baru — tautannya berlaku 60 menit.
        </p>

        @if(session('status'))
            <div class="alert alert-success" role="status">
                @include('layouts.component._icon', ['name' => 'check-circle', 'size' => 20])
                <span>Jika email terdaftar, tautan pemulihan sudah dikirim. Periksa kotak masuk dan folder spam.</span>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-error" role="alert">
                @include('layouts.component._icon', ['name' => 'alert-triangle', 'size' => 20])
                <span>{{ session('error') }}</span>
            </div>
        @endif

        <form method="post" action="{{ route('password.email') }}" data-auth-form>
            @csrf
            <div class="form-group">
                <label class="form-label" for="recovery-email">Email akun</label>
                <div class="input-wrap">
                    <span class="input-icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'mail', 'size' => 20])</span>
                    <input
                        class="form-input"
                        id="recovery-email"
                        type="email"
                        name="email"
                        value="{{ $oldText('email') }}"
                        autocomplete="email"
                        inputmode="email"
                        autocapitalize="none"
                        spellcheck="false"
                        required
                        placeholder="Contoh: nama@email.com"
                        @error('email') aria-invalid="true" aria-describedby="recovery-email-error" @enderror
                    >
                </div>
                @error('email')
                    <p class="field-error" id="recovery-email-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="auth-submit">
                <span class="btn-spinner" aria-hidden="true"></span>
                <span class="btn-text">Kirim tautan pemulihan</span>
            </button>
        </form>

        <div class="auth-links">
            <span>Belum punya akun? <a href="{{ route('register') }}">Daftar</a></span>
        </div>
    @endif
</x-guest-layout>
