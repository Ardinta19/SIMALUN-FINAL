@extends('catalog.layout')
@section('title', 'Detail pesanan')
@section('content')
<div class="bk-order-detail">
<p><a data-smart-back class="bk-back" href="{{ route('rental.orders.index') }}">← Pesanan saya</a></p>
@php
    // Satu sumber data untuk seluruh halaman: nama, warna, jadwal, item tambahan,
    // dan harga tiap papan. Dulu daftar ringkas (_ordered_items) mencetak ulang
    // nama/warna/status yang sudah ada di kartu tiap papan, sehingga halaman ini
    // punya dua daftar unit dengan isi yang hampir sama. Sekarang hanya ada satu
    // daftar — kartu di bawah — dan harga dipindah ke dalamnya.
    $items = \App\Support\OrderedItems::fromUnits(
        $order->units,
        fn ($unit) => route('rental.orders.unit', [$order, $unit])
    );
    $unitDitagih = $order->units->reject(fn ($unit) => $unit->status === 'cancelled');
    $sewaDitagih = $unitDitagih->sum(fn ($unit) => (int) $unit->rental_amount);
    $adaUnitBatal = $unitDitagih->count() !== $order->units->count();
@endphp
{{-- Kepala pesanan dibuat satu bahasa dengan checkout: bidang anggur, satu
     kalimat janji, lalu rincian administratif (referensi, tenggat, voucher)
     sebagai daftar kecil — bukan tiga paragraf abu-abu yang harus dibaca. --}}
