@extends('layouts.admin')
@section('back', route('dashboard.admin'))
@section('title', 'Universitas dan tarif')
@section('crumbs')<a href="{{ route('admin.catalog.index') }}">Katalog</a><span class="adm-crumbs__sep" aria-hidden="true">/</span><strong>Universitas &amp; tarif</strong>@endsection
@section('content')
@php
    /* Halaman ini mengurus tarif per kampus. Yang perlu terbaca sebelum
       menekan tombol simpan: berapa tarif sekarang, berapa yang akan dipakai,
       dan apakah kampus itu benar-benar pernah dipakai pelanggan. */
    $tarifTeks = static function ($angka): string {
        return (int) $angka === 0 ? 'Gratis' : 'Rp '.number_format((int) $angka, 0, ',', '.');
    };

    /* Pemakaian dibaca dari salinan nama di unit pesanan (lihat controller):
       angka ini menjawab "berapa pesanan memakai nama ini". */
    $pemakaian = static fn ($university): array => [
        'antar' => (int) ($antar[$university->name] ?? 0),
        'jemput' => (int) ($jemput[$university->name] ?? 0),
    ];
    $totalPemakaian = static fn ($university): int => array_sum($pemakaian($university));

    $jumlah = $universities->count();
    $jumlahAktif = $universities->where('is_active', true)->count();
    $antarTermurah = $jumlah > 0 ? (int) $universities->min('delivery_fee') : 0;
    $antarTermahal = $jumlah > 0 ? (int) $universities->max('delivery_fee') : 0;
    $jemputTermurah = $jumlah > 0 ? (int) $universities->min('collection_fee') : 0;
    $jemputTermahal = $jumlah > 0 ? (int) $universities->max('collection_fee') : 0;

    /* Kampus yang paling sering dipakai ditandai di kartunya, supaya kelihatan
       mana yang tarifnya paling menentukan pendapatan ongkos. */
    $palingSering = $jumlah > 0 ? $universities->sortByDesc($totalPemakaian)->first() : null;
    $palingSeringId = $palingSering && $totalPemakaian($palingSering) > 0 ? $palingSering->id : null;
    $jumlahPemakaian = $jumlah > 0 ? $universities->sum($totalPemakaian) : 0;

    $bukaFormulir = $universities->isEmpty() || $errors->any();
@endphp

<div class="adm-page-head" data-adm-reveal="head">
    <div class="adm-page-head__text">
        <span class="adm-kicker">Katalog &amp; penawaran</span>
        <h1>Universitas dan tarif</h1>
        <p class="adm-page-sub">Ongkos antar dan jemput per unit untuk tiap kampus — keduanya boleh berbeda.</p>
        <details class="adm-page-note">
            <summary>Selengkapnya</summary>
            <p>Tarif ditentukan per unit, bukan per pesanan: pesanan tiga papan ke kampus yang sama dikenai tiga kali tarif. Universitas yang nonaktif tidak muncul sebagai pilihan di checkout, tetapi pesanan lama tetap memakai tarif yang tersimpan di pesanannya. Tarif 0 berarti gratis.</p>
        </details>
    </div>
    <div class="adm-actions">
        <a class="btn secondary" href="{{ route('admin.catalog.index') }}">Kembali ke katalog</a>
    </div>
</div>

