@extends('layouts.admin')
@section('back', route('dashboard.admin'))
@section('title', 'Katalog papan')
@section('crumbs')<strong>Katalog papan</strong>@endsection
@section('content')
@php
    /* Satu tempat menghitung apa yang terbaca di kartu papan: harga + satuan,
       stok yang BENAR-BENAR berlaku (stok warna bila ada warna aktif), dan
       ringkasan warnanya. Tanpa ini, kartu dan formulir bisa saling
       bertentangan — dulu stok papan tetap ditampilkan walau semua warna
       sudah punya stok sendiri. */
    $rupiah = static fn ($angka): string => 'Rp '.number_format((int) $angka, 0, ',', '.');
    $satuan = static fn ($product): string => ($product->price_unit === 'event' ? 'per acara' : 'per hari');

    $stokBerlaku = static function ($product): array {
        $varianAktif = $product->variants->where('is_active', true);

        return [
            'jumlah' => $varianAktif->isNotEmpty() ? (int) $varianAktif->sum('stock') : (int) $product->stock,
            'dariWarna' => $varianAktif->isNotEmpty(),
            'warna' => $varianAktif->count(),
        ];
    };

    /* Saringan & ringkasan boleh tidak dikirim (mis. pratinjau atau render
       langsung di tes): nilainya dilengkapi di sini supaya view tidak pernah
       bergantung pada variabel yang belum tentu ada. */
    $ringkasan = array_merge(
        ['total' => $products->total(), 'aktif' => 0, 'tanpaFoto' => 0, 'kategoriKosong' => 0],
        $ringkasan ?? []
    );
    $kataKunci = $kataKunci ?? '';
    $kategoriTerpilih = $kategoriTerpilih ?? null;
    $statusTerpilih = $statusTerpilih ?? null;
    $filterAktif = $filterAktif ?? false;

    $totalPapan = (int) $ringkasan['total'];
    $adaFilter = (bool) $filterAktif;
@endphp

@unless(\App\Support\PublicMedia::tautanSiap())
    {{-- Foto akan 404 walau berkasnya ada bila `public/storage` bukan tautan ke
         `storage/app/public`. Dulu syaratnya cuma `file_exists()`, sehingga
         folder kosong biasa dianggap sehat dan admin tidak diberi tahu. --}}
    <div class="notice" role="status">Foto unggahan belum tertaut ke folder publik. Jalankan <code>php artisan storage:link</code> sekali di server, lalu muat ulang halaman ini. Rinciannya: <code>php artisan media:check</code>.</div>
@endunless

<div class="adm-page-head" data-adm-reveal="head">
    <div class="adm-page-head__text">
        <span class="adm-kicker">Katalog &amp; penawaran</span>
        <h1>Kelola katalog</h1>
        <p class="adm-page-sub">Kategori → papan → warna &amp; paket. Harga di sini adalah data dasar, bukan ketersediaan tanggal.</p>
        <details class="adm-page-note">
            <summary>Selengkapnya</summary>
            <p>Papan hanya tampil di katalog publik bila papannya dan kategorinya sama-sama aktif. Setelah papan punya warna aktif, stok yang dipakai adalah jumlah stok tiap warna, bukan jumlah unit papan. Paket durasi berlaku untuk jumlah hari yang tepat, termasuk hari penerimaan dan pengembalian. Papan yang sudah pernah dipesan tidak bisa dihapus — nonaktifkan saja agar riwayat pesanan tetap utuh.</p>
        </details>
    </div>
    <div class="adm-actions">
        <a class="btn secondary" href="{{ route('admin.rental.universities.index') }}">Universitas &amp; tarif</a>
        <a class="btn secondary" href="{{ route('welcome') }}" target="_blank" rel="noopener">Lihat katalog publik</a>
    </div>
</div>

