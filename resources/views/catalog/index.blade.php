@extends('catalog.layout')
@section('title', 'Katalog papan bunga')
@section('hero')
<div class="intro bk-atelier-hero">
    <div class="bk-atelier-content" data-bk-reveal="hero"><span class="bk-atelier-label">Papan bunga · Berkah Kreatif</span><h1>Setiap momen punya cerita.</h1><p>Papan bunga yang dirangkai ulang untuk ceritamu. Pilih bentuknya, tentukan tanggal, lalu ceritakan desainnya.</p><a href="#koleksi" class="bk-hero-link">Jelajahi koleksi <span aria-hidden="true">↗</span></a>@if($mulaiDari)<span class="bk-hero-price">Mulai <b>Rp {{ number_format($mulaiDari['harga'], 0, ',', '.') }}</b> per {{ $mulaiDari['unit'] }}</span>@endif
    <span class="bk-hero-note">Dirangkai tangan · Tanggal ditahan 24 jam · Admin mengonfirmasi</span></div>
</div>
@endsection
@section('content')
@php
    $filterValue = fn ($key) => is_scalar(old($key, request($key))) ? (string) old($key, request($key)) : '';
    $queryValue = fn ($key) => is_scalar(request($key)) ? (string) request($key) : '';
    $queryQ = $queryValue('q');
    $queryCategory = $queryValue('category');
@endphp
{{-- Langkah pemesanan + kanal kontak kini satu strip berjalan (partial),
     dengan lima langkah yang mengikuti alur nyata: pilih → atur tanggal &
     ucapan → konfirmasi admin → bayar & setujui desain → pantau. --}}
@include('catalog._ribbon')
<div id="koleksi" class="bk-filter-bar" data-bk-reveal="up"><div><span class="bk-kicker">Temukan yang tepat</span><h2>Papan untuk momenmu</h2><p class="muted">Cari berdasarkan nama, kategori, atau tanggal.</p></div></div>
<dialog class="bk-dialog bk-filter-sheet" id="bk-filter" aria-labelledby="bk-filter-title"><div class="bk-dialog-head bk-filter-head"><div><span class="bk-eyebrow">Pilihan katalog</span><h2 id="bk-filter-title">Cari papan</h2><p class="bk-filter-sheet__sub">Saring berdasarkan kata kunci, kategori, dan ketersediaan tanggal.</p></div><button type="button" data-close-dialog aria-label="Tutup pencarian">@include('layouts.component._icon', ['name' => 'close', 'size' => 20])</button></div><div data-filter-slot></div></dialog>
<form id="catalog-filter" class="card body stack bk-filter-form" data-filter-form data-filter-errors="{{ $errors->hasAny(['q', 'category', 'starts_on', 'ends_on']) ? '1' : '0' }}" method="get" action="{{ route('welcome') }}">
    <h2>Cari papan untuk tanggalmu</h2>
    <div class="row"><div><div class="bk-search" data-bk-search data-bk-search-scope="katalog" data-bk-search-key="katalog" data-bk-search-url="{{ route('search.suggest') }}"><label for="catalog-search">Kata kunci</label><span class="bk-filter-search__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'search', 'size' => 20])</span><input id="catalog-search" type="search" name="q" maxlength="160" value="{{ $filterValue('q') }}" placeholder="Contoh: papan ucapan bunga" data-bk-search-input @error('q') aria-invalid="true" aria-describedby="catalog-search-error" @enderror>@error('q')<p class="bk-field-error" id="catalog-search-error" role="alert">{{ $message }}</p>@enderror<p class="bk-search__scope" id="catalog-search-scope">Mencari di: nama papan dan kategori. Tanggal hanya menyaring ketersediaan.</p><div class="bk-search__panel" id="catalog-search-panel" data-bk-search-panel role="listbox" aria-label="Saran pencarian papan" hidden></div></div></div>
    <div><label for="catalog-category">Kategori</label><select id="catalog-category" name="category" @error('category') aria-invalid="true" aria-describedby="catalog-category-error" @enderror><option value="">Semua kategori</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string) $filterValue('category') === (string) $category->id)>{{ $category->name }}</option>@endforeach</select>@error('category')<p class="bk-field-error" id="catalog-category-error" role="alert">{{ $message }}</p>@enderror</div></div>
    <div class="row"><div><label for="catalog-start">Tanggal acara dan penerimaan</label><input id="catalog-start" type="date" name="starts_on" value="{{ $filterValue('starts_on') }}" min="{{ now('Asia/Jakarta')->toDateString() }}" max="{{ now('Asia/Jakarta')->addDays(\App\Services\RentalAvailability::BOOKING_HORIZON_DAYS - 1)->toDateString() }}" data-fc-disabled='@json($blockedDates)' @error('starts_on') aria-invalid="true" aria-describedby="catalog-start-error" @enderror>@error('starts_on')<p class="bk-field-error" id="catalog-start-error" role="alert">{{ $message }}</p>@enderror</div>
    <div><label for="catalog-end">Tanggal pengembalian</label><input id="catalog-end" type="date" name="ends_on" value="{{ $filterValue('ends_on') }}" min="{{ now('Asia/Jakarta')->toDateString() }}" max="{{ now('Asia/Jakarta')->addDays(\App\Services\RentalAvailability::BOOKING_HORIZON_DAYS - 1)->toDateString() }}" data-fc-disabled='@json($blockedDates)' @error('ends_on') aria-invalid="true" aria-describedby="catalog-end-error" @enderror>@error('ends_on')<p class="bk-field-error" id="catalog-end-error" role="alert">{{ $message }}</p>@enderror</div></div>
    @if(count($blockedDates))<p class="bk-cal-hint" id="catalog-booked-hint"><strong>{{ count($blockedDates) }} tanggal</strong> sudah penuh untuk semua papan dan tidak bisa dipilih di kalender.</p>@endif
    <p class="muted">Tanggal bersifat opsional. Isi keduanya untuk menyaring papan yang diperkirakan tersedia selama seluruh periode. Pemesanan dibuka untuk {{ \App\Services\RentalAvailability::BOOKING_HORIZON_DAYS }} hari ke depan. Untuk sewa satu hari, pilih tanggal yang sama.</p>
    <p><button class="btn" type="submit">@include('layouts.component._icon', ['name' => 'search', 'size' => 20]) Cari papan</button> <a class="btn secondary" href="{{ route('welcome') }}">@include('layouts.component._icon', ['name' => 'refresh', 'size' => 20]) Hapus filter</a></p>
