@extends('layouts.admin')

@section('back', route('dashboard.admin'))
@section('title', 'Notifikasi')
@section('crumbs')<strong>Notifikasi</strong>@endsection

{{-- Dua bagian dengan tugas berbeda: antrian operasional (yang harus dikerjakan)
     dan kabar sistem (yang perlu diketahui). Penyaring hanya menyentuh bagian
     kedua, karena antrian selalu berarti "menunggu konfirmasi". --}}
@section('content')
@php
    $tanggalPanjang = static fn ($waktu): string => $waktu->copy()->timezone('Asia/Jakarta')
        ->locale('id')->translatedFormat('l, j F Y');

    $jamWib = static fn ($waktu): string => $waktu->copy()->timezone('Asia/Jakarta')->format('d/m H:i');

    /* Lama menunggu ditulis dalam satuan yang bisa langsung dipakai untuk
       memutuskan ("2 hari 4 jam" mendesak, "12 menit" belum). Sisa jam ikut
       disebut supaya dua hari empat jam tidak terbaca sama dengan dua hari
       dua puluh jam. */
    $lama = static function ($waktu): string {
        $menit = (int) abs($waktu->diffInMinutes(now()));

        if ($menit < 1) {
            return 'baru saja';
        }
        if ($menit < 60) {
            return $menit.' menit';
        }

        $jam = intdiv($menit, 60);
        if ($jam < 24) {
            return $jam.' jam';
        }

        $hari = intdiv($jam, 24);
        $sisa = $jam % 24;

        return $hari.' hari'.($sisa > 0 ? ' '.$sisa.' jam' : '');
    };

    $belumDibaca = $ringkasan['belum'];
@endphp

<div class="adm-page-head" data-adm-reveal="head">
    <div class="adm-page-head__text">
        <span class="adm-kicker">Kotak masuk admin</span>
        <h1>Notifikasi</h1>
        <p class="adm-page-sub">Antrian operasional yang menunggu konfirmasi dan kabar sistem terbaru.</p>
        <details class="adm-page-note">
            <summary>Cara membaca halaman ini</summary>
            <p>Bagian atas adalah pekerjaan: pesanan yang menunggu konfirmasi, diurutkan dari yang <strong>paling lama menunggu</strong> — bukan yang terbaru, karena yang terlama paling mudah terlupakan. Bagian bawah adalah kabar: pembayaran, pratinjau desain, dan perubahan pesanan. Membuka satu kabar sekaligus menandainya sudah dibaca dan membawa langsung ke papan yang berubah.</p>
        </details>
    </div>
    <div class="adm-actions">
        @if($belumDibaca > 0)
            <form method="post" action="{{ route('admin.notifications.read-all') }}">
                @csrf
                <button class="adm-btn adm-btn--ghost" type="submit">Tandai semua dibaca ({{ $belumDibaca }})</button>
            </form>
        @endif
        <a class="btn secondary" href="{{ route('admin.rental.orders', ['status' => 'pending']) }}">Buka daftar pesanan</a>
    </div>
</div>

<div class="adm-stats" data-adm-reveal="stats">
    <div class="adm-stat">
        <div class="adm-stat__top"><span class="adm-stat__icon adm-stat__icon--amber" aria-hidden="true">@include('layouts.component._icon', ['name' => 'bell', 'size' => 20])</span></div>
        <div class="adm-stat__value" data-adm-count data-to="{{ $belumDibaca }}">{{ $belumDibaca }}</div>
        <div class="adm-stat__label">Belum dibaca</div>
        <div class="adm-stat__hint">dari {{ $ringkasan['total'] }} kabar tersimpan</div>
    </div>
    <div class="adm-stat">
        <div class="adm-stat__top"><span class="adm-stat__icon adm-stat__icon--blue" aria-hidden="true">@include('layouts.component._icon', ['name' => 'calendar', 'size' => 20])</span></div>
        <div class="adm-stat__value" data-adm-count data-to="{{ $ringkasan['hariIni'] }}">{{ $ringkasan['hariIni'] }}</div>
        <div class="adm-stat__label">Kabar hari ini</div>
        <div class="adm-stat__hint">dihitung sejak 00.00 WIB</div>
    </div>
    <div class="adm-stat">
        <div class="adm-stat__top"><span class="adm-stat__icon adm-stat__icon--green" aria-hidden="true">@include('layouts.component._icon', ['name' => 'clipboard-list', 'size' => 20])</span></div>
        <div class="adm-stat__value" data-adm-count data-to="{{ $ringkasan['antrian'] }}">{{ $ringkasan['antrian'] }}</div>
        <div class="adm-stat__label">Menunggu konfirmasi</div>
        <div class="adm-stat__hint">
            @if($ringkasan['antrianTertua'])
                paling lama sejak {{ $jamWib(\Carbon\Carbon::parse($ringkasan['antrianTertua'])) }} WIB
            @else
                tidak ada yang menunggu
            @endif
        </div>
    </div>
    <div class="adm-stat">
        <div class="adm-stat__top"><span class="adm-stat__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'file-text', 'size' => 20])</span></div>
        <div class="adm-stat__value" data-adm-count data-to="{{ $notifications->total() }}">{{ $notifications->total() }}</div>
        <div class="adm-stat__label">Kabar ditampilkan</div>
        <div class="adm-stat__hint">{{ $adaFilter ? 'hasil penyaring' : 'seluruh kotak masuk' }}</div>
    </div>
