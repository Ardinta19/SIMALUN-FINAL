<x-guest-layout title="Hubungkan akun Google">
    <a class="auth-back" href="{{ route('login') }}">
        @include('layouts.component._icon', ['name' => 'arrow-left', 'size' => 18])
        <span>Kembali ke masuk</span>
    </a>

    <h1 class="card-title">Hubungkan akun Google</h1>
    <p class="card-sub">Untuk penautan pertama, masukkan kata sandi akun Berkah Kreatif yang terdaftar dengan email {{ $email }}. Setelah terhubung, kamu dapat masuk langsung dengan Google.</p>

    <form method="POST" action="{{ route('auth.google.confirm.store') }}" data-auth-form>
        @csrf
        <div class="form-group">
            <label class="form-label" for="password">Kata sandi akun Berkah Kreatif</label>
            <div class="input-wrap">
                <span class="input-icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'lock', 'size' => 20])</span>
                <input class="form-input" id="password" type="password" name="password" required
                       autocomplete="current-password" placeholder="Masukkan kata sandi akun"
                       @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                <button type="button" class="pw-toggle" data-auth-toggle="password" hidden
                        title="Tampilkan kata sandi" aria-label="Tampilkan kata sandi" aria-pressed="false">
                    <span data-glyph="eye">@include('layouts.component._icon', ['name' => 'eye', 'size' => 20])</span>
                    <span data-glyph="eye-off" hidden>@include('layouts.component._icon', ['name' => 'eye-off', 'size' => 20])</span>
                </button>
            </div>
            <p class="field-hint" data-caps-hint hidden>Caps Lock sedang menyala.</p>
            @error('password')<p class="field-error" id="password-error" role="alert">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="auth-submit">
            <span class="btn-spinner" aria-hidden="true"></span><span class="btn-text">Hubungkan dan masuk</span>
        </button>
    </form>

    <div class="auth-links"><a href="{{ route('password.request') }}">Lupa kata sandi?</a></div>
</x-guest-layout>