</form>
@if($koreksi)
<p class="notice" role="status">Tidak ada hasil persis untuk “{{ $queryQ }}”. Menampilkan hasil untuk <strong>{{ $koreksi }}</strong> — periksa ejaan di kotak pencarian bila yang muncul bukan papan yang kamu maksud.</p>
@endif
@if($errors->hasAny(['q', 'category', 'starts_on', 'ends_on']))<p class="notice">Pencarian belum diterapkan. Daftar di bawah masih mengikuti filter sebelumnya; perbaiki isian dan cari lagi.</p>@endif
@if($queryQ !== '' || $queryCategory !== '' || $dates)
<div class="bk-applied-filters" aria-label="Filter yang digunakan"><span>Filter aktif</span>
    @if($queryQ !== '')<a href="{{ route('welcome', array_filter(['category' => $queryCategory, 'starts_on' => $dates['starts_on'] ?? null, 'ends_on' => $dates['ends_on'] ?? null])) }}" aria-label="Hapus pencarian {{ $queryQ }}">{{ $queryQ }} <b aria-hidden="true">×</b></a>@endif
    @if($queryCategory !== '')<a href="{{ route('welcome', array_filter(['q' => $queryQ, 'starts_on' => $dates['starts_on'] ?? null, 'ends_on' => $dates['ends_on'] ?? null])) }}" aria-label="Hapus filter kategori">{{ $categories->firstWhere('id', (int) $queryCategory)?->name ?? 'Kategori dipilih' }} <b aria-hidden="true">×</b></a>@endif
    @if($dates)<a href="{{ route('welcome', request()->only(['q', 'category'])) }}" aria-label="Hapus filter tanggal">{{ \Carbon\Carbon::parse($dates['starts_on'])->format('d/m') }}–{{ \Carbon\Carbon::parse($dates['ends_on'])->format('d/m/Y') }} <b aria-hidden="true">×</b></a>@endif
    <a class="bk-filter-clear" href="{{ route('welcome') }}">Hapus semua</a>
