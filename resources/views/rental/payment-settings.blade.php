@extends('layouts.admin')
@section('back', route('dashboard.admin'))
@section('title', 'Pengaturan pembayaran')
@section('crumbs')<strong>Petunjuk pembayaran</strong>@endsection
@section('content')
@php
    $oldText = function (string $key, $fallback = '') {
        $value = old($key, $fallback);
        return is_scalar($value) ? (string) $value : '';
    };
    $hasQris = (bool) $settings?->qris_path;
    $isDemoQris = $settings?->isDemoQris() ?? false;
    $canUseDemoQris = app()->environment(['local', 'testing']);
@endphp

<div class="adm-page-head" data-adm-reveal="head">
    <div class="adm-page-head__text">
        <span class="adm-kicker">Keuangan</span>
        <h1>Pengaturan pembayaran</h1>
        <p class="adm-page-sub">Atur cara pelanggan membayar: QRIS, nomor WhatsApp, dan petunjuk transfer.</p>
                <details class="adm-page-note">
                    <summary>Selengkapnya</summary>
                    <p>QRIS adalah pilihan utama. Siapkan QRIS usaha yang benar dan nomor WhatsApp untuk metode lain. Pelanggan tetap mengirim bukti dan admin memverifikasinya secara manual; sistem tidak memeriksa transfer secara otomatis.</p>
                </details>
    </div>
    <div class="adm-actions">
        @if(\App\Support\XenditTestFeature::enabled())
            <a class="btn secondary" href="{{ route('admin.xendit.review') }}">Peninjauan Xendit test</a>
        @endif
        <span class="adm-badge {{ $hasQris && ! $isDemoQris ? 'adm-badge--confirmed' : 'adm-badge--pending' }}">
            {{ $isDemoQris ? 'QRIS demo lokal terpasang' : ($hasQris ? 'QRIS siap' : 'QRIS belum diatur') }}
        </span>
    </div>
</div>

<div class="adm-note" data-adm-reveal="note">
    <span class="adm-note__title">Jangan masukkan data rahasia</span>
    Hanya unggah gambar QRIS dan tulis nomor WhatsApp usaha. Jangan pernah menyimpan PIN, kata sandi, atau kode rahasia di halaman ini.
</div>

<form class="adm-card adm-stack adm-mt-gap" method="post" action="{{ route('admin.rental.payment-settings.update') }}" enctype="multipart/form-data" data-adm-reveal="form">
    @csrf
    @method('PUT')

    <div class="adm-card__head">
        <h2>QRIS usaha</h2>
        <span class="adm-chip">JPG, PNG, WebP · maksimal 5 MB</span>
    </div>

    @if($hasQris)
        <div class="adm-row adm-row--top adm-row--gap4">
            <img class="adm-qr" src="{{ route('rental.payment.qris') }}" alt="QRIS yang saat ini digunakan" loading="lazy" decoding="async" width="320" height="320">
            <div class="adm-field adm-narrow">
                <label class="adm-switch">
                    <input type="checkbox" name="remove_qris" value="1">
                    <span class="adm-switch__track" aria-hidden="true"></span>
                    <span>Hapus QRIS saat ini</span>
                </label>
                <span class="adm-help">Jangan sekaligus memilih hapus dan mengganti gambar.</span>
            </div>
        </div>
    @else
        <p class="adm-note adm-note--warn adm-flat">QRIS belum diatur.</p>
    @endif

    <div class="adm-field">
        <label for="pay-qris">{{ $hasQris ? 'Ganti gambar QRIS' : 'Unggah gambar QRIS' }}</label>
        <input id="pay-qris" type="file" name="qris" accept="image/jpeg,image/png,image/webp">
        <span class="adm-help">Unggah gambar yang terbaca dan pastikan nama penerima sesuai usaha.</span>
    </div>

    <hr class="adm-divider">

    <div class="adm-field-grid">
        <div class="adm-field">
            <label for="pay-wa">Nomor WhatsApp untuk metode lain</label>
            <input autocomplete="tel" id="pay-wa" type="tel" name="whatsapp_number" inputmode="tel" maxlength="15" placeholder="Contoh: 6281234567890" value="{{ $oldText('whatsapp_number', $settings?->whatsapp_number) }}">
            <span class="adm-help">Awali 62, hanya angka tanpa tanda plus atau spasi. Bila dikosongkan, halaman bantuan pelanggan memakai nomor WhatsApp usaha ({{ \App\Support\Laundry::phoneDisplay() }}).</span>
        </div>
    </div>

    <div class="adm-field">
        <label for="pay-instructions">Petunjuk tambahan</label>
        <textarea placeholder="Contoh: Transfer ke BCA 1234567890 a.n. Berkah Kreatif, lalu kirim bukti lewat WhatsApp." id="pay-instructions" name="instructions" maxlength="3000" rows="4">{{ $oldText('instructions', $settings?->instructions) }}</textarea>
        <span class="adm-help">Petunjuk ini terlihat pada detail pesanan pelanggan, bersama QRIS.</span>
    </div>

    <div><button class="btn" type="submit">Simpan pengaturan</button></div>
</form>

@if($canUseDemoQris)
<section class="adm-card adm-stack adm-mt-gap">
    <div class="adm-card__head">
        <h2>QRIS demo lokal</h2>
        <span class="adm-chip">Khusus local/testing</span>
    </div>
    <p>Pasang QR demo supaya halaman unit pelanggan tampil lengkap untuk uji lokal: ada QR, merchant demo, sisa tagihan, dan langkah bukti. QR ini hanya berisi teks petunjuk demo — bukan QRIS sungguhan, tidak terhubung ke bank/e-wallet/Xendit, dan tidak memindahkan uang.</p>
    @if($isDemoQris)
        <p class="adm-note adm-note--warn adm-flat">QRIS demo lokal sedang terpasang. Pelanggan melihatnya sebagai pembayaran demo, bukan QRIS usaha sungguhan.</p>
    @endif
    <form method="post" action="{{ route('admin.rental.payment-settings.demo-qris') }}">
        @csrf
        <button class="btn secondary" type="submit">Pasang QRIS demo lokal</button>
    </form>
    <p class="adm-help">Tombol ini hanya muncul di APP_ENV local/testing dan rute-nya menolak di luar itu. Pelanggan tetap mengirim nominal + bukti pembayaran, lalu admin memverifikasinya seperti biasa; pembayaran tidak pernah lunas otomatis hanya karena QR demo tampil atau dipindai. Untuk memakai QRIS sungguhan, unggah gambar QRIS usaha lewat form di atas.</p>
</section>
@endif
@endsection