</div>

<section class="adm-card adm-mb-gap" data-adm-reveal="queue" aria-labelledby="notif-queue-title">
    <div class="adm-card__head">
        <h2 id="notif-queue-title" class="adm-row">
            @include('layouts.component._icon', ['name' => 'clipboard-list', 'size' => 20])
            Antrian operasional
        </h2>
        <span class="adm-chip">{{ $ringkasan['antrian'] }} menunggu</span>
    </div>
    <p class="adm-help adm-flat">Paling lama menunggu di atas. Klik “Lihat pesanan” untuk memeriksa lalu mengonfirmasi.</p>

    @forelse($notifikasiOperasional as $order)
        <div class="adm-antri__row adm-divider-row">
            <div class="adm-min0">
                <strong class="adm-block adm-wrapany">{{ $order->product_name }} · {{ $order->order->reference }}</strong>
                <p class="adm-help adm-tight">
                    {{ $order->order->customer?->name ?? 'Pelanggan tidak tersedia' }} ·
                    masuk {{ $jamWib($order->created_at) }} WIB
                </p>
                <a class="adm-btn adm-btn--ghost adm-btn--sm" href="{{ route('admin.rental.orders.show', $order->order) }}">Lihat pesanan</a>
            </div>
            <div class="adm-antri__side">
                <span class="adm-antri__wait {{ $order->created_at->diffInHours(now()) >= 48 ? 'is-lama' : '' }}">
                    @include('layouts.component._icon', ['name' => 'clock', 'size' => 14])
                    menunggu {{ $lama($order->created_at) }}
                </span>
                <span class="adm-badge adm-badge--pending">Menunggu konfirmasi</span>
            </div>
        </div>
    @empty
        <div class="adm-empty">
            <span class="adm-empty__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'clipboard-list', 'size' => 24])</span>
            <span class="adm-empty__title">Tidak ada pesanan menunggu konfirmasi</span>
            <p class="adm-help adm-flat">Semua pesanan yang masuk sudah diproses. Pesanan baru akan muncul di sini begitu pelanggan mengirim checkout.</p>
        </div>
    @endforelse

    @if($ringkasan['antrian'] > $notifikasiOperasional->count())
        <p class="adm-help adm-mt-3">
            <a href="{{ route('admin.rental.orders', ['status' => 'pending']) }}">Lihat {{ $ringkasan['antrian'] }} pesanan menunggu</a> — kartu ini hanya menampilkan enam yang paling lama.
        </p>
    @endif
</section>

@php
    $statusAktif = $statusTerpilih !== null;
@endphp
<form class="adm-toolbar" method="GET" action="{{ route('admin.notifications') }}" data-adm-reveal="notif-filter" role="search" aria-label="Saring notifikasi">
    <div class="adm-field-grid">
        <div class="adm-field adm-field--grow">
            <label for="notif-cari">Cari kabar</label>
            <input type="search" name="q" id="notif-cari" maxlength="120" value="{{ $kataKunci }}" placeholder="Cari judul atau isi pesan…" autocomplete="off">
        </div>
        <div class="adm-field adm-field--auto">
            <label for="notif-status">Status baca</label>
            <select name="status" id="notif-status">
                <option value="">Semua kabar</option>
                <option value="belum" @selected($statusTerpilih === 'belum')>Belum dibaca ({{ $belumDibaca }})</option>
                <option value="dibaca" @selected($statusTerpilih === 'dibaca')>Sudah dibaca</option>
            </select>
        </div>
    </div>
    <div class="adm-actions">
        <button type="submit" class="adm-btn">
            @include('layouts.component._icon', ['name' => 'check', 'size' => 16])
            Tampilkan
        </button>
        <a href="{{ route('admin.notifications') }}" class="adm-btn adm-btn--ghost">
            @include('layouts.component._icon', ['name' => 'refresh-cw', 'size' => 16])
            Atur ulang filter
        </a>
        <span class="adm-help adm-flat" role="status" aria-live="polite">{{ $notifications->total() }} kabar cocok</span>
    </div>
    <p class="adm-toolbar__hint">Pilihan dan kata kunci langsung berlaku saat diubah.</p>
</form>

