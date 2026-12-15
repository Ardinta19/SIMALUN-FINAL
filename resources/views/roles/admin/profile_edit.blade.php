@extends('layouts.admin')

@section('back', route('admin.profile'))
@section('title', 'Ubah profil')
@section('crumbs')
<a href="{{ route('admin.profile') }}">Profil</a><span class="adm-crumbs__sep" aria-hidden="true">/</span><strong>Ubah</strong>
@endsection

{{-- Dulu halaman mandiri dengan bilah atas sendiri. Sekarang
     memakai shell admin: topbar, sidebar, toast, dan kontrol formulir bersama
     (`_form_controls`) dari layout. --}}
@section('content')
@php
    // Nilai lama bisa berupa larik bila permintaan dikirim dengan nama field
    // ganda (mis. name[]=...). Tanpa penjaga ini halaman mencetak teks larik.
    $oldText = function (string $key, $fallback = '') {
        $value = old($key, $fallback);
        return is_scalar($value) ? (string) $value : '';
    };

    // Kolom `phone` menyimpan angka tanpa awalan ("81234567890"). Isian harus
    // dibuka dalam bentuk yang diketik orang ("0812 3456 7890"); server sendiri
    // sudah membuang spasi dan awalan sebelum memvalidasi.
    $waIsi = \App\Support\WhatsApp::display($user->phone);
    $waTampil = $waIsi !== '' ? $waIsi : 'Belum diisi';
    $avatarUrl = $user->avatar ? asset('storage/'.$user->avatar) : asset('images/logo-104.png');
    // Rujukan keterangan untuk kata sandi baru: keterangan syarat selalu ada,
    // pesan galat ditambahkan hanya bila memang ada. Satu atribut, dua keadaan.
    $descSandiBaru = 'password-hint'.($errors->updatePassword->has('password') ? ' password-error' : '');
    $waktuAkun = static function ($waktu, string $pola): string {
        return $waktu ? \Illuminate\Support\Carbon::parse($waktu)->timezone('Asia/Jakarta')->format($pola) : '—';
    };
@endphp

<div class="adm-page-head" data-adm-reveal="head">
    <div class="adm-page-head__text">
        <span class="adm-kicker">Akun administrator</span>
        <h1>Ubah profil</h1>
        <p class="adm-page-sub">Nama, email, nomor WhatsApp, dan foto akun. Perubahan berlaku di seluruh panel.</p>
    </div>
    <div class="adm-actions">
        <a class="adm-btn adm-btn--ghost" href="{{ route('admin.profile') }}">Lihat profil</a>
    </div>
</div>

@if(session('status') === 'profile-updated')
    <div class="adm-note adm-note--ok" role="status" data-adm-reveal="status">
        <span class="adm-note__title">Tersimpan</span>
        Profil admin berhasil diperbarui.
        @if(session('profile_google_unlinked')) Tautan Google sebelumnya dilepas karena email berubah. Masuk dengan kata sandi, lalu tautkan Google kembali bila emailnya sesuai. @endif
    </div>
@elseif(session('status') === 'password-updated')
    <div class="adm-note adm-note--ok" role="status" data-adm-reveal="status">
        <span class="adm-note__title">Kata sandi diperbarui</span>
        Kamu tetap masuk di perangkat ini. Sesi aktif di perangkat lain mungkin masih terbuka; cookie “ingat saya” lama tidak lagi berlaku.
    </div>
@endif