@if($jumlah > 0)
    {{-- Empat angka yang menjawab pertanyaan sebelum menaikkan tarif: berapa
         kampus, tarif terendah tiap arah, dan kampus mana yang paling
         menentukan. --}}
    <div class="adm-stats" data-adm-reveal="stats">
        <div class="adm-stat">
            <div class="adm-stat__top">
                <span class="adm-stat__icon adm-stat__icon--blue" aria-hidden="true">@include('layouts.component._icon', ['name' => 'graduation-cap', 'size' => 20])</span>
            </div>
            <div class="adm-stat__value" data-adm-count data-to="{{ $jumlah }}">{{ $jumlah }}</div>
            <div class="adm-stat__label">Universitas terdaftar</div>
            <div class="adm-stat__hint">{{ $jumlahAktif }} aktif · {{ $jumlah - $jumlahAktif }} nonaktif</div>
        </div>
        <div class="adm-stat">
            <div class="adm-stat__top">
                <span class="adm-stat__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'truck', 'size' => 20])</span>
            </div>
            <div class="adm-stat__value">{{ $tarifTeks($antarTermurah) }}</div>
            <div class="adm-stat__label">Tarif antar terendah</div>
            <div class="adm-stat__hint">{{ $antarTermurah === $antarTermahal ? 'semua kampus sama' : 'tertinggi '.$tarifTeks($antarTermahal) }}</div>
        </div>
        <div class="adm-stat">
            <div class="adm-stat__top">
                <span class="adm-stat__icon adm-stat__icon--amber" aria-hidden="true">@include('layouts.component._icon', ['name' => 'undo-2', 'size' => 20])</span>
            </div>
            <div class="adm-stat__value">{{ $tarifTeks($jemputTermurah) }}</div>
            <div class="adm-stat__label">Tarif jemput terendah</div>
            <div class="adm-stat__hint">{{ $jemputTermurah === $jemputTermahal ? 'semua kampus sama' : 'tertinggi '.$tarifTeks($jemputTermahal) }}</div>
        </div>
        <div class="adm-stat">
            <div class="adm-stat__top">
                <span class="adm-stat__icon adm-stat__icon--green" aria-hidden="true">@include('layouts.component._icon', ['name' => 'package', 'size' => 20])</span>
            </div>
            <div class="adm-stat__value">{{ $jumlahPemakaian }}</div>
            <div class="adm-stat__label">Unit memakai tarif kampus</div>
            <div class="adm-stat__hint">{{ $palingSeringId ? 'tersering: '.$palingSering->name : 'belum ada pesanan' }}</div>
        </div>
    </div>
@endif

{{-- Formulir dilipat supaya daftar tarif naik ke atas; terbuka sendiri saat
     belum ada kampus atau saat validasi gagal. --}}
<details class="adm-card adm-mt-3" data-adm-reveal="form" @if($bukaFormulir) open @endif>
    <summary class="adm-summary-inline">
        <strong role="heading" aria-level="2">Tambah universitas</strong>
        <span class="adm-chip adm-push">Tarif per unit</span>
    </summary>
    <p class="adm-help adm-flat adm-mt-2">{{ $universities->isEmpty() ? 'Belum ada kampus — isi formulir ini agar ongkos antar dan jemput bisa dipilih pelanggan saat checkout.' : 'Nama harus sama dengan sebutan yang dipakai pelanggan, mis. "Universitas Sriwijaya", supaya mudah dicari di checkout.' }}</p>

    <form class="adm-stack adm-mt-3" method="post" action="{{ route('admin.rental.universities.store') }}">
        @csrf
        <div class="adm-field-grid">
            <div class="adm-field adm-field--wide">
                <label for="uni-name">Nama universitas <span class="adm-req">(wajib)</span></label>
                <input id="uni-name" name="name" maxlength="160" required placeholder="Contoh: Universitas Sriwijaya" value="{{ \App\Support\InputSanitizer::text(old('name')) }}" @error('name') aria-invalid="true" aria-describedby="uni-name-error" @enderror>
                <span class="adm-help">Ditulis lengkap; ini yang dibaca pelanggan saat memilih kampus.</span>
                @error('name')<p class="adm-err" role="alert" id="uni-name-error">{{ $message }}</p>@enderror
            </div>
            <div class="adm-field">
                <label for="uni-delivery">Tarif antar (Rp)</label>
                <input placeholder="Contoh: 15000" id="uni-delivery" type="number" inputmode="numeric" name="delivery_fee" min="0" max="100000000" required value="{{ \App\Support\InputSanitizer::text(old('delivery_fee')) }}" data-adm-rupiah-input aria-describedby="uni-delivery-nilai" @error('delivery_fee') aria-invalid="true" @enderror>
                <span class="adm-help" id="uni-delivery-nilai" data-adm-rupiah>Belum diisi.</span>
            </div>
            <div class="adm-field">
                <label for="uni-collection">Tarif jemput kembali (Rp)</label>
                <input placeholder="Contoh: 20000" id="uni-collection" type="number" inputmode="numeric" name="collection_fee" min="0" max="100000000" required value="{{ \App\Support\InputSanitizer::text(old('collection_fee')) }}" data-adm-rupiah-input aria-describedby="uni-collection-nilai" @error('collection_fee') aria-invalid="true" @enderror>
                <span class="adm-help" id="uni-collection-nilai" data-adm-rupiah>Belum diisi.</span>
            </div>
        </div>
        <div class="adm-row">
            <button class="btn" type="submit">Tambah universitas</button>
            <a class="btn secondary" href="{{ route('admin.rental.universities.index') }}">Bersihkan isian</a>
        </div>
    </form>
