<x-guest-layout :title="__('Verifikasi email')">
    <h1 class="card-title">{{ __('Verifikasi email kamu') }}</h1>
    <p class="card-sub">
        Kami sudah mengirim tautan verifikasi ke alamat email yang kamu daftarkan.
        Buka tautan itu untuk mengaktifkan akun — biasanya tiba dalam hitungan detik,
        kadang sampai satu menit.
    </p>

    @if (session('status') == 'verification-link-sent')
        <div class="alert alert-success" role="status">
            @include('layouts.component._icon', ['name' => 'check-circle', 'size' => 20])
            <span>Tautan verifikasi baru sudah dikirim. Periksa kotak masuk dan folder spam.</span>
        </div>
    @endif

    <form method="POST" action="{{ route('verification.send') }}" data-auth-form>
        @csrf
        <button type="submit" class="auth-submit">
            <span class="btn-spinner" aria-hidden="true"></span>
            <span class="btn-text">Kirim ulang tautan</span>
        </button>
    </form>

    <p class="field-hint auth-inline-note">
        Salah alamat email? Keluar lalu daftar ulang dengan email yang benar.
    </p>

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <div class="auth-links">
            <button type="submit" class="auth-linkbtn">Keluar dari akun ini</button>
        </div>
    </form>
</x-guest-layout>