</div>
@endif
@if($categories->isNotEmpty())
<nav class="bk-category-strip" aria-label="Kategori papan bunga">
    <a href="{{ route('welcome', request()->only(['q', 'starts_on', 'ends_on'])) }}" @if(!request('category')) aria-current="page" @endif>Semua</a>
    @foreach($categories as $category)<a href="{{ route('welcome', array_merge(request()->only(['q', 'starts_on', 'ends_on']), ['category' => $category->id])) }}" @if((string) request('category') === (string) $category->id) aria-current="page" @endif>{{ $category->name }}</a>@endforeach
</nav>
@endif
<div class="bk-section-heading" data-bk-reveal="up"><div><span class="bk-kicker">Koleksi Berkah Kreatif</span><h2>Jelajahi katalog</h2></div><span class="muted">{{ $products->total() }} pilihan</span></div>
@if($dates)<p class="notice" role="status">Menampilkan papan yang diperkirakan tersedia pada {{ \Carbon\Carbon::parse($dates['starts_on'])->format('d/m/Y') }}–{{ \Carbon\Carbon::parse($dates['ends_on'])->format('d/m/Y') }}. Perkiraan ini belum menahan tanggal; tanggal dikunci setelah pesanan dikirim sampai admin mengonfirmasi paling lambat 24 jam.</p>@else<p class="bk-catalog-hook"><strong>Dirangkai ulang untukmu.</strong> Foto hanya contoh; papan, warna, dan ucapan mengikuti ceritamu. Pilih tanggal di atas untuk melihat sisa unit.</p>@endif
<div class="grid" data-catalog-products data-bk-reveal-group="cards" data-bk-reveal-stagger="0.055">
@forelse($products as $product)
<article class="card bk-product-card" data-bk-tilt data-bk-product>
    @php
        // Varian aktif dipakai untuk tiga hal: pratinjau foto, batas jumlah
        // unit, dan nilai awal kolom warna di formulir keranjang.
        $cardVariants = $product->activeVariantList();
        $cardVariant = $cardVariants->first(fn ($variant) => $variant->stock > 0) ?? $cardVariants->first();
        // Galeri warna itu lebih dulu; foto varian lama jadi cadangan.
        $cardImage = $product->coverPath($cardVariant);
        // Berkas yang sudah tidak ada ditampilkan sebagai bidang kosong, bukan
        // ikon gambar rusak — record lama bisa menunjuk foto yang sudah dihapus.
        $cardUrl = \App\Support\PublicMedia::url($cardImage);
        $cardAvailable = $cardVariants->isNotEmpty()
            ? $cardVariants->contains(fn ($variant) => $variant->stock > 0)
            : $product->stock > 0;
    @endphp
    <a class="bk-product-image-link" href="{{ route('catalog.show', array_merge(['product' => $product->id], $dates ?? [], array_filter(['q' => request('q'), 'category' => request('category')], fn ($v) => is_scalar($v) && $v !== ''))) }}" aria-label="Lihat detail {{ $product->name }}">
    @if($cardUrl)<img loading="lazy" decoding="async" class="photo" src="{{ $cardUrl }}" alt="" data-bk-preview-img>@else<div class="photo placeholder" aria-hidden="true" data-bk-preview-placeholder><span class="bk-i">@include('layouts.component._icon', ['name' => 'flower-2', 'size' => 24])</span></div>@endif</a>
    <div class="body"><p class="muted">{{ $product->category->name }}</p><h3><a class="bk-product-name" href="{{ route('catalog.show', array_merge(['product' => $product->id], $dates ?? [], array_filter(['q' => request('q'), 'category' => request('category')], fn ($v) => is_scalar($v) && $v !== ''))) }}">{{ $product->name }}</a></h3>
    @include('catalog._price', ['product' => $product, 'dates' => $dates])
    @if($cardVariants->isNotEmpty())
        @include('catalog._variant_picker', ['product' => $product, 'variants' => $cardVariants])
    @endif
    @include('catalog.product-feedback', ['product' => $product])
    @if($dates)<p class="muted">Perkiraan {{ $product->available_for_period }} unit tersedia</p>@elseif($product->stock < 1)<p class="muted">Belum tersedia</p>@endif
    @if($errors->hasAny(['starts_on', 'ends_on']))
    <p class="muted">Perbaiki tanggal dan cari kembali sebelum menambahkan papan.</p>
    @elseif($cardAvailable)
    <form method="post" action="{{ route('cart.store', $product) }}" class="bk-product-add" data-bk-cart-form>@csrf
    <div class="bk-qty" data-bk-qty>
        <button class="bk-qty__btn" type="button" data-bk-qty-step="-1" aria-label="Kurangi jumlah unit {{ $product->name }}">−</button>
        <input class="bk-qty__input" type="number" name="quantity" value="1" min="1" max="{{ max(1, min(20, $cardVariant?->stock ?? $product->stock)) }}" step="1" inputmode="numeric" aria-label="Jumlah unit {{ $product->name }}">
        <button class="bk-qty__btn" type="button" data-bk-qty-step="1" aria-label="Tambah jumlah unit {{ $product->name }}">+</button>
    </div>@if($cardVariants->isNotEmpty())<input type="hidden" name="variant_id" value="{{ $cardVariant?->id }}">@endif @if($dates)<input type="hidden" name="starts_on" value="{{ $dates['starts_on'] }}"><input type="hidden" name="ends_on" value="{{ $dates['ends_on'] }}">@endif<button class="bk-atc" type="submit" data-bk-press aria-label="Tambah {{ $product->name }} ke keranjang"><span class="bk-atc__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20.4" r="1.4"></circle><circle cx="19" cy="20.4" r="1.4"></circle><path d="M2.5 3.2h2.1l2.36 11.09a1.9 1.9 0 0 0 1.86 1.51h8.6a1.9 1.9 0 0 0 1.86-1.51L21.4 7.1H6.1"></path></svg></span><span class="bk-atc__label"><span class="bk-atc__label-long">Tambah ke keranjang</span><span class="bk-atc__label-short">Tambah</span></span><span class="bk-atc__bar" aria-hidden="true"></span></button></form>
    @else<p class="bk-product-unavailable">Belum tersedia untuk dipesan</p>@endif</div>
