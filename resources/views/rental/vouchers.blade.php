@extends('layouts.admin')
@section('back', route('dashboard.admin'))
@section('title', 'Voucher sewa')
@section('crumbs')<strong>Voucher sewa</strong>@endsection
@section('content')
@php
    /* Satu tempat menentukan keadaan voucher. Dulu lencana hanya membaca
       `is_active`, sehingga voucher yang masa berlakunya sudah lewat atau
       kuotanya sudah habis tetap tertulis "Aktif" — admin mengira kode itu
       masih bisa dipakai pelanggan. Urutan pemeriksaannya sama persis dengan
       `Voucher::isCurrentlyValid`: nonaktif, belum mulai, kedaluwarsa, kuota.
       Kalau urutannya beda, lencana dan perilaku checkout bisa berbeda. */
    $hariIni = now('Asia/Jakarta')->toDateString();
    $keadaanVoucher = function ($voucher) use ($hariIni): array {
        if (! $voucher->is_active) {
            return ['label' => 'Nonaktif', 'tone' => 'cancelled'];
        }
        if ($voucher->valid_from !== null && $voucher->valid_from->toDateString() > $hariIni) {
            return ['label' => 'Belum mulai', 'tone' => 'info'];
        }
        if ($voucher->valid_until !== null && $voucher->valid_until->toDateString() < $hariIni) {
            return ['label' => 'Kedaluwarsa', 'tone' => 'pending'];
        }
        if ($voucher->usage_limit !== null && (int) $voucher->used_count >= (int) $voucher->usage_limit) {
            return ['label' => 'Kuota habis', 'tone' => 'pending'];
        }

        return ['label' => 'Aktif', 'tone' => 'confirmed'];
    };

    /* Sisa hari hanya berguna saat dekat: "berakhir 12 hari lagi" menolong,
       "berakhir 240 hari lagi" hanya menambah angka. Dibandingkan sebagai
       tanggal (Y-m-d), bukan selisih jam, supaya tidak bergeser karena zona
       waktu atau jam server. */
    $sisaHari = function ($voucher) use ($hariIni): ?string {
        if (! $voucher->is_active || $voucher->valid_until === null) {
            return null;
        }
        $sisa = (int) round((strtotime($voucher->valid_until->toDateString()) - strtotime($hariIni)) / 86400);
        if ($sisa < 0) {
            return null;
        }
        if ($sisa === 0) {
            return 'Berakhir hari ini.';
        }
        if ($sisa === 1) {
            return 'Berakhir besok.';
        }
        if ($sisa <= 30) {
            return 'Berakhir '.$sisa.' hari lagi.';
        }

        return null;
    };

    /* Lipatan formulir dibuka saat daftar kosong (tidak ada yang bisa
       diurus) atau saat validasi gagal (galat tidak boleh tersembunyi di
       balik ringkasan yang tertutup). */
    $bukaFormulir = $vouchers->isEmpty() || $errors->any();
@endphp

<div class="adm-page-head" data-adm-reveal="head">
    <div class="adm-page-head__text">
        <span class="adm-kicker">Katalog &amp; penawaran</span>
        <h1>Voucher sewa</h1>
        <p class="adm-page-sub">Kode diskon dipasang pelanggan saat checkout; besaran dan kuotanya kamu tentukan di sini.</p>
        <details class="adm-page-note">
            <summary>Selengkapnya</summary>
            <p>Pelanggan memasukkan kode ini di halaman checkout. Admin menentukan besaran potongan, apakah potongan ikut menutup ongkos, kuota, dan berapa kali satu pelanggan boleh memakainya. Pesanan yang sudah dibuat tidak berubah saat voucher dinonaktifkan.</p>
        </details>
    </div>
</div>

{{-- Formulir dilipat saat voucher sudah ada: halaman ini lebih sering dibuka
     untuk mengurus kode yang berjalan daripada membuat kode baru. Saat daftar
     masih kosong — atau saat validasi gagal — lipatannya terbuka sendiri,
     supaya tidak ada galat yang tersembunyi di balik ringkasan. --}}