@if($totalPapan > 0)
    {{-- Angka ringkasan dihitung dari seluruh katalog (bukan hasil saringan),
         supaya tetap bisa dipakai sebagai gambaran saat admin sedang mencari. --}}
    <div class="adm-stats adm-stats--compact" data-adm-reveal="stats">
        <div class="adm-stat">
            <div class="adm-stat__top">
                <span class="adm-stat__icon adm-stat__icon--blue" aria-hidden="true">@include('layouts.component._icon', ['name' => 'flower-2', 'size' => 20])</span>
            </div>
            <div class="adm-stat__value" data-adm-count data-to="{{ $totalPapan }}">{{ $totalPapan }}</div>
            <div class="adm-stat__label">Papan di katalog</div>
            <div class="adm-stat__hint">{{ $ringkasan['aktif'] }} aktif · {{ $totalPapan - $ringkasan['aktif'] }} nonaktif</div>
        </div>
        <div class="adm-stat">
            <div class="adm-stat__top">
                <span class="adm-stat__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'tag', 'size' => 20])</span>
            </div>
            <div class="adm-stat__value" data-adm-count data-to="{{ $categories->count() }}">{{ $categories->count() }}</div>
            <div class="adm-stat__label">Kategori</div>
            <div class="adm-stat__hint">{{ $ringkasan['kategoriKosong'] === 0 ? 'semua terisi papan' : $ringkasan['kategoriKosong'].' masih kosong' }}</div>
        </div>
        <div class="adm-stat">
            <div class="adm-stat__top">
                <span class="adm-stat__icon adm-stat__icon--amber" aria-hidden="true">@include('layouts.component._icon', ['name' => 'camera', 'size' => 20])</span>
            </div>
            <div class="adm-stat__value" data-adm-count data-to="{{ $ringkasan['tanpaFoto'] }}">{{ $ringkasan['tanpaFoto'] }}</div>
            <div class="adm-stat__label">Papan belum difoto</div>
            <div class="adm-stat__hint">{{ $ringkasan['tanpaFoto'] === 0 ? 'semua papan punya foto' : 'katalog publik terlihat lebih meyakinkan dengan foto' }}</div>
        </div>
        <div class="adm-stat">
            <div class="adm-stat__top">
                <span class="adm-stat__icon adm-stat__icon--green" aria-hidden="true">@include('layouts.component._icon', ['name' => 'filter', 'size' => 20])</span>
            </div>
            <div class="adm-stat__value" data-adm-count data-to="{{ $products->total() }}">{{ $products->total() }}</div>
            <div class="adm-stat__label">Sedang ditampilkan</div>
            <div class="adm-stat__hint">{{ $adaFilter ? 'dari '.$totalPapan.' papan (saringan aktif)' : 'seluruh katalog' }}</div>
        </div>
    </div>
@endif