<div class="bk-order__top">
    <div class="bk-order__intro">
        <span class="bk-kicker">Pesanan · {{ $order->units->count() }} papan</span>
        <h1>Detail pesanan</h1>
        <p class="bk-order__lead">Tanggal ditahan sampai admin mengonfirmasi. Setiap papan punya halaman sendiri untuk ongkos, desain, dan pembayaran.</p>
        <ul class="bk-order__meta">
            <li>Referensi: <strong>{{ $order->reference }}</strong></li>
            <li>Batas konfirmasi: {{ $order->confirmation_deadline->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</li>
            @if($unitDitagih->isNotEmpty())<li>Sewa {{ $unitDitagih->count() }} papan: <strong>Rp {{ number_format((int) $sewaDitagih, 0, ',', '.') }}</strong>@if($adaUnitBatal) <span class="muted">· unit yang dibatalkan tidak dihitung</span>@endif</li>@endif
            @if($order->voucher_code)<li>Voucher {{ $order->voucher_code }} · −Rp {{ number_format((int) $order->discount_amount, 0, ',', '.') }} sudah masuk tagihan tiap unit</li>@endif
        </ul>
    </div>
    <a class="btn secondary bk-order__print" href="{{ route('rental.receipt', $order) }}">Ringkasan cetak</a>
</div>
@if($order->references->isNotEmpty())
<section class="card body" id="order-references">
    <h2>Foto referensi desain</h2>
    <p class="muted">Contoh yang kamu unggah saat checkout ({{ $order->references->count() }} foto). Foto hanya bisa dilihat olehmu dan admin.</p>
    <ul class="bk-reference-list">
        @foreach($order->references as $reference)
            <li><a href="{{ route('rental.reference.image', $reference) }}" target="_blank" rel="noopener"><img src="{{ route('rental.reference.image', $reference) }}" alt="Foto referensi {{ $loop->iteration }}" width="96" height="96" loading="lazy" decoding="async"></a></li>
        @endforeach
    </ul>
</section>
@endif
<section class="card body bk-feedback-card"><h2>Rating pesanan</h2>
{{-- Syarat rating tidak lagi ditulis ulang di sini: App\Support\OrderRating
     dipakai bersama oleh formulir ini dan penjaga di RentalFeedbackController,
     jadi formulir tidak mungkin tampil untuk kiriman yang pasti ditolak. --}}
@if($rating)<p>Rating kamu: {{ $rating }} dari 5 bintang.</p>@elseif(\App\Support\OrderRating::eligible($order->units))
<form method="post" action="{{ route('rental.order.rating', $order) }}">@csrf<fieldset class="bk-star-rating" @error('rating') aria-invalid="true" aria-describedby="order-rating-error" @enderror><legend>Nilai pengalaman pesanan</legend><div class="bk-star-rating__options">@for($i = 5; $i >= 1; $i--)<input type="radio" id="order-rating-{{ $i }}" name="rating" value="{{ $i }}" @checked(is_scalar(old('rating')) && (string) old('rating') === (string) $i) @if($i === 5) required @endif @error('rating') aria-invalid="true" @enderror><label for="order-rating-{{ $i }}"><span class="bk-i" aria-hidden="true">@include('layouts.component._icon', ['name' => 'star', 'size' => 24])</span><span class="bk-sr-only">{{ $i }} bintang</span></label>@endfor</div></fieldset>@error('rating')<p class="bk-field-error" id="order-rating-error" role="alert">{{ $message }}</p>@enderror<p><button type="submit" class="btn secondary">Simpan rating pesanan</button></p></form>
@else<p class="muted">Rating tersedia setelah semua unit selesai atau dibatalkan, dan setidaknya satu unit telah dikembalikan.</p>@endif
</section>
<section class="card body bk-feedback-card"><h2>Suka publik</h2><p>{{ $likeCount }} suka. Tautan hanya menampilkan jumlah suka, tanpa data pesanan atau identitasmu.</p>
@if($likeShare)<div class="bk-share-link"><label for="share-link">Tautan untuk dibagikan</label><div class="bk-share-actions"><input id="share-link" readonly value="{{ route('rental.likes.public', $likeShare->token) }}"><button type="button" class="btn secondary" data-copy-share hidden>Salin tautan</button></div><p class="muted" role="status" data-copy-status>Salin tautan secara manual jika diperlukan.</p></div><p class="muted">Siapa pun yang memiliki tautan dapat melihat jumlah suka. Pelanggan yang masuk dapat memberi atau membatalkan suka.</p><form method="post" action="{{ route('rental.order.share', $order) }}">@csrf<input type="hidden" name="enabled" value="0"><button type="submit" class="btn secondary">Nonaktifkan tautan</button></form>
@else<p class="muted">Tautan belum aktif. Kamu dapat menonaktifkannya kapan saja. Jumlah suka tetap tersimpan jika tautan dinonaktifkan.</p><form method="post" action="{{ route('rental.order.share', $order) }}">@csrf<input type="hidden" name="enabled" value="1"><button type="submit" class="btn secondary">Buat tautan suka</button></form>@endif</section>
<h2 class="bk-section">Rincian dan tindakan tiap papan</h2>
<p class="bk-section__hint">Harga sewa, jadwal, dan tombol tindakan tiap papan ada di kartunya. Pilih satu papan untuk memeriksa ongkos, desain, dan pembayaran.</p>
<div class="items" data-bk-reveal-group="units" data-bk-reveal-stagger="0.06">
@forelse($order->units as $unit)
<article class="card body">
    <h2>Unit {{ $loop->iteration }} · {{ $unit->product_name }}{{ $unit->variant_name ? ' · warna '.$unit->variant_name : '' }}@if($unit->variant_color)<span class="bk-swatch bk-swatch--sm" style="--bk-swatch:{{ $unit->variant_color }}" aria-hidden="true"></span>@endif</h2>
    <p class="bk-status-chip" data-status="{{ $unit->status }}">{{ \App\Support\RentalLabels::unitStatus($unit->status) }}</p>
    @php $item = $items[$loop->index] ?? null; @endphp
    @if($item)
    <p class="bk-unit-price">Rp {{ number_format((int) $item['price_amount'], 0, ',', '.') }}<small>/ {{ $item['price_note'] ?? ($item['price_unit'] === 'day' ? 'hari' : 'acara') }}</small></p>
    @endif
    @include('rental._progress_steps', ['unit' => $unit])
    <p>@if($unit->starts_on->isSameDay($unit->event_on)) Acara dan penerimaan: {{ $unit->event_on->format('d/m/Y') }} @else Penerimaan: {{ $unit->starts_on->format('d/m/Y') }} · Acara: {{ $unit->event_on->format('d/m/Y') }} @endif · Pengembalian: {{ $unit->ends_on->format('d/m/Y') }}</p>
    <p class="muted">Penerima: {{ $unit->recipient_name }}</p>
    @if($unit->addons->isNotEmpty())<p class="muted">Item tambahan: {{ $unit->addons->map(fn ($addon) => $addon->label())->implode(', ') }} · Rp {{ number_format((int) $unit->addon_amount, 0, ',', '.') }}</p>@endif
    @php
        /* Satu jawaban per papan, sama dengan yang dicetak di halaman unitnya.
           Dulu kartu ini punya rantai `@if` sendiri: tiga kalimat berbeda bisa
           muncul bersamaan, dan tidak satu pun berkata siapa yang ditunggu. */
        $journeyUnit = \App\Support\UnitJourney::for($unit);
    @endphp
    <p class="bk-unit-next" data-tone="{{ $journeyUnit['tone'] }}">
        <strong>{{ \App\Support\UnitJourney::customerLabel($journeyUnit) }}</strong> · {{ $journeyUnit['vocabulary'] }}
        @if($journeyUnit['deadline_label'])
            <span class="bk-unit-next__deadline">{{ $journeyUnit['deadline_label'] }}: {{ $journeyUnit['deadline_teks'] }}</span>
        @endif
    </p>
    <a class="btn secondary" href="{{ route('rental.orders.unit', [$order, $unit]) }}">Lihat detail unit {{ $loop->iteration }}</a>
</article>
@empty<p>Pesanan ini belum memiliki unit.</p>@endforelse
</div>
<script src="{{ asset('js/rental-share.js') }}?v={{ filemtime(public_path('js/rental-share.js')) }}" defer></script>
</div>
@endsection
