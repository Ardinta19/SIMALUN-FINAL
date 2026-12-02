@extends('layouts.admin')

@section('back', route('dashboard.admin'))
@section('title', 'Profil')
@section('crumbs')<strong>Profil</strong>@endsection

{{-- Dulu halaman mandiri dengan kepala halaman sendiri + `_navbar_admin`.
     Sekarang memakai shell admin, jadi sidebar/topbar/remah roti sama dengan
     halaman admin lainnya. Isi dan tautannya tidak berubah. --}}
@section('content')
@php
    $adminUnread = \App\Support\NavCounts::unreadNotifications();
    // Nomor tersimpan tanpa awalan ("81234567890"); yang dibaca pengguna
    // harus bentuk yang ia kenali ("0812 3456 7890").
    $adminPhone = \App\Support\WhatsApp::display($user->phone);
    $tanggalAkun = static function ($waktu, string $pola): string {
        // `Carbon::parse` menerima objek maupun teks tanggal dan tidak
        // mengubah nilai asli pada model (berbeda dari `->timezone()` yang
        // memutasi instance).
        return $waktu ? \Illuminate\Support\Carbon::parse($waktu)->timezone('Asia/Jakarta')->format($pola) : '—';
    };
    $adminAvatar = $user->avatar ? asset('storage/'.$user->avatar) : asset('images/logo-104.png');

    $admShortcuts = [
        ['route' => 'admin.rental.orders', 'icon' => 'orders', 'label' => 'Pesanan sewa', 'sub' => 'Konfirmasi, desain, dan pembayaran'],
        ['route' => 'admin.rental.schedule', 'icon' => 'calendar', 'label' => 'Jadwal sewa', 'sub' => 'Rencana antar dan serah terima'],
        ['route' => 'admin.rental.cashbook.index', 'icon' => 'finance', 'label' => 'Buku kas', 'sub' => 'Pemasukan dan pengeluaran'],
        ['route' => 'admin.catalog.index', 'icon' => 'package', 'label' => 'Kelola katalog', 'sub' => 'Papan, kategori, dan paket'],
        ['route' => 'admin.audit.index', 'icon' => 'file-text', 'label' => 'Jejak audit', 'sub' => 'Catatan tindakan admin'],
        ['route' => 'admin.notifications', 'icon' => 'bell', 'label' => 'Notifikasi admin', 'sub' => 'Kabar pesanan dan tenggat'],
        ['route' => 'admin.help', 'icon' => 'help', 'label' => 'Panduan admin', 'sub' => 'Langkah harian dan jawaban singkat'],
        ['route' => 'profile.edit', 'icon' => 'user', 'label' => 'Ubah profil', 'sub' => 'Nama, nomor telepon, dan foto'],
    ];
@endphp

<div class="adm-page-head" data-adm-reveal="head">
    <div class="adm-page-head__text">
        <span class="adm-kicker">Akun administrator</span>
        <h1>Profil admin</h1>
        <p class="adm-page-sub">Identitas akun, tiga angka yang perlu dilihat tiap pagi, dan pintasan ke menu harian.</p>
    </div>
    <div class="adm-actions">
        <a class="adm-btn adm-btn--ghost" href="{{ route('admin.notifications') }}">
            Notifikasi
            @if($adminUnread > 0)<span class="adm-badge adm-badge--pending">{{ $adminUnread > 99 ? '99+' : $adminUnread }}</span>@endif
        </a>
        <a class="adm-btn" href="{{ route('profile.edit') }}">Ubah profil</a>
    </div>
</div>

@if(session('status') === 'profile-updated')
    <div class="adm-note adm-note--ok" role="status" data-adm-reveal="status">
        <span class="adm-note__title">Tersimpan</span>
        Profil berhasil diperbarui.
    </div>
@endif

<section class="adm-card adm-mb-gap adm-profile-lead" data-adm-reveal="identity" aria-labelledby="adm-profile-name">
    <div class="adm-profile-lead__person">
        <img class="adm-avatar--lg" src="{{ $adminAvatar }}" alt="Foto profil {{ $user->name }}" width="72" height="72">
        <div class="adm-min0">
            <h2 id="adm-profile-name">{{ $user->name }}</h2>
            <p class="adm-help adm-tight-sm">Administrator · Berkah Kreatif</p>
            @if(config('app.pilot_mode'))
                <span class="adm-badge adm-badge--live"><span class="adm-dot" aria-hidden="true"></span> Mode pengujian</span>
            @endif
        </div>
    </div>

    <dl class="adm-facts">
        <div>
            <dt>Email</dt>
            <dd>{{ $user->email }}</dd>
        </div>
        <div>
            <dt>WhatsApp</dt>
            <dd>{{ $adminPhone !== '' ? $adminPhone : 'Belum diisi' }}</dd>
        </div>
        <div>
            <dt>Bergabung</dt>
            <dd>{{ $tanggalAkun($user->created_at, 'd M Y') }}</dd>
        </div>
        <div>
            <dt>Terakhir diubah</dt>
            <dd>{{ $tanggalAkun($user->updated_at, 'd M Y · H:i') }} <span class="adm-help">WIB</span></dd>
        </div>
    </dl>