@if($totalPapan > 0)
    {{-- Saringan dikirim ke server: daftar berhalaman, jadi menyaring di
         peramban hanya akan menyaring dua puluh baris yang sedang tampil.
         Perubahan kategori/status langsung memuat ulang (`data-adm-autofilter`
         bawaan panel admin); kata kunci memakai tombol Tampilkan. --}}
    <form class="adm-toolbar adm-mt-3" method="get" action="{{ route('admin.catalog.index') }}" data-adm-reveal="filter" role="search">
        <div class="adm-field-grid">
            <div class="adm-field adm-field--grow">
                <label for="papan-cari">Cari papan</label>
                <input id="papan-cari" type="search" name="q" value="{{ $kataKunci }}" placeholder="Cari nama papan…" autocomplete="off">
            </div>
            <div class="adm-field">
                <label for="papan-kategori">Kategori</label>
                <select id="papan-kategori" name="category">
                    <option value="">Semua kategori</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected((int) $kategoriTerpilih === (int) $category->id)>{{ $category->name }}{{ $category->is_active ? '' : ' (nonaktif)' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="adm-field">
                <label for="papan-status">Status</label>
                <select id="papan-status" name="status">
                    <option value="">Semua status</option>
                    <option value="aktif" @selected($statusTerpilih === 'aktif')>Aktif</option>
                    <option value="nonaktif" @selected($statusTerpilih === 'nonaktif')>Nonaktif</option>
                </select>
            </div>
        </div>
        <div class="adm-row">
            <button class="btn" type="submit">Tampilkan</button>
            @if($adaFilter)
                <a class="btn secondary" href="{{ route('admin.catalog.index') }}">Hapus filter</a>
            @endif
            <span class="adm-help adm-flat" role="status" aria-live="polite">{{ $products->total() }} papan cocok</span>
        </div>
    </form>
@endif

<div class="adm-grid adm-grid--split">
    <section class="adm-card" data-adm-reveal="kategori">
        <div class="adm-card__head">
            <h2>Kategori</h2>
            <span class="adm-chip">{{ $categories->count() }} kategori</span>
        </div>
        <form class="adm-stack" method="post" action="{{ route('admin.catalog.categories.store') }}">
            @csrf
            <div class="adm-field">
                <label for="category-name">Nama kategori</label>
                <input id="category-name" name="name" maxlength="120" required placeholder="Contoh: Wisuda" value="{{ \App\Support\InputSanitizer::text(old('name')) }}">
            </div>
            <div><button class="btn" type="submit">Tambah kategori</button></div>
        </form>
        <p class="adm-help adm-mt-3">Kategori nonaktif dan seluruh papannya tersembunyi dari katalog publik; riwayat pesanan tetap tersimpan.</p>

        @forelse($categories as $category)
            {{-- Kategori kosong ditandai: kategori baru yang belum diisi papan
                 gampang terlupa dan membuat katalog publik terasa menggantung. --}}
            <div @class(['adm-divider-top', 'adm-kategori-kosong' => $category->products_count === 0])>
                <div class="adm-row adm-row--between adm-row--wrap">
                    <strong>{{ $category->name }}</strong>
                    <span class="adm-row adm-row--tight adm-row--wrap">
                        <span class="adm-chip">{{ $category->products_count }} papan</span>
                        <span class="adm-badge {{ $category->is_active ? 'adm-badge--confirmed' : 'adm-badge--cancelled' }}">{{ $category->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </span>
                </div>
                @if($category->products_count === 0)
                    <p class="adm-help adm-flat">Belum ada papan di kategori ini; kategori kosong tidak muncul di katalog publik.</p>
                @endif
                <details class="adm-subsection">
                    <summary class="bk-disclosure">Ubah kategori</summary>
                    <form class="adm-stack adm-mt-2" method="post" action="{{ route('admin.catalog.categories.update', $category) }}">
                        @csrf
                        @method('PUT')
                        <div class="adm-field">
                            <label for="category-name-{{ $category->id }}">Nama kategori</label>
                            <input id="category-name-{{ $category->id }}" name="name" value="{{ $category->name }}" maxlength="120" required>
                        </div>
                        <div><button class="btn secondary adm-btn--sm" type="submit">Simpan nama</button></div>
                    </form>
                    <form class="adm-mt-2" method="post" action="{{ route('admin.catalog.categories.toggle', $category) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn secondary adm-btn--sm">{{ $category->is_active ? 'Nonaktifkan' : 'Aktifkan' }} kategori</button>
                    </form>
                    <div class="adm-mt-2">
                        @include('layouts.component.admin._delete_form', [
                            'action' => route('admin.catalog.categories.destroy', $category),
                            'label' => 'Hapus kategori',
                            'confirmLabel' => 'Ya, hapus kategori',
                            'note' => 'Kategori '.$category->name.' akan hilang dari panel. Papan di dalamnya tidak ikut terhapus.',
                            'blocked' => $category->products_count > 0
                                ? 'Masih berisi '.$category->products_count.' papan. Pindahkan atau hapus papannya dulu; kalau hanya ingin menyembunyikan, pakai Nonaktifkan.'
                                : null,
                        ])
                    </div>
                </details>
            </div>
        @empty
            <p class="adm-help adm-mt-3">Belum ada kategori. Mulai dari formulir di atas.</p>
        @endforelse
    </section>

    {{-- Formulir papan dilipat: halaman ini lebih sering dibuka untuk mengurus
         papan yang sudah ada. Terbuka sendiri saat belum ada kategori (tidak
         ada gunanya menyembunyikan satu-satunya jalan) atau saat validasi
         gagal. --}}
    <details class="adm-card" data-adm-reveal="tambah" @if($categories->isEmpty() || $errors->any()) open @endif>
        <summary class="adm-summary-inline">
            <strong role="heading" aria-level="2">Tambah papan</strong>
            <span class="adm-chip adm-push">Data dasar</span>
        </summary>
        <p class="adm-help adm-flat adm-mt-2">{{ $categories->isEmpty() ? 'Buat kategori terlebih dahulu — papan harus punya kategori.' : 'Harga dasar dipakai katalog publik; paket durasi bisa ditambahkan setelah papan tersimpan.' }}</p>
        <form class="adm-stack adm-mt-3" method="post" action="{{ route('admin.catalog.store') }}" enctype="multipart/form-data">
            @csrf
            @include('catalog.product-fields', ['product' => null])
            <div><button type="submit" class="btn" @disabled($categories->isEmpty())>Simpan papan</button></div>
        </form>
    </details>
</div>

<div class="adm-row adm-row--between adm-head-row" data-adm-reveal="list-title">
    <h2>Papan di katalog</h2>
    <span class="adm-chip">{{ $adaFilter ? $products->total().' hasil · ' : '' }}{{ $totalPapan }} papan</span>
</div>

@forelse($products as $product)
    @php
        $stok = $stokBerlaku($product);
        $harga = $rupiah($product->base_price);
        $kelasStatus = 'adm-badge adm-badge--'.($product->is_active ? 'confirmed' : 'cancelled');
        $jumlahPaket = $product->packages->count();
        $jumlahDipesan = (int) $product->order_units_count;
    @endphp
    <details class="adm-card" id="papan-{{ $product->id }}" data-adm-reveal="produk" data-adm-produk>
        <summary class="adm-summary-inline">
            <span class="adm-prod__thumb" aria-hidden="true">
                @if($product->image_path)
                    <img src="{{ asset('storage/'.$product->image_path) }}" alt="" loading="lazy" decoding="async">
                @else
                    <span class="adm-prod__kosong">@include('layouts.component._icon', ['name' => 'image-off', 'size' => 16])</span>
                @endif
            </span>
            <span class="adm-prod__head">
                <strong>{{ $product->name }}</strong>
                <span class="muted adm-flat">{{ $product->category->name }} · {{ $harga }} {{ $satuan($product) }}</span>
            </span>
            <span class="{{ $kelasStatus }}">{{ $product->is_active ? 'Aktif' : 'Nonaktif' }}</span>
            <span class="adm-chip adm-push">
                {{ $stok['dariWarna'] ? $stok['warna'].' warna · '.$stok['jumlah'].' unit' : $stok['jumlah'].' unit' }}
            </span>
        </summary>

        <div class="adm-mt-4">
            <div class="admin-photo">
                @if($product->image_path)
                    <img src="{{ asset('storage/'.$product->image_path) }}" alt="Foto {{ $product->name }}" loading="lazy" decoding="async">
                @else
                    <span class="muted">Belum ada foto</span>
                @endif
            </div>

            <div class="adm-grid adm-grid--3 adm-mt-3">
                <div>
                    <span class="adm-help">Harga dasar</span>
                    <p class="adm-note-line adm-strong">{{ $harga }} <span class="muted">{{ $satuan($product) }}</span></p>
                </div>
                <div>
                    <span class="adm-help">Stok yang berlaku</span>
                    <p class="adm-note-line adm-strong">{{ $stok['jumlah'] }} unit</p>
                    <p class="muted adm-flat">{{ $stok['dariWarna'] ? 'jumlah stok '.$stok['warna'].' warna aktif' : 'stok papan (belum ada warna aktif)' }}</p>
                </div>
                <div>
                    <span class="adm-help">Warna &amp; paket</span>
                    <p class="adm-note-line adm-strong">{{ $product->variants->count() }} warna · {{ $jumlahPaket }} paket</p>
                    <p class="muted adm-flat">{{ $jumlahDipesan === 0 ? 'belum pernah dipesan' : 'dipakai '.$jumlahDipesan.' unit pesanan' }}</p>
                </div>
            </div>

            <form class="adm-stack adm-mt-3" method="post" action="{{ route('admin.catalog.update', $product) }}" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                @include('catalog.product-fields', ['product' => $product])
                <p class="adm-help adm-block-gap">Stok papan dipakai selama papan belum punya warna. Bila sudah ada warna di bawah, stok yang berlaku adalah stok tiap warna.</p>
                <div><button class="btn" type="submit">Simpan perubahan</button></div>
            </form>

            <div class="adm-row adm-row--tight adm-row--wrap adm-mt-2">
                <form method="post" action="{{ route('admin.catalog.toggle', $product) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn secondary adm-btn--sm">{{ $product->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                </form>
                @include('layouts.component.admin._delete_form', [
                    'action' => route('admin.catalog.destroy', $product),
                    'label' => 'Hapus papan',
                    'confirmLabel' => 'Ya, hapus papan',
                    'note' => 'Papan '.$product->name.' beserta '.$product->variants->count().' warna dan '.$jumlahPaket.' paket durasinya akan dihapus permanen, termasuk fotonya.',
                    'blocked' => $product->order_units_count > 0
                        ? 'Sudah pernah dipesan ('.$product->order_units_count.' unit), jadi tidak bisa dihapus. Pakai Nonaktifkan: katalog menyembunyikannya dan riwayat pesanan tetap utuh.'
                        : null,
                ])
            </div>

            <h3 class="adm-subhead">Warna &amp; foto (varian)</h3>
            <p class="adm-help">Tiap warna punya stok sendiri dan pratinjau foto ikut berganti. Harga sama untuk semua warna; selama papan belum punya warna, stok papan yang dipakai.</p>

            @forelse($product->variants as $variant)
                <div class="adm-note adm-mt-3">
                    <div class="adm-row adm-row--between adm-row--tight adm-row--wrap">
                        <strong class="adm-row adm-row--tight">
                            <span class="bk-swatch" style="--bk-swatch:{{ $variant->color }}" aria-hidden="true"></span>
                            {{ $variant->name }}
                        </strong>
                        <span class="adm-chip">{{ $variant->stock }} unit</span>
                        <span class="adm-badge {{ $variant->is_active ? 'adm-badge--confirmed' : 'adm-badge--cancelled' }}">{{ $variant->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </div>
                    <details class="adm-subsection">
                        <summary class="bk-disclosure">Ubah warna ini</summary>
                        <form class="adm-stack adm-mt-3" method="post" action="{{ route('admin.catalog.variants.update', $variant) }}" enctype="multipart/form-data">
                            @csrf
                            @method('PUT')
                            <div class="adm-field-grid">
                                <div class="adm-field">
                                    <label for="variant-name-{{ $variant->id }}">Nama warna</label>
                                    <input id="variant-name-{{ $variant->id }}" name="name" maxlength="60" value="{{ $variant->name }}" required>
                                </div>
                                <div class="adm-field">
                                    <label for="variant-color-{{ $variant->id }}">Warna</label>
                                    <input id="variant-color-{{ $variant->id }}" type="color" name="color" value="{{ $variant->color }}" required data-adm-swatch-input>
                                    <span class="adm-help adm-row adm-row--tight"><span class="bk-swatch" style="--bk-swatch:{{ $variant->color }}" data-adm-swatch aria-hidden="true"></span> Warna yang dipakai di katalog</span>
                                </div>
                                <div class="adm-field">
                                    <label for="variant-stock-{{ $variant->id }}">Stok (unit)</label>
                                    <input id="variant-stock-{{ $variant->id }}" type="number" inputmode="numeric" name="stock" min="0" max="10000" value="{{ $variant->stock }}" required>
                                </div>
                                <div class="adm-field">
                                    <label for="variant-order-{{ $variant->id }}">Urutan</label>
                                    <input id="variant-order-{{ $variant->id }}" type="number" inputmode="numeric" name="sort_order" min="0" max="999" value="{{ $variant->sort_order }}">
                                </div>
                                <div class="adm-field">
                                    <label for="variant-image-{{ $variant->id }}">Foto contoh (opsional)</label>
                                    <input id="variant-image-{{ $variant->id }}" type="file" name="image" accept="image/png,image/jpeg,image/webp" data-adm-photo-input>
                                    <img class="adm-photo-preview" alt="Pratinjau foto warna yang akan diunggah" data-adm-photo-preview hidden>
                                </div>
                            </div>
                            @if($variant->image_path)
                                <div class="admin-photo adm-mt-2"><img src="{{ asset('storage/'.$variant->image_path) }}" alt="Foto warna {{ $variant->name }}" loading="lazy" decoding="async"></div>
                            @endif
                            <div><button class="btn secondary adm-btn--sm" type="submit">Simpan warna</button></div>
                        </form>
                        <div class="adm-row adm-row--tight adm-mt-6 adm-row--wrap">
                            <form method="post" action="{{ route('admin.catalog.variants.toggle', $variant) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn secondary adm-btn--sm">{{ $variant->is_active ? 'Nonaktifkan warna' : 'Aktifkan warna' }}</button>
                            </form>
                            <form method="post" action="{{ route('admin.catalog.variants.destroy', $variant) }}" data-variant-delete>
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn secondary adm-btn--sm">Hapus warna</button>
                            </form>
                        </div>
                    </details>
                </div>
            @empty
                <p class="adm-help">Belum ada warna untuk papan ini.</p>
            @endforelse

            <details class="adm-subsection">
                <summary class="bk-disclosure">Tambah warna baru</summary>
                <form class="adm-stack adm-mt-4" method="post" action="{{ route('admin.catalog.variants.store', $product) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="adm-field-grid">
                        <div class="adm-field">
                            <label for="variant-new-name-{{ $product->id }}">Nama warna baru</label>
                            <input id="variant-new-name-{{ $product->id }}" name="name" maxlength="60" placeholder="Contoh: Merah Marun" required>
                        </div>
                        <div class="adm-field">
                            <label for="variant-new-color-{{ $product->id }}">Warna</label>
                            <input id="variant-new-color-{{ $product->id }}" type="color" name="color" value="#85092d" required data-adm-swatch-input>
                            <span class="adm-help adm-row adm-row--tight"><span class="bk-swatch" style="--bk-swatch:{{ \App\Support\InputSanitizer::text(old('new_variant_color', '#85092d')) }}" data-adm-swatch aria-hidden="true"></span> Warna yang dipakai di katalog</span>
                        </div>
                        <div class="adm-field">
                            <label for="variant-new-stock-{{ $product->id }}">Stok (unit)</label>
                            <input id="variant-new-stock-{{ $product->id }}" type="number" inputmode="numeric" name="stock" min="0" max="10000" value="1" required>
                        </div>
                        <div class="adm-field">
                            <label for="variant-new-order-{{ $product->id }}">Urutan</label>
                            <input id="variant-new-order-{{ $product->id }}" type="number" inputmode="numeric" name="sort_order" min="0" max="999" value="0">
                        </div>
                        <div class="adm-field">
                            <label for="variant-new-image-{{ $product->id }}">Foto contoh (opsional)</label>
                            <input id="variant-new-image-{{ $product->id }}" type="file" name="image" accept="image/png,image/jpeg,image/webp" data-adm-photo-input>
                            <img class="adm-photo-preview" alt="Pratinjau foto warna yang akan diunggah" data-adm-photo-preview hidden>
                        </div>
                    </div>
                    <div><button class="btn secondary adm-btn--sm" type="submit">Tambah warna</button></div>
                </form>
            </details>

            <h3 class="adm-subhead">Galeri foto</h3>
            <p class="adm-help">Satu papan boleh punya beberapa foto. Foto tanpa warna berlaku untuk semua warna; foto yang dipasangkan ke satu warna hanya tampil saat warna itu dipilih pengunjung — di katalog ketika kursor berhenti pada swatch, dan di halaman detail ketika warna diklik.</p>

            @if($product->images->isNotEmpty())
                <div class="adm-photo-grid">
                    @foreach($product->images as $photo)
                        @php
                            $photoVariantName = $photo->rental_product_variant_id
                                ? ($product->variants->firstWhere('id', (int) $photo->rental_product_variant_id)?->name ?? 'Warna sudah dihapus')
                                : 'Semua warna';
                        @endphp
                        <figure class="adm-photo-card">
                            <img class="adm-thumb" src="{{ asset('storage/'.$photo->path) }}" alt="{{ $photo->alt ?: 'Foto '.$product->name }}" width="72" height="72" loading="lazy" decoding="async">
                            <figcaption class="adm-help">{{ $photoVariantName }} · urutan {{ (int) $photo->sort_order + 1 }}</figcaption>
                            <form class="adm-stack adm-mt-2" method="post" action="{{ route('admin.catalog.photos.update', $photo) }}">
                                @csrf
                                @method('PUT')
                                <div class="adm-field">
                                    <label for="photo-variant-{{ $photo->id }}">Berlaku untuk</label>
                                    <select id="photo-variant-{{ $photo->id }}" name="variant_id">
                                        <option value="">Semua warna</option>
                                        @foreach($product->variants as $variant)
                                            <option value="{{ $variant->id }}" @selected((int) $photo->rental_product_variant_id === (int) $variant->id)>{{ $variant->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="adm-field">
                                    <label for="photo-alt-{{ $photo->id }}">Teks alternatif</label>
                                    <input id="photo-alt-{{ $photo->id }}" name="alt" maxlength="160" value="{{ $photo->alt }}" placeholder="Contoh: rangkaian putih di papan kayu">
                                </div>
                                <label class="adm-inline-check"><input type="checkbox" name="primary" value="1"> Jadikan foto utama</label>
                                <div><button class="btn secondary adm-btn--sm" type="submit">Simpan foto</button></div>
                            </form>
                            @include('layouts.component.admin._delete_form', [
                                'action' => route('admin.catalog.photos.destroy', $photo),
                                'label' => 'Hapus foto',
                                'confirmLabel' => 'Ya, hapus foto',
                                'note' => 'Foto ini akan dihapus dari galeri papan '.$product->name.'. Berkasnya ikut dibuang bila tidak dipakai foto lain. Pesanan lama tidak terpengaruh.',
                            ])
                        </figure>
                    @endforeach
                </div>
            @else
                <p class="adm-help">Belum ada foto di galeri. Selama galeri kosong, katalog memakai foto papan di atas dan foto contoh per warna.</p>
            @endif

            <details class="adm-subsection">
                <summary class="bk-disclosure">Tambah foto ke galeri</summary>
                <form class="adm-stack adm-mt-4" method="post" action="{{ route('admin.catalog.photos.store', $product) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="adm-field-grid">
                        <div class="adm-field">
                            <label for="photos-{{ $product->id }}">Foto (boleh lebih dari satu)</label>
                            <input id="photos-{{ $product->id }}" type="file" name="photos[]" accept="image/png,image/jpeg,image/webp" multiple required data-adm-photo-input>
                            <span class="adm-help">Paling banyak 8 foto sekali unggah; tiap foto maksimal 5 MB (JPG, PNG, atau WebP).</span>
                        </div>
                        <div class="adm-field">
                            <label for="photos-variant-{{ $product->id }}">Berlaku untuk</label>
                            <select id="photos-variant-{{ $product->id }}" name="variant_id">
                                <option value="">Semua warna</option>
                                @foreach($product->variants as $variant)
                                    <option value="{{ $variant->id }}">{{ $variant->name }}</option>
                                @endforeach
                            </select>
                            <span class="adm-help">Pilih satu warna bila foto ini hanya untuk warna tersebut.</span>
                        </div>
                        <div class="adm-field">
                            <label for="photos-alt-{{ $product->id }}">Teks alternatif (opsional)</label>
                            <input id="photos-alt-{{ $product->id }}" name="alt" maxlength="160" placeholder="Contoh: rangkaian putih di papan kayu">
                            <span class="adm-help">Kosongkan untuk teks bawaan “Contoh {{ $product->name }} warna …”.</span>
                        </div>
                        <div class="adm-field">
                            <label for="photos-new-name-{{ $product->id }}">Atau buat warna baru (opsional)</label>
                            <input id="photos-new-name-{{ $product->id }}" name="new_variant_name" maxlength="60" placeholder="Contoh: Putih Gading">
                            <span class="adm-help">Isi bila foto ini memperkenalkan warna yang belum ada. Warna dibuat sekaligus dengan fotonya; kosongkan bila memakai warna di daftar.</span>
                        </div>
                        <div class="adm-field">
                            <label for="photos-new-color-{{ $product->id }}">Warna baru</label>
                            <input id="photos-new-color-{{ $product->id }}" type="color" name="new_variant_color" value="#85092d" data-adm-swatch-input>
                            <span class="adm-help adm-row adm-row--tight"><span class="bk-swatch" style="--bk-swatch:{{ \App\Support\InputSanitizer::text(old('new_variant_color', '#85092d')) }}" data-adm-swatch aria-hidden="true"></span> Warna yang dipakai di katalog</span>
                        </div>
                        <div class="adm-field">
                            <label for="photos-new-stock-{{ $product->id }}">Stok warna baru (unit)</label>
                            <input id="photos-new-stock-{{ $product->id }}" type="number" inputmode="numeric" name="new_variant_stock" min="0" max="10000" value="0">
                            <span class="adm-help">Boleh diubah lagi di bagian warna di atas.</span>
                        </div>
                    </div>
                    <div><button class="btn secondary adm-btn--sm" type="submit">Unggah foto</button></div>
                </form>
            </details>

            <h3 class="adm-subhead">Paket durasi</h3>
            <p class="adm-help">Paket berlaku untuk jumlah hari yang tepat, termasuk hari penerimaan dan pengembalian.</p>

            @foreach($product->packages as $package)
                @php
                    $perHari = (int) $package->days > 0 ? (int) round((int) $package->price / (int) $package->days) : 0;
                @endphp
                <div class="adm-note adm-mt-3">
                    <div class="adm-row adm-row--between">
                        <strong>{{ $package->name }} · {{ $package->days }} hari</strong>
                        <span class="adm-badge {{ $package->is_active ? 'adm-badge--confirmed' : 'adm-badge--cancelled' }}">{{ $package->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </div>
                    <p class="muted adm-flat">{{ $rupiah($package->price) }} · setara {{ $perHari === 0 ? 'Gratis' : $rupiah($perHari).' per hari' }}</p>
                    <details class="adm-subsection">
                        <summary class="bk-disclosure">Ubah paket ini</summary>
                        <form class="adm-stack adm-mt-3" method="post" action="{{ route('admin.catalog.packages.update', $package) }}" data-adm-paket-form>
                            @csrf
                            @method('PUT')
                            <div class="adm-field-grid">
                                <div class="adm-field">
                                    <label for="package-name-{{ $package->id }}">Nama paket</label>
                                    <input id="package-name-{{ $package->id }}" name="name" maxlength="120" value="{{ $package->name }}" required>
                                </div>
                                <div class="adm-field">
                                    <label for="package-days-{{ $package->id }}">Durasi (hari)</label>
                                    <input id="package-days-{{ $package->id }}" type="number" inputmode="numeric" name="days" min="1" max="366" value="{{ $package->days }}" required>
                                </div>
                                <div class="adm-field">
                                    <label for="package-price-{{ $package->id }}">Harga paket (Rp)</label>
                                    <input id="package-price-{{ $package->id }}" type="number" inputmode="numeric" name="price" min="0" max="100000000" value="{{ $package->price }}" required>
                                    {{-- Harga paket dibanding durasi: angka ini yang dipakai
                                         admin untuk menilai paket masih masuk akal. --}}
                                    <span class="adm-help" data-adm-per-hari>{{ $perHari === 0 ? 'Gratis' : $rupiah($perHari).' per hari' }}</span>
                                </div>
                            </div>
                            <div><button class="btn secondary adm-btn--sm" type="submit">Simpan paket</button></div>
                        </form>
                        <div class="adm-row adm-row--tight adm-row--wrap adm-mt-6">
                            <form method="post" action="{{ route('admin.catalog.packages.toggle', $package) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn secondary adm-btn--sm">{{ $package->is_active ? 'Nonaktifkan paket' : 'Aktifkan paket' }}</button>
                            </form>
                            @include('layouts.component.admin._delete_form', [
                                'action' => route('admin.catalog.packages.destroy', $package),
                                'label' => 'Hapus paket',
                                'confirmLabel' => 'Ya, hapus paket',
                                'note' => 'Paket '.$package->name.' ('.$package->days.' hari) akan hilang dari halaman papan.',
                                'blocked' => $package->order_units_count > 0
                                    ? 'Sudah dipakai '.$package->order_units_count.' unit pesanan. Nonaktifkan saja agar tidak muncul lagi di halaman papan.'
                                    : null,
                            ])
                        </div>
                    </details>
                </div>
            @endforeach

            <details class="adm-subsection">
                <summary class="bk-disclosure">Tambah paket baru</summary>
                <form class="adm-stack adm-mt-4" method="post" action="{{ route('admin.catalog.packages.store', $product) }}">
                    @csrf
                    <div class="adm-field-grid">
                        <div class="adm-field">
                            <label for="package-new-name-{{ $product->id }}">Nama paket baru</label>
                            <input id="package-new-name-{{ $product->id }}" placeholder="Contoh: Paket 3 hari" name="name" maxlength="120" required>
                        </div>
                        <div class="adm-field">
                            <label for="package-new-days-{{ $product->id }}">Durasi (hari)</label>
                            <input id="package-new-days-{{ $product->id }}" placeholder="Contoh: 3" type="number" inputmode="numeric" name="days" min="1" max="366" required>
                        </div>
                        <div class="adm-field">
                            <label for="package-new-price-{{ $product->id }}">Harga paket (Rp)</label>
                            <input id="package-new-price-{{ $product->id }}" placeholder="Contoh: 450000" type="number" inputmode="numeric" name="price" min="0" max="100000000" required>
                            <span class="adm-help" data-adm-per-hari>Isi harga dan durasi untuk melihat harga per hari.</span>
                        </div>
                    </div>
                    <div><button class="btn secondary adm-btn--sm" type="submit">Tambah paket</button></div>
                </form>
            </details>
        </div>
    </details>
@empty
    @if($adaFilter)
        <div class="adm-empty" data-adm-reveal="empty">
            <span class="adm-empty__icon" aria-hidden="true"><span class="bk-i">@include('layouts.component._icon', ['name' => 'search', 'size' => 24])</span></span>
            <span class="adm-empty__title">Tidak ada papan yang cocok</span>
            <p>Ubah kata kunci atau kategori, atau <a href="{{ route('admin.catalog.index') }}">hapus filter</a> untuk melihat semua papan.</p>
        </div>
    @else
        <div class="adm-empty" data-adm-reveal="empty">
            <span class="adm-empty__icon" aria-hidden="true"><span class="bk-i">@include('layouts.component._icon', ['name' => 'flower-2', 'size' => 24])</span></span>
            <span class="adm-empty__title">Belum ada papan</span>
            <p>Tambahkan papan pertama lewat formulir “Tambah papan” di atas.</p>
        </div>
    @endif
@endforelse

<div class="pagination">{{ $products->links() }}</div>
@endsection

@push('scripts')
<script>
/* Hapus warna memakai modal konfirmasi bersama, bukan balon bawaan peramban. */
(function () {
    'use strict';
    document.querySelectorAll('form[data-variant-delete]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (typeof window.showConfirmModal !== 'function') return;
            event.preventDefault();
            window.showConfirmModal({
                title: 'Hapus warna ini?',
                message: 'Warna akan hilang dari katalog. Pesanan lama tetap menyimpan nama warnanya.',
                confirmText: 'Ya, hapus',
                cancelText: 'Batal',
                type: 'danger',
                onConfirm: function () { form.submit(); }
            });
        });
    });
})();
</script>
@endpush