</details>

<div class="adm-row adm-row--between adm-head-row" data-adm-reveal="list-title">
    <h2>Daftar universitas</h2>
    <span class="adm-chip">{{ $jumlah }} universitas</span>
</div>

@if($jumlah === 0)
    <div class="adm-empty" data-adm-reveal="empty">
        <span class="adm-empty__icon" aria-hidden="true"><span class="bk-i">@include('layouts.component._icon', ['name' => 'graduation-cap', 'size' => 24])</span></span>
        <span class="adm-empty__title">Belum ada universitas</span>
        <p>Tambahkan universitas agar ongkos antar dan jemput bisa dihitung otomatis saat checkout.</p>
    </div>
@else
    {{-- Penyaring & pengurutan bekerja di peramban: daftar kampus tidak
         berhalaman, dan admin biasanya mencari satu nama atau membandingkan
         tarif tertinggi. --}}
    <div class="adm-row adm-row--between adm-row--end adm-mt-3" data-adm-reveal="filter">
        <div class="adm-field adm-field--grow">
            <label for="uni-cari">Cari universitas</label>
            <input id="uni-cari" type="search" placeholder="Cari nama kampus…" autocomplete="off" data-adm-uni-filter aria-describedby="uni-cari-hasil">
        </div>
        <div class="adm-field adm-field--auto">
            <label for="uni-urut">Urutkan</label>
            <select id="uni-urut" data-adm-uni-sort>
                <option value="nama">Nama A–Z</option>
                <option value="antar">Tarif antar tertinggi</option>
                <option value="jemput">Tarif jemput tertinggi</option>
                <option value="pakai">Paling sering dipakai</option>
            </select>
        </div>
        <p class="adm-help adm-flat" id="uni-cari-hasil" role="status" aria-live="polite" data-adm-uni-count>{{ $jumlah }} universitas ditampilkan</p>
    </div>

    <div class="adm-stack adm-mt-3" data-adm-uni-list>
        @foreach($universities as $university)
            @php
                $pakai = $pemakaian($university);
                $totalPakai = $pakai['antar'] + $pakai['jemput'];
                $kelasStatus = 'adm-badge adm-badge--'.($university->is_active ? 'confirmed' : 'cancelled');
                $sebutanPakai = $totalPakai === 0
                    ? 'Belum ada pesanan dengan nama ini.'
                    : 'Dipakai pada '.$totalPakai.' unit pesanan ('.$pakai['antar'].' antar · '.$pakai['jemput'].' jemput).';
            @endphp
            <article class="adm-card adm-card--hover" data-adm-reveal="unis" data-adm-uni
                     data-adm-nama="{{ $university->name }}"
                     data-adm-cari="{{ Str::lower($university->name) }}"
                     data-adm-antar="{{ (int) $university->delivery_fee }}"
                     data-adm-jemput="{{ (int) $university->collection_fee }}"
                     data-adm-pakai="{{ $totalPakai }}">
                <div class="adm-row adm-row--between adm-row--top">
                    <div class="adm-min0">
                        <div class="adm-row adm-row--tight adm-row--wrap">
                            <h3 class="adm-uni__nama">{{ $university->name }}</h3>
                            <span class="{{ $kelasStatus }}">{{ $university->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            @if($university->id === $palingSeringId)
                                <span class="adm-badge adm-badge--info">Paling sering dipakai</span>
                            @endif
                        </div>
                        <p class="muted adm-meta">{{ $university->is_active ? 'Muncul sebagai pilihan antar/jemput di checkout.' : 'Tidak muncul di checkout; pesanan lama tetap memakai tarif tersimpan.' }}</p>
                    </div>
                    <div class="adm-row adm-row--tight adm-row--wrap adm-row--end">
                        <form method="post" action="{{ route('admin.rental.universities.toggle', $university) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn secondary adm-btn--sm">{{ $university->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                        </form>
                        @include('layouts.component.admin._delete_form', [
                            'action' => route('admin.rental.universities.destroy', $university),
                            'label' => 'Hapus universitas',
                            'confirmLabel' => 'Ya, hapus universitas',
                            'note' => 'Tarif '.$university->name.' akan hilang dari pilihan checkout. Pesanan lama tetap memakai tarif yang tersimpan di pesanannya.',
                        ])
                    </div>
                </div>

                <div class="adm-grid adm-grid--3 adm-mt-3">
                    <div>
                        <span class="adm-help">Antar</span>
                        <p class="adm-note-line adm-strong">{{ $tarifTeks($university->delivery_fee) }}</p>
                        <p class="muted adm-flat">per unit</p>
                    </div>
                    <div>
                        <span class="adm-help">Jemput kembali</span>
                        <p class="adm-note-line adm-strong">{{ $tarifTeks($university->collection_fee) }}</p>
                        <p class="muted adm-flat">per unit</p>
                    </div>
                    <div>
                        <span class="adm-help">Sekali antar + jemput</span>
                        <p class="adm-note-line adm-strong">{{ $tarifTeks((int) $university->delivery_fee + (int) $university->collection_fee) }}</p>
                        <p class="muted adm-flat">per unit</p>
                    </div>
                </div>

                <p class="muted adm-flat adm-mt-2">{{ $sebutanPakai }}</p>

                <details class="adm-mt-3">
                    <summary class="bk-disclosure">Ubah nama dan tarif</summary>
                    <form class="adm-stack adm-mt-3" method="post" action="{{ route('admin.rental.universities.update', $university) }}"
                          data-adm-uni-form
                          data-adm-awal-antar="{{ (int) $university->delivery_fee }}"
                          data-adm-awal-jemput="{{ (int) $university->collection_fee }}">
                        @csrf
                        @method('PUT')
                        <div class="adm-field-grid">
                            <div class="adm-field adm-field--wide">
                                <label for="uni-name-{{ $university->id }}">Nama</label>
                                <input id="uni-name-{{ $university->id }}" name="name" value="{{ $university->name }}" maxlength="160" required @error('name') aria-invalid="true" @enderror>
                            </div>
                            <div class="adm-field">
                                <label for="uni-delivery-{{ $university->id }}">Tarif antar (Rp)</label>
                                <input id="uni-delivery-{{ $university->id }}" type="number" inputmode="numeric" name="delivery_fee" min="0" max="100000000" value="{{ $university->delivery_fee }}" required data-adm-rupiah-input aria-describedby="uni-delivery-nilai-{{ $university->id }}" @error('delivery_fee') aria-invalid="true" @enderror>
                                <span class="adm-help" id="uni-delivery-nilai-{{ $university->id }}" data-adm-rupiah>{{ $tarifTeks($university->delivery_fee) }} per unit</span>
                            </div>
                            <div class="adm-field">
                                <label for="uni-collection-{{ $university->id }}">Tarif jemput kembali (Rp)</label>
                                <input id="uni-collection-{{ $university->id }}" type="number" inputmode="numeric" name="collection_fee" min="0" max="100000000" value="{{ $university->collection_fee }}" required data-adm-rupiah-input aria-describedby="uni-collection-nilai-{{ $university->id }}" @error('collection_fee') aria-invalid="true" @enderror>
                                <span class="adm-help" id="uni-collection-nilai-{{ $university->id }}" data-adm-rupiah>{{ $tarifTeks($university->collection_fee) }} per unit</span>
                            </div>
                        </div>

                        {{-- Perbandingan sebelum → sesudah: kesalahan ketik satu nol
                             langsung kelihatan di sini, bukan setelah pelanggan
                             ditagih. --}}
                        <p class="adm-help adm-flat adm-diff" data-adm-uni-diff aria-live="polite">
                            <span class="adm-diff__tetap">Tidak ada perubahan.</span>
                        </p>

                        <div class="adm-row">
                            <button class="btn" type="submit">Simpan perubahan</button>
                            <button class="btn secondary" type="reset">Kembalikan isian</button>
                        </div>
                    </form>
                </details>
            </article>
        @endforeach
    </div>

    {{-- Tujuan saat penyaringan tidak menemukan apa pun. --}}
    <div class="adm-empty" data-adm-uni-none hidden>
        <span class="adm-empty__icon" aria-hidden="true"><span class="bk-i">@include('layouts.component._icon', ['name' => 'search', 'size' => 24])</span></span>
        <span class="adm-empty__title">Tidak ada universitas yang cocok</span>
        <p>Ubah kata kunci, atau kosongkan kolom cari untuk melihat semua kampus.</p>
    </div>
@endif
@endsection
