<x-guest-layout :title="__('Konfirmasi kata sandi')">
    {{-- Kembali ke beranda, bukan ke dasbor: halaman ini juga bisa muncul di
         area pelanggan, dan tautan ke dasbor admin akan menyesatkan mereka. --}}
    <a class="auth-back" href="{{ url('/') }}">
        @include('layouts.component._icon', ['name' => 'arrow-left', 'size' => 18])
        <span>Kembali</span>
    </a>

    <h1 class="card-title">Konfirmasi kata sandi</h1>
    <p class="card-sub">
        Area ini menyimpan data pelanggan, jadi kami perlu memastikan ini benar kamu.
        Masukkan kata sandi sekali lagi untuk melanjutkan.
    </p>

    <form method="POST" action="{{ route('password.confirm') }}" data-auth-form>
        @csrf

        <div class="form-group">
            <label class="form-label" for="password">{{ __('Kata sandi') }}</label>
            <div class="input-wrap">
                <span class="input-icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'lock', 'size' => 20])</span>
                <input
                    class="form-input"
                    id="password"
                    type="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    placeholder="Masukkan kata sandi"
                    @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                >
                <button type="button" class="pw-toggle" data-auth-toggle="password" hidden
                        title="Tampilkan kata sandi" aria-label="Tampilkan kata sandi" aria-pressed="false">
                    <span data-glyph="eye">@include('layouts.component._icon', ['name' => 'eye', 'size' => 20])</span>
                    <span data-glyph="eye-off" hidden>@include('layouts.component._icon', ['name' => 'eye-off', 'size' => 20])</span>
                </button>
            </div>
            <p class="field-hint" data-caps-hint hidden>Caps Lock sedang menyala.</p>
            @error('password')
                <p class="field-error" id="password-error" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="auth-submit">
            <span class="btn-spinner" aria-hidden="true"></span>
            <span class="btn-text">Konfirmasi dan lanjut</span>
        </button>
    </form>

    <div class="auth-links">
        <a href="{{ route('password.request') }}">Lupa kata sandi?</a>
    </div>
</x-guest-layout>