<details class="adm-card" data-adm-reveal="form" @if($bukaFormulir) open @endif>
    {{-- `role="heading"` pada <strong> memberi judul bagian untuk pembaca
         layar tanpa menaruh <h2> di dalam <summary>, yang isinya hanya boleh
         konten frasa. --}}
    <summary class="adm-summary-inline">
        <strong role="heading" aria-level="2">Buat voucher</strong>
        <span class="adm-chip adm-push">Berlaku untuk sewa</span>
    </summary>

    <p class="adm-help adm-flat adm-mt-2">{{ $vouchers->isEmpty() ? 'Belum ada voucher — isi formulir ini untuk membuat kode pertama.' : 'Kode disimpan sebagai huruf kapital; pelanggan mengetiknya di halaman checkout.' }}</p>

    <form class="adm-stack adm-mt-3" method="post" action="{{ route('admin.rental.vouchers.store') }}">
        @csrf
        <div class="adm-field-grid">
            <div class="adm-field">
                <label for="voucher-code">Kode voucher <span class="adm-req">(wajib)</span></label>
                <input id="voucher-code" name="code" maxlength="30" required autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Contoh: WISUDA10" value="{{ \App\Support\InputSanitizer::text(old('code')) }}" data-adm-code @error('code') aria-invalid="true" aria-describedby="voucher-code-error" @enderror>
                <span class="adm-help" id="voucher-code-hint">Kode ditulis kapital otomatis. Pelanggan mengetiknya persis seperti ini.</span>
                @error('code')<p class="adm-err" role="alert" id="voucher-code-error">{{ $message }}</p>@enderror
            </div>
            <div class="adm-field">
                <label for="voucher-description">Keterangan singkat <span class="adm-req">(wajib)</span></label>
                <input id="voucher-description" name="description" maxlength="200" required value="{{ \App\Support\InputSanitizer::text(old('description')) }}" placeholder="Contoh: Potongan wisuda Desember" @error('description') aria-invalid="true" @enderror>
            </div>
        </div>

        <div class="adm-field-grid">
            <div class="adm-field">
                <label for="voucher-type">Jenis potongan</label>
                <select id="voucher-type" name="type" data-adm-voucher-type>
                    @foreach(['percent' => 'Persen dari tagihan', 'fixed' => 'Nominal tetap'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('type', 'percent') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="adm-field">
                <label for="voucher-value">Nilai potongan <span class="adm-req">(wajib)</span></label>
                <input placeholder="Contoh: 10" id="voucher-value" type="number" inputmode="numeric" name="value" min="1" max="100" required value="{{ \App\Support\InputSanitizer::text(old('value')) }}" data-adm-voucher-value @error('value') aria-invalid="true" aria-describedby="voucher-value-error" @enderror>
                <span class="adm-help" id="voucher-value-hint" data-adm-voucher-value-hint>Persen 1–100, mis. 10 berarti potongan 10%.</span>
                {{-- Contoh dihitung dari minimum belanja (tagihan terkecil yang
                     boleh memakai kode ini); diisi skrip, tanpa animasi angka. --}}
                <span class="adm-help" data-adm-voucher-estimate aria-live="polite">Isi nilai untuk melihat contoh potongan.</span>
                @error('value')<p class="adm-err" role="alert" id="voucher-value-error">{{ $message }}</p>@enderror
            </div>
            <div class="adm-field">
                <label for="voucher-scope">Potongan berlaku untuk</label>
                <select id="voucher-scope" name="scope">
                    <option value="rental" @selected(old('scope', 'rental') === 'rental')>Hanya harga sewa</option>
                    <option value="rental_transport" @selected(old('scope') === 'rental_transport')>Harga sewa + ongkos antar/jemput</option>
                </select>
                <span class="adm-help">Bila ongkos ikut dipotong, potongan ongkos dihitung setelah pelanggan menyetujui ongkos.</span>
            </div>
        </div>

        <div class="adm-field-grid">
            <div class="adm-field">
                <label for="voucher-min">Minimum belanja (Rp)</label>
                <input placeholder="Contoh: 100000" id="voucher-min" type="number" inputmode="numeric" name="min_order" min="0" max="400000000" value="{{ \App\Support\InputSanitizer::text(old('min_order', 0)) }}">
                <span class="adm-help">0 berarti tanpa minimum.</span>
            </div>
            {{-- Batas potongan hanya bermakna untuk jenis persen; skrip
                 melipatnya saat jenisnya nominal tetap, tanpa JavaScript kolom
                 tetap tampil dan server yang mengabaikannya. --}}
            <div class="adm-field" data-adm-percent-only>
                <label for="voucher-max">Batas potongan persen (Rp)</label>
                <input placeholder="Contoh: 50000" id="voucher-max" type="number" inputmode="numeric" name="max_discount" min="1" max="400000000" value="{{ \App\Support\InputSanitizer::text(old('max_discount')) }}">
                <span class="adm-help">Kosongkan bila tanpa batas. Hanya untuk jenis persen.</span>
            </div>
        </div>

        <div class="adm-field-grid">
            <div class="adm-field">
                <label for="voucher-quota">Kuota total pemakaian</label>
                <input placeholder="Contoh: 20" id="voucher-quota" type="number" inputmode="numeric" name="usage_limit" min="1" max="1000000" value="{{ \App\Support\InputSanitizer::text(old('usage_limit')) }}">
                <span class="adm-help">Kosongkan bila tanpa batas.</span>
            </div>
            <div class="adm-field">
                <label for="voucher-per-customer">Batas per pelanggan</label>
                <select id="voucher-per-customer" name="per_customer_limit">
                    <option value="1" @selected(old('per_customer_limit', '1') === '1')>Sekali per pelanggan</option>
                    @foreach([3, 5, 10] as $limit)
                        <option value="{{ $limit }}" @selected((string) old('per_customer_limit') === (string) $limit)>{{ $limit }} kali per pelanggan</option>
                    @endforeach
                    <option value="" @selected(old('per_customer_limit') === '')>Tanpa batas per pelanggan</option>
                </select>
            </div>
        </div>

        <div class="adm-field-grid">
            <div class="adm-field">
                <label for="voucher-from">Berlaku mulai</label>
                <input id="voucher-from" type="date" name="valid_from" value="{{ \App\Support\InputSanitizer::text(old('valid_from')) }}">
                <span class="adm-help">Kosongkan bila berlaku sekarang.</span>
            </div>
            <div class="adm-field">
                <label for="voucher-until">Berlaku sampai</label>
                <input id="voucher-until" type="date" name="valid_until" value="{{ \App\Support\InputSanitizer::text(old('valid_until')) }}" @error('valid_until') aria-invalid="true" aria-describedby="voucher-until-error" @enderror>
                <span class="adm-help">Kosongkan bila tanpa batas tanggal.</span>
                @error('valid_until')<p class="adm-err" role="alert" id="voucher-until-error">{{ $message }}</p>@enderror
            </div>
        </div>

        <label class="adm-switch">
            <input type="checkbox" name="is_active" value="1" checked>
            <span class="adm-switch__track" aria-hidden="true"></span>
            <span>Langsung aktifkan voucher ini.</span>
        </label>

        <div class="adm-row">
            <button class="btn" type="submit">Simpan voucher</button>
            <a class="btn secondary" href="{{ route('admin.rental.vouchers.index') }}">Bersihkan isian</a>
        </div>
    </form>
</details>

<div class="adm-row adm-row--between adm-head-row" data-adm-reveal="list-title">
    <h2>Daftar voucher</h2>
    <span class="adm-chip">{{ $vouchers->count() }} voucher</span>
</div>

@if($vouchers->isNotEmpty())
    {{-- Penyaring cepat bekerja di peramban: daftar voucher tidak berhalaman,
         jadi menyaring lewat server hanya menambah satu muat halaman. --}}
    <div class="adm-row adm-row--between adm-row--end adm-mt-3" data-adm-reveal="filter">
        <div class="adm-field adm-field--grow">
            <label for="voucher-cari">Cari voucher</label>
            <input id="voucher-cari" type="search" placeholder="Cari kode atau keterangan…" autocomplete="off" data-adm-voucher-filter aria-describedby="voucher-cari-hasil">
        </div>
        <p class="adm-help adm-flat" id="voucher-cari-hasil" role="status" aria-live="polite" data-adm-voucher-count>{{ $vouchers->count() }} voucher ditampilkan</p>
    </div>
@endif

@forelse($vouchers as $voucher)
    @php
        $keadaan = $keadaanVoucher($voucher);
        $sisa = $sisaHari($voucher);
        $quotaUsed = (int) $voucher->used_count;
        $quotaLimit = $voucher->usage_limit !== null ? (int) $voucher->usage_limit : null;
        $quotaPercent = $quotaLimit ? min(100, (int) round($quotaUsed / max(1, $quotaLimit) * 100)) : 0;
        $idKode = 'kode-voucher-'.$loop->iteration;
        // Nama kelas dirakit di sini, bukan di dalam atribut: pemeriksa gaya
        // admin membaca atribut `class` apa adanya dan menolak potongan
        // bertanda kurung kurawal.
        $kelasLencana = 'adm-badge adm-badge--'.$keadaan['tone'];
    @endphp
    {{-- Kunci pencarian memuat apa yang terbaca di kartu: kode, keterangan,
         status, cakupan, dan besaran potongan. Admin mencari "ongkos" atau
         "50.000" sama seringnya dengan kode. --}}
    <article class="adm-card adm-card--hover" data-adm-reveal="vouchers" data-adm-voucher
             data-adm-cari="{{ Str::lower($voucher->code.' '.$voucher->description.' '.$keadaan['label'].' '.$voucher->scopeLabel().' '.$voucher->display_value) }}">
        <div class="adm-row adm-row--between adm-row--top">
            <div class="adm-min0">
                <div class="adm-voucher__state">
                    <h3 class="adm-title--code" id="{{ $idKode }}">{{ $voucher->code }}</h3>
                    <span class="{{ $kelasLencana }}">{{ $keadaan['label'] }}</span>
                    {{-- Tombol salin hanya ditampilkan bila skrip memang bisa
                         menyalin (HTTPS + Clipboard API); tanpa itu kode tetap
                         bisa diblok manual seperti teks biasa. --}}
                    <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm adm-copy" data-adm-copy="{{ $idKode }}" hidden>Salin</button>
                </div>
                <p class="muted adm-meta">{{ $voucher->description }}</p>
            </div>
            <div class="adm-row adm-row--tight adm-row--wrap adm-row--end">
                <form method="post" action="{{ route('admin.rental.vouchers.toggle', $voucher) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn secondary adm-btn--sm">{{ $voucher->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                </form>
                @include('layouts.component.admin._delete_form', [
                    'action' => route('admin.rental.vouchers.destroy', $voucher),
                    'label' => 'Hapus voucher',
                    'confirmLabel' => 'Ya, hapus voucher',
                    'note' => 'Kode '.$voucher->code.' akan dihapus permanen. Pesanan yang sudah memakai kode ini tidak berubah.',
                    'blocked' => $voucher->rental_usages_count > 0
                        ? 'Sudah dipakai '.$voucher->rental_usages_count.' pesanan, jadi catatan pemakaiannya tidak boleh hilang. Nonaktifkan saja.'
                        : null,
                ])
            </div>
        </div>

        <div class="adm-grid adm-grid--3 adm-mt-3">
            <div>
                <span class="adm-help">Potongan</span>
                <p class="adm-note-line adm-strong">{{ $voucher->display_value }}</p>
                <p class="muted adm-flat">{{ $voucher->scopeLabel() }}</p>
            </div>
            <div>
                <span class="adm-help">Minimum belanja</span>
                <p class="adm-note-line adm-strong">{{ (int) $voucher->min_order > 0 ? 'Rp '.number_format((int) $voucher->min_order, 0, ',', '.') : 'tanpa minimum' }}</p>
                <p class="muted adm-flat">Per pelanggan: {{ $voucher->per_customer_limit === null ? 'tanpa batas' : (int) $voucher->per_customer_limit.' kali' }}</p>
            </div>
            <div>
                <span class="adm-help">Masa berlaku</span>
                <p class="adm-note-line adm-strong">{{ $voucher->valid_from?->format('d/m/Y') ?? 'sekarang' }} – {{ $voucher->valid_until?->format('d/m/Y') ?? 'tanpa batas' }}</p>
                <p class="muted adm-flat">Dipakai pada {{ (int) $voucher->rental_usages_count }} pesanan sewa @if($sisa) · {{ $sisa }}@endif</p>
            </div>
        </div>

        <div class="adm-bar adm-voucher__quota">
            <div class="adm-bar__meta">
                <span>Kuota: {{ $quotaLimit === null ? 'tanpa batas' : $quotaUsed.' dari '.$quotaLimit.' terpakai' }}</span>
                @if($quotaLimit)<span>{{ $quotaPercent }}%</span>@endif
            </div>
            @if($quotaLimit)
                <div class="adm-bar__track">
                    <div class="adm-bar__fill" data-adm-progress="{{ $quotaPercent }}"></div>
                </div>
            @endif
        </div>
    </article>
@empty
    <div class="adm-empty" data-adm-reveal="empty">
        <span class="adm-empty__icon" aria-hidden="true"><span class="bk-i">@include('layouts.component._icon', ['name' => 'ticket', 'size' => 24])</span></span>
        <span class="adm-empty__title">Belum ada voucher</span>
        <p>Buat kode pertama pada formulir di atas; pelanggan memakainya saat checkout.</p>
    </div>
@endforelse

@if($vouchers->isNotEmpty())
    {{-- Tujuan pesan saat penyaringan tidak menemukan apa pun. Tanpa ini,
         daftar yang kosong setelah mengetik terasa seperti data hilang. --}}
    <div class="adm-empty" data-adm-voucher-none hidden>
        <span class="adm-empty__icon" aria-hidden="true"><span class="bk-i">@include('layouts.component._icon', ['name' => 'search', 'size' => 24])</span></span>
        <span class="adm-empty__title">Tidak ada voucher yang cocok</span>
        <p>Ubah kata kunci, atau kosongkan kolom cari untuk melihat semua voucher.</p>
    </div>
@endif
@endsection