<div class="adm-edit-split">
    <div class="adm-stack">
        <section class="adm-card" data-adm-reveal="identity" aria-labelledby="adm-identity-title">
            <div class="adm-card__head">
                <h2 id="adm-identity-title">Data identitas</h2>
                <span class="adm-chip">Berlaku di seluruh panel</span>
            </div>

            <form class="adm-stack" method="POST" action="{{ route('profile.update') }}"
                  enctype="multipart/form-data" id="form-identitas" data-adm-edit-form>
                @csrf
                @method('patch')

                <div class="adm-avatar-edit">
                    <img class="adm-avatar--lg" data-adm-avatar-preview
                         src="{{ $avatarUrl }}"
                         alt="Foto profil {{ $user->name }}"
                         width="72" height="72"
                        >
                    <div class="adm-field adm-grow">
                        <label for="avatar">Foto profil</label>
                        <input type="file" id="avatar" name="avatar"
                               accept="image/jpeg,image/png,image/webp"
                               data-adm-avatar aria-describedby="avatar-hint"
                               @error('avatar') aria-invalid="true" @enderror>
                        <p class="adm-help" id="avatar-hint">
                            JPG, PNG, atau WebP, maksimal 2 MB. Kosongkan bila tidak diganti.
                            <span data-adm-avatar-name></span>
                        </p>
                        @error('avatar')<p class="adm-err" role="alert">{{ $message }}</p>@enderror
                    </div>
                </div>

                <hr class="adm-divider">

                <div class="adm-field">
                    <label for="name">Nama lengkap <span class="adm-req">(wajib)</span></label>
                    <input type="text" id="name" name="name" autocomplete="name" required
                           placeholder="Contoh: Sari Wulandari"
                           value="{{ $oldText('name', $user->name) }}"
                           aria-describedby="name-hint"
                           data-adm-preview-source="name"
                           @error('name') aria-invalid="true" @enderror>
                    <p class="adm-help" id="name-hint">Nama ini tampil di sidebar, sapaan panel, dan judul halaman profil.</p>
                    @error('name')<p class="adm-err" role="alert">{{ $message }}</p>@enderror
                </div>

                <div class="adm-field">
                    <label for="email">Alamat email <span class="adm-req">(wajib)</span></label>
                    <input type="email" inputmode="email" autocapitalize="none" spellcheck="false" id="email" name="email" autocomplete="email" required
                           placeholder="Contoh: nama@email.com"
                           value="{{ $oldText('email', $user->email) }}"
                           aria-describedby="email-hint"
                           data-adm-preview-source="email"
                           @error('email') aria-invalid="true" @enderror>
                    <p class="adm-help" id="email-hint">Dipakai untuk masuk. Bila diganti, alamat baru ditandai <strong>belum terverifikasi</strong>.</p>
                    @error('email')<p class="adm-err" role="alert">{{ $message }}</p>@enderror
                </div>

                <div class="adm-field">
                    <label for="profile_email_password">Kata sandi saat ini untuk mengubah email</label>
                    <input type="password" id="profile_email_password" name="profile_email_password" autocomplete="current-password"
                           aria-describedby="profile-email-password-hint{{ $errors->has('profile_email_password') ? ' profile-email-password-error' : '' }}"
                           @error('profile_email_password') aria-invalid="true" @enderror>
                    <p class="adm-help" id="profile-email-password-hint">Isi hanya jika email berubah. Tautan Google sebelumnya dilepas dan perlu ditautkan kembali dengan email yang sesuai.</p>
                    @error('profile_email_password')<p class="adm-err" id="profile-email-password-error" role="alert">{{ $message }}</p>@enderror
                </div>

                <div class="adm-field">
                    <label for="phone">Nomor WhatsApp <span class="adm-req">(wajib)</span></label>
                    <input type="tel" id="phone" name="phone" inputmode="tel" autocomplete="tel" required
                           placeholder="Contoh: 0812 3456 7890"
                           value="{{ $oldText('phone', $waIsi) }}"
                           aria-describedby="phone-hint"
                           data-adm-preview-source="phone"
                           @error('phone') aria-invalid="true" @enderror>
                    <p class="adm-help" id="phone-hint">Boleh diawali 0 atau +62. Spasi, titik, dan tanda hubung diabaikan saat disimpan.</p>
                    @error('phone')<p class="adm-err" role="alert">{{ $message }}</p>@enderror
                </div>

                <div class="adm-formfoot">
                    <p class="adm-formfoot__state" data-adm-form-state aria-live="polite">Semua perubahan tersimpan.</p>
                    <div class="adm-actions">
                        <button type="button" class="adm-btn adm-btn--ghost" data-adm-undo hidden>Batalkan perubahan</button>
                        <a class="adm-btn adm-btn--ghost" href="{{ route('admin.profile') }}">Kembali</a>
                        <button class="adm-btn" type="submit" data-adm-save>Simpan perubahan</button>
                    </div>
                </div>
            </form>
        </section>

        <section class="adm-card" data-adm-reveal="password" aria-labelledby="adm-password-title">
            <div class="adm-card__head">
                <h2 id="adm-password-title">Ganti kata sandi</h2>
                <span class="adm-chip">Minimal 8 karakter</span>
            </div>

            <form class="adm-stack" method="POST" action="{{ route('password.update') }}" id="form-kata-sandi">
                @csrf
                @method('put')

                <div class="adm-field">
                    <label for="current_password">Kata sandi saat ini</label>
                    <div class="adm-pw">
                        <input type="password" id="current_password" name="current_password"
                               autocomplete="current-password" placeholder="Masukkan kata sandi saat ini"
                               @error('current_password', 'updatePassword') aria-invalid="true" aria-describedby="current_password-error" @enderror>
                        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm adm-pw__toggle"
                                data-adm-pw-toggle="current_password" aria-pressed="false" hidden>
                            Tampilkan
                        </button>
                    </div>
                    {{-- Validasi kata sandi memakai kantong `updatePassword`; tanpa nama
                         kantong ini pesan tidak pernah tampil di sini. --}}
                    @error('current_password', 'updatePassword')<p class="adm-err" role="alert" id="current_password-error">{{ $message }}</p>@enderror
                </div>

                <div class="adm-field">
                    <label for="password">Kata sandi baru</label>
                    <div class="adm-pw">
                        <input type="password" id="password" name="password"
                               autocomplete="new-password" placeholder="Minimal 8 karakter"
                               aria-describedby="{{ $descSandiBaru }}"
                               @error('password', 'updatePassword') aria-invalid="true" @enderror>
                        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm adm-pw__toggle"
                                data-adm-pw-toggle="password" aria-pressed="false" hidden>
                            Tampilkan
                        </button>
                    </div>
                    @error('password', 'updatePassword')<p class="adm-err" role="alert" id="password-error">{{ $message }}</p>@enderror
                </div>

                <div class="adm-field">
                    <label for="password_confirmation">Ulangi kata sandi baru</label>
                    <div class="adm-pw">
                        <input type="password" id="password_confirmation" name="password_confirmation"
                               autocomplete="new-password" placeholder="Ulangi kata sandi baru"
                               aria-describedby="password-hint">
                        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm adm-pw__toggle"
                                data-adm-pw-toggle="password_confirmation" aria-pressed="false" hidden>
                            Tampilkan
                        </button>
                    </div>
                </div>

                <ul class="adm-pw-check" id="password-hint" data-adm-pw-check>
                    <li data-adm-pw-rule="length">
                        <span class="adm-pw-check__mark" aria-hidden="true">@include('layouts.component._icon', ['name' => 'check', 'size' => 14])</span>
                        Minimal 8 karakter
                    </li>
                    <li data-adm-pw-rule="match">
                        <span class="adm-pw-check__mark" aria-hidden="true">@include('layouts.component._icon', ['name' => 'check', 'size' => 14])</span>
                        Ulangan sama dengan kata sandi baru
                    </li>
                </ul>

                <div class="adm-formfoot">
                    <p class="adm-formfoot__state" data-adm-pw-state aria-live="polite">Syarat terpenuhi saat kamu mulai mengetik.</p>
                    <div class="adm-actions">
                        <button class="adm-btn adm-btn--ghost" type="submit">Perbarui kata sandi</button>
                    </div>
                </div>
            </form>
        </section>
    </div>

    <aside class="adm-edit-aside">
        <section class="adm-card" data-adm-reveal="preview" aria-labelledby="adm-preview-title">
            <div class="adm-card__head">
                <h2 id="adm-preview-title">Tampil seperti ini</h2>
                <span class="adm-chip">Belum disimpan</span>
            </div>

            <div class="adm-preview">
                <img class="adm-avatar--lg" src="{{ $avatarUrl }}" alt="" width="72" height="72" data-adm-preview-avatar>
                <p class="adm-preview__name" data-adm-preview="name">{{ $user->name }}</p>
                <p class="adm-help adm-tight-sm">Administrator · Berkah Kreatif</p>
            </div>

            <dl class="adm-facts">
                <div>
                    <dt>Email</dt>
                    <dd data-adm-preview="email">{{ $user->email }}</dd>
                </div>
                <div>
                    <dt>WhatsApp</dt>
                    <dd data-adm-preview="phone">{{ $waTampil }}</dd>
                </div>
            </dl>

            <p class="adm-help adm-mt-4">Pratinjau mengikuti isian di sebelah kiri, termasuk sebelum disimpan.</p>
        </section>

        <section class="adm-card" data-adm-reveal="account" aria-labelledby="adm-account-title">
            <div class="adm-card__head">
                <h2 id="adm-account-title">Ringkasan akun</h2>
            </div>

            <dl class="adm-facts">
                <div>
                    <dt>Bergabung</dt>
                    <dd>{{ $waktuAkun($user->created_at, 'd M Y') }}</dd>
                </div>
                <div>
                    <dt>Terakhir diubah</dt>
                    <dd>{{ $waktuAkun($user->updated_at, 'd M Y · H:i') }} <span class="adm-help">WIB</span></dd>
                </div>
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
            </dl>

            <p class="adm-help adm-mt-4">Berkah Kreatif · Panel admin</p>
        </section>
    </aside>