</section>

<div class="adm-stats adm-mb-gap" data-adm-reveal="stats">
    <a class="adm-stat" href="{{ route('admin.rental.orders') }}">
        <span class="adm-stat__icon adm-stat__icon--amber" aria-hidden="true">@include('layouts.component._icon', ['name' => 'orders', 'size' => 20])</span>
        <span class="adm-stat__value">{{ $rentalPending }}</span>
        <span class="adm-stat__label">Menunggu konfirmasi</span>
        <span class="adm-stat__hint">Pesanan yang belum dikonfirmasi</span>
    </a>
    <a class="adm-stat" href="{{ route('admin.rental.schedule') }}">
        <span class="adm-stat__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'truck', 'size' => 20])</span>
        <span class="adm-stat__value">{{ $rentalActive }}</span>
        <span class="adm-stat__label">Unit aktif</span>
        <span class="adm-stat__hint">Berjalan atau siap diantar</span>
    </a>
    <a class="adm-stat" href="{{ route('admin.notifications') }}">
        <span class="adm-stat__icon adm-stat__icon--blue" aria-hidden="true">@include('layouts.component._icon', ['name' => 'bell', 'size' => 20])</span>
        <span class="adm-stat__value">{{ $adminUnread }}</span>
        <span class="adm-stat__label">Notifikasi belum dibaca</span>
        <span class="adm-stat__hint">{{ $adminUnread > 0 ? 'Buka kotak masuk untuk menandai' : 'Semua kabar sudah dibaca' }}</span>
    </a>
</div>

<div class="adm-profile-split">
    <section class="adm-card" data-adm-reveal="menu" aria-labelledby="adm-profile-menu">
        <div class="adm-card__head">
            <h2 id="adm-profile-menu">Pintasan harian</h2>
            <span class="adm-chip">8 menu admin</span>
        </div>

        <ul class="adm-links">
            @foreach($admShortcuts as $shortcut)
                <li>
                    <a class="adm-links__row" href="{{ route($shortcut['route']) }}">
                        <span class="adm-stat__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => $shortcut['icon'], 'size' => 20])</span>
                        <span class="adm-min0">
                            <span class="adm-block adm-strong">{{ $shortcut['label'] }}</span>
                            <span class="adm-help adm-block adm-note-line">{{ $shortcut['sub'] }}</span>
                        </span>
                        <span class="adm-push-icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'next', 'size' => 16])</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="adm-card" data-adm-reveal="security" aria-labelledby="adm-security-title">
        <div class="adm-card__head">
            <h2 id="adm-security-title">Keamanan akun</h2>
        </div>

        <dl class="adm-facts">
            <div>
                <dt>Status email</dt>
                <dd>
                    @if($user->email_verified_at)
                        <span class="adm-badge adm-badge--ok">Terverifikasi</span>
                    @else
                        <span class="adm-badge adm-badge--pending">Belum diverifikasi</span>
                    @endif
                </dd>
            </div>
            <div>
                <dt>Kata sandi</dt>
                <dd>Bisa diganti kapan saja dari halaman ubah profil.</dd>
            </div>
        </dl>

        <div class="adm-stack adm-mt-4">
            <a class="adm-btn adm-btn--ghost" href="{{ route('profile.edit') }}">
                @include('layouts.component._icon', ['name' => 'key-round', 'size' => 16])
                Ganti kata sandi
            </a>
            <form method="POST" action="{{ route('logout') }}" id="form-logout">
                @csrf
                <button type="button" class="adm-btn adm-btn--ghost adm-btn--block" data-adm-logout>
                    @include('layouts.component._icon', ['name' => 'logout', 'size' => 16])
                    Keluar dari akun
                </button>
            </form>
        </div>

        <p class="adm-help adm-mt-4">Berkah Kreatif · Panel admin</p>
    </section>
</div>
@endsection

@push('scripts')
<script>
/* Konfirmasi keluar memakai modal bersama (`_ui_kit` sudah memuat
   `showConfirmModal` di setiap halaman admin). */
(function () {
    'use strict';
    var button = document.querySelector('[data-adm-logout]');
    var form = document.getElementById('form-logout');
    if (!button || !form) return;
    button.addEventListener('click', function () {
        if (typeof window.showConfirmModal !== 'function') { form.submit(); return; }
        window.showConfirmModal({
            title: 'Keluar dari akun?',
            message: 'Kamu akan keluar dari sesi ini. Yakin ingin melanjutkan?',
            confirmText: 'Ya, keluar',
            cancelText: 'Batal',
            type: 'danger',
            onConfirm: function () { form.submit(); }
        });
    });
})();
</script>
@endpush