</article>
@empty<div class="card body bk-search-empty">
    @if($queryQ !== '')
        <p><strong>Tidak ada yang cocok dengan “{{ $queryQ }}”.</strong></p>
        <p class="muted">Pencarian memeriksa nama papan dan kategori{{ $dates ? ', lalu menyaring ketersediaan pada tanggal yang dipilih' : '' }}. Periksa ejaan, pakai kata yang lebih pendek, atau mulai dari kategori di atas.</p>
        @php $waBantu = \App\Support\WhatsApp::link(\App\Support\Laundry::whatsapp(), 'Halo, saya mencari papan bunga tapi belum menemukannya.'); @endphp
        <p class="row bk-filter-actions">
            <a class="btn secondary" href="{{ route('welcome', request()->only(['category', 'starts_on', 'ends_on'])) }}">Hapus kata kunci</a>
            <a class="btn secondary" href="{{ route('welcome') }}">Lihat semua papan</a>
            @if($waBantu)<a class="btn secondary" href="{{ $waBantu }}" target="_blank" rel="noopener noreferrer">Tanya admin</a>@endif
        </p>
    @elseif($dates)
        <p>Tidak ada papan yang tersedia pada {{ \Carbon\Carbon::parse($dates['starts_on'])->format('d/m/Y') }}–{{ \Carbon\Carbon::parse($dates['ends_on'])->format('d/m/Y') }}. Semua papan sudah dibooking pada rentang itu atau tanggalnya di luar jendela pemesanan.</p>
        <p class="muted">Tanggal bisa digeser satu atau dua hari: papan yang penuh pada satu tanggal sering masih kosong di tanggal sebelahnya.</p>
        <a class="btn secondary" href="{{ route('welcome', request()->only(['q', 'category'])) }}">Hapus filter tanggal</a>
    @else
        <p>Belum ada papan yang bisa dipesan saat ini.</p>
        <p class="muted">Katalog sedang kosong atau seluruh papan dinonaktifkan sementara. Hubungi admin untuk memastikan jadwal berikutnya.</p>
        @php $waKosong = \App\Support\WhatsApp::link(\App\Support\Laundry::whatsapp(), 'Halo, kapan papan berikutnya tersedia?'); @endphp
        @if($waKosong)<a class="btn secondary" href="{{ $waKosong }}" target="_blank" rel="noopener noreferrer">Tanya ketersediaan</a>@endif
    @endif
</div>@endforelse
</div><div class="pagination">{{ $products->links() }}</div>
@endsection