@php
    $hapusNotif = fn (string $kunci) => route('admin.notifications', array_filter(request()->except($kunci, 'page')));
    $chipNotif = [];
    if ($kataKunci !== '') {
        $chipNotif[] = ['label' => 'Cari: '.$kataKunci, 'remove' => $hapusNotif('q')];
    }
    if ($statusAktif) {
        $chipNotif[] = ['label' => $statusTerpilih === 'belum' ? 'Status: belum dibaca' : 'Status: sudah dibaca', 'remove' => $hapusNotif('status')];
    }
@endphp
@include('layouts.component.admin._filter_state', ['chips' => $chipNotif, 'resetUrl' => route('admin.notifications')])

<section class="adm-card" data-adm-reveal="system" aria-labelledby="notif-system-title">
    <div class="adm-card__head">
        <h2 id="notif-system-title" class="adm-row">
            @include('layouts.component._icon', ['name' => 'bell', 'size' => 20])
            Notifikasi sistem
        </h2>
        <span class="adm-chip">{{ $notifications->total() }} kabar</span>
        <span class="adm-help">Halaman {{ $notifications->currentPage() }} dari {{ max(1, $notifications->lastPage()) }}</span>
    </div>

    {{-- Kabar yang tiba saat halaman terbuka disisipkan di sini, di atas
         kelompok tanggal. Begitu halaman dimuat ulang, barisnya berpindah ke
         kelompok tanggal yang benar. --}}
    <div class="adm-notif__live" data-live-notif-list aria-live="polite"></div>

    @forelse($perHari as $tanggal => $kabar)
        <div class="adm-notif__day" aria-labelledby="notif-hari-{{ $tanggal }}">
            <div class="adm-notif__dayhead">
                <h3 id="notif-hari-{{ $tanggal }}">{{ $tanggalPanjang($kabar->first()->created_at) }}</h3>
                <span class="adm-chip">{{ $kabar->count() }} kabar</span>
                @php $belumHari = $kabar->whereNull('read_at')->count(); @endphp
                @if($belumHari > 0)
                    <span class="adm-badge adm-badge--info">{{ $belumHari }} belum dibaca</span>
                @endif
            </div>

            @foreach($kabar as $notif)
                @php
                    $judulNotif = is_scalar($notif->data['title'] ?? null) ? (string) $notif->data['title'] : 'Notifikasi';
                    $pesanNotif = is_scalar($notif->data['message'] ?? null) ? (string) $notif->data['message'] : '';
                    $belum = is_null($notif->read_at);
                @endphp
                <a href="{{ route('admin.notifications.open', $notif->id) }}"
                   data-notif-id="{{ $notif->id }}"
                   class="adm-notif {{ $belum ? 'is-unread' : '' }}"
                   @if($belum) aria-label="{{ $judulNotif }} (belum dibaca)" @endif>
                    <span class="adm-notif__icon" aria-hidden="true">
                        @include('layouts.component._icon', ['name' => $belum ? 'bell' : 'check-circle', 'size' => 16])
                    </span>
                    <span class="adm-min0">
                        <span class="adm-notif__title">
                            {{ $judulNotif }}
                            @if($belum)
                                <span class="adm-badge adm-badge--info">Belum dibaca</span>
                            @endif
                        </span>
                        @if($pesanNotif !== '')
                            <span class="adm-notif__msg">{{ $pesanNotif }}</span>
                        @endif
                    </span>
                    <span class="adm-notif__side">
                        <time class="adm-notif__time" datetime="{{ $notif->created_at->toIso8601String() }}">{{ $jamWib($notif->created_at) }} WIB</time>
                        <span class="adm-notif__ago">{{ $lama($notif->created_at) }} lalu</span>
                        <span class="adm-notif__chev" aria-hidden="true">@include('layouts.component._icon', ['name' => 'chevron-right', 'size' => 16])</span>
                    </span>
                </a>
            @endforeach
        </div>
    @empty
        <div class="adm-empty">
            <span class="adm-empty__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'bell', 'size' => 24])</span>
            @if($adaFilter)
                <span class="adm-empty__title">Tidak ada kabar yang cocok</span>
                <p class="adm-help adm-flat">Coba kata kunci lain, atau kembali ke seluruh kotak masuk.</p>
                <a href="{{ route('admin.notifications') }}" class="adm-btn adm-btn--ghost adm-btn--sm adm-mt-3">
                    @include('layouts.component._icon', ['name' => 'refresh-cw', 'size' => 16])
                    Atur ulang filter
                </a>
            @else
                <span class="adm-empty__title">Belum ada notifikasi sistem</span>
                <p class="adm-help adm-flat">Kabar pembayaran, pratinjau desain, dan perubahan pesanan akan tampil di sini.</p>
            @endif
        </div>
    @endforelse

    @if($notifications->hasPages())
        <div class="adm-row adm-row--center adm-mt-4">
            {{ $notifications->links() }}
        </div>
    @endif
</section>
@endsection