</div>
@endsection

@push('scripts')
<script>
/* Tiga hal di halaman ini saling terkait: isian, pratinjau, dan penanda
   "ada perubahan belum disimpan". Ditulis tanpa pustaka dan tanpa
   larik literal supaya tetap jalan di peramban lama serta tidak bentrok
   dengan penjaga teks larik di view. */
(function () {
    'use strict';

    var form = document.getElementById('form-identitas');
    if (!form) return;

    var state = form.querySelector('[data-adm-form-state]');
    var undo = form.querySelector('[data-adm-undo]');
    var sumber = form.querySelectorAll('[data-adm-preview-source]');
    var asal = {};
    var tersimpan = true;
    var dikirim = false;

    for (var i = 0; i < sumber.length; i++) {
        asal[sumber[i].name] = sumber[i].value;
        sumber[i].addEventListener('input', periksa);
    }

    var berkas = form.querySelector('[data-adm-avatar]');
    if (berkas) berkas.addEventListener('change', periksa);

    form.addEventListener('submit', function () { dikirim = true; });

    if (undo) {
        undo.addEventListener('click', function () {
            form.reset();
            for (var j = 0; j < sumber.length; j++) {
                sumber[j].value = asal[sumber[j].name] || '';
            }
            var nama = form.querySelector('[data-adm-avatar-name]');
            if (nama) nama.textContent = '';
            periksa();
            var pertama = form.querySelector('#name');
            if (pertama) pertama.focus();
        });
    }

    window.addEventListener('beforeunload', function (event) {
        if (!tersimpan && !dikirim) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    function periksa() {
        var berubah = 0;

        for (var k = 0; k < sumber.length; k++) {
            var nilai = sumber[k].value;
            if (nilai !== asal[sumber[k].name]) berubah++;
            salinPratinjau(sumber[k].name, nilai);
        }

        if (berkas && berkas.files && berkas.files.length) berubah++;

        tersimpan = berubah === 0;
        form.classList.toggle('is-dirty', !tersimpan);

        if (state) {
            state.textContent = tersimpan
                ? 'Semua perubahan tersimpan.'
                : berubah + ' perubahan belum disimpan.';
            state.classList.toggle('is-dirty', !tersimpan);
        }
        if (undo) undo.hidden = tersimpan;
    }

    function salinPratinjau(nama, nilai) {
        var sasaran = document.querySelector('[data-adm-preview="' + nama + '"]');
        if (!sasaran) return;

        var teks = nilai.replace(/\s+/g, ' ').trim();
        if (nama === 'phone') teks = teks === '' ? 'Belum diisi' : teks;
        if (nama === 'name') teks = teks === '' ? 'Nama belum diisi' : teks;

        sasaran.textContent = teks;
    }

    /* ---- kata sandi: tampilkan isi + syarat yang benar-benar dicek server ---- */
    var pwForm = document.getElementById('form-kata-sandi');
    if (!pwForm) return;

    var baru = document.getElementById('password');
    var ulang = document.getElementById('password_confirmation');
    var ringkas = pwForm.querySelector('[data-adm-pw-state]');
    var syarat = pwForm.querySelectorAll('[data-adm-pw-rule]');
    var tombol = pwForm.querySelectorAll('[data-adm-pw-toggle]');

    for (var t = 0; t < tombol.length; t++) {
        tombol[t].hidden = false;
        tombol[t].addEventListener('click', function () {
            var id = this.getAttribute('data-adm-pw-toggle');
            var isian = document.getElementById(id);
            if (!isian) return;
            var tampil = isian.type === 'password';
            isian.type = tampil ? 'text' : 'password';
            this.setAttribute('aria-pressed', tampil ? 'true' : 'false');
            this.textContent = tampil ? 'Sembunyikan' : 'Tampilkan';
            isian.focus();
        });
    }

    function hitungSyarat() {
        var nilai = baru ? baru.value : '';
        var hasil = {
            length: nilai.length >= 8,
            match: nilai !== '' && ulang && ulang.value === nilai
        };
        var lulus = 0;

        for (var s = 0; s < syarat.length; s++) {
            var kunci = syarat[s].getAttribute('data-adm-pw-rule');
            var ok = !!hasil[kunci];
            syarat[s].classList.toggle('is-ok', ok);
            if (ok) lulus++;
        }

        if (ringkas) {
            if (nilai === '' && (ulang ? ulang.value : '') === '') {
                ringkas.textContent = 'Syarat terpenuhi saat kamu mulai mengetik.';
            } else {
                ringkas.textContent = lulus === syarat.length
                    ? 'Siap disimpan: 2 dari 2 syarat terpenuhi.'
                    : lulus + ' dari ' + syarat.length + ' syarat terpenuhi.';
            }
        }
    }

    if (baru) baru.addEventListener('input', hitungSyarat);
    if (ulang) ulang.addEventListener('input', hitungSyarat);
    hitungSyarat();
})();
</script>

<script>
/* Pratinjau foto sebelum disimpan. Ditulis sebagai listener (bukan atribut
   `onchange`) supaya tidak ada fungsi global dan tetap aman bila elemen tidak
   ada. Tanpa FileReader, nama berkas tetap tampil sebagai umpan balik. */
(function () {
    'use strict';
    var input = document.querySelector('[data-adm-avatar]');
    if (!input) return;
    var preview = document.querySelector('[data-adm-avatar-preview]');
    var kecil = document.querySelector('[data-adm-preview-avatar]');
    var name = document.querySelector('[data-adm-avatar-name]');
    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (!file) return;
        if (name) name.textContent = 'Dipilih: ' + file.name;
        if (!preview || typeof window.FileReader !== 'function') return;
        var reader = new FileReader();
        reader.onload = function (event) {
            preview.src = event.target.result;
            if (kecil) kecil.src = event.target.result;
        };
        reader.readAsDataURL(file);
    });
})();
</script>
@endpush
