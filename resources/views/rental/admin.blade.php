@extends('layouts.admin')
@section('back', route('dashboard.admin'))
@section('title', 'Pesanan sewa')
@section('crumbs')<strong>Pesanan sewa</strong>@endsection
@section('content')
<div class="adm-page-head" data-adm-reveal="head">
    <div class="adm-page-head__text">
        <span class="adm-kicker">Operasional</span>
        <h1>Pesanan sewa</h1>
        <p class="adm-page-sub">
            @if($antreanTotal > 0)
                {{-- Dua angka, bukan satu: satu unit bisa masuk dua antrean
                     (menunggu konfirmasi + perlu ongkos), jadi "9 tugas" dan
                     "7 unit" sama-sama benar dan menjelaskan hal berbeda. --}}
                <strong>{{ $antreanTotal }} tugas pada {{ $antreanUnit }} unit</strong> menunggu tindakanmu. Alurnya: konfirmasi → desain → ongkos → pembayaran → serah terima.
            @else
                Tidak ada unit yang menunggu tindakan. Alur kerja: konfirmasi → desain → ongkos → pembayaran → serah terima.
            @endif
            {{-- Pengajuan ubah jadwal bukan tahap alur, jadi tidak masuk angka
                 "tugas di atas"; tanpa baris ini, dua pengajuan yang menunggu
                 keputusan tidak terlihat sama sekali di kepala halaman. --}}
            @php $antreanJadwal = \App\Support\AdminQueues::countOf('schedule'); @endphp
            @if($antreanJadwal > 0)
                <span class="adm-chip">{{ $antreanJadwal }} pengajuan ubah jadwal menunggu</span>
            @endif
        </p>
    </div>
    <div class="adm-actions">
        <a class="adm-btn adm-btn--ghost adm-btn--sm" href="{{ route('admin.rental.schedule') }}">Jadwal sewa</a>
        <a class="adm-btn adm-btn--ghost adm-btn--sm" href="{{ route('admin.rental.payment-settings.edit') }}">Petunjuk pembayaran</a>
    </div>
</div>

@if(config('app.pilot_mode'))
<div class="adm-note adm-note--warn" role="status" data-adm-reveal="note">
    <span class="adm-note__title">Mode pengujian</span>
    Pemesanan dan pembayaran belum lengkap; gunakan halaman ini hanya untuk pengujian.
</div>
@endif

@php
    $activeStatus = $filters['status'] ?? '';

    // Pil yang masih punya pekerjaan tampil lebih dulu, tetap dalam urutan alur.
    // Karena urutannya mengikuti alur, pil pertama yang berisi pekerjaan adalah
    // langkah berikutnya: admin tidak perlu menyusuri pil kosong, dan di layar
    // sempit tidak perlu menggeser bilah ke kanan untuk menemukan pekerjaan.
    $antreanIsi = array_values(array_filter($antrean, fn ($tahap) => $tahap['count'] > 0));
    $antreanKosong = array_values(array_filter($antrean, fn ($tahap) => $tahap['count'] === 0));

    // Satu pil bisa menaungi beberapa nilai `?status=` (desain punya tiga tahap,
    // ongkos dua), jadi penanda aktif tetap memakai aturan yang sama seperti dulu.
    $pilAktif = function (array $tahap) use ($activeStatus): bool {
        return $activeStatus === $tahap['status']
            || ($tahap['key'] === 'transport' && in_array($activeStatus, ['transport_quote', 'transport_approval'], true))
            || ($tahap['key'] === 'design' && in_array($activeStatus, ['design_initial', 'design_revision', 'design_pending'], true));
    };
@endphp
{{-- Hari ini: pekerjaan bertanggal, dipisah dari pil antrean.
     Pertanyaannya berbeda dari "tahap mana yang menunggu" — ini "apa yang
     harus saya kerjakan hari ini". Tanpa panel ini, admin harus membuka dua
     antrean berbeda (serah terima dan lewat kembali) lalu membandingkan tanggal
     sendiri, atau menebak dari urutan pesanan terbaru. --}}
@if($hariIniTotal > 0)
    <section class="adm-dayqueue" aria-labelledby="adm-dayqueue-title" data-adm-reveal="today">
        <div class="adm-queue__head">
            <h2 class="adm-queue__title" id="adm-dayqueue-title">Hari ini</h2>
            <span class="adm-queue__flow">{{ $hariIniTotal }} pekerjaan</span>
        </div>
        <p class="adm-queue__hint">
            Serah terima dan pengembalian yang jatuh tempo hari ini atau sebelumnya, urut dari yang paling terlambat.
            Tombol cepat hanya muncul bila memang sudah boleh ditekan; selebihnya panel menyebut apa yang masih ditunggu.
        </p>
        <ul class="adm-dayqueue__list">
            @foreach($antreanHariIni as $baris)
                @php
                    $unitHariIni = $baris['unit'];
                    $journeyHariIni = \App\Support\UnitJourney::for($unitHariIni);
                @endphp
                <li class="adm-dayqueue__row">
                    <span class="adm-dayqueue__kind {{ $baris['jenis'] === 'serah' ? 'adm-dayqueue__kind--serah' : 'adm-dayqueue__kind--kembali' }}">
                        {{ $baris['jenis'] === 'serah' ? 'Serah terima' : 'Pengembalian' }}
                    </span>
                    <div class="adm-dayqueue__info">
                        <a class="adm-dayqueue__name" href="{{ route('admin.rental.orders.show', $unitHariIni->rental_order_id) }}#unit-{{ $unitHariIni->id }}">
                            {{ $unitHariIni->product_name }}{{ $unitHariIni->variant_name ? ' · '.$unitHariIni->variant_name : '' }}
                        </a>
                        <span class="adm-dayqueue__meta">
                            {{ $unitHariIni->order?->reference }}
                            @if($unitHariIni->order?->customer) · {{ $unitHariIni->order->customer->name }} @endif
                            @if($unitHariIni->recipient_name) · untuk {{ $unitHariIni->recipient_name }} @endif
                        </span>
                    </div>
                    <span class="adm-dayqueue__when {{ $baris['lewat'] > 0 ? 'is-late' : '' }}">
                        {{ $baris['lewat'] > 0 ? 'lewat '.$baris['lewat'].' hari' : 'hari ini' }}
                    </span>
                    @if(in_array($journeyHariIni['action'], ['mark-handover', 'mark-return'], true))
                        <form class="adm-dayqueue__action" method="post" action="{{ route('admin.rental.progress.advance', $unitHariIni) }}">
                            @csrf
                            <input type="hidden" name="expected_progress" value="{{ $unitHariIni->progress }}">
                            <button class="adm-btn adm-btn--sm" type="submit">
                                {{ $baris['jenis'] === 'serah' ? 'Tandai diserahkan' : 'Tandai kembali' }}
                            </button>
                        </form>
                    @else
                        <span class="adm-dayqueue__wait">{{ $journeyHariIni['label'] }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
        @if($hariIniTotal > count($antreanHariIni))
            <p class="adm-dayqueue__more">
                <a href="{{ route('admin.rental.orders', ['status' => 'today']) }}">Lihat semua {{ $hariIniTotal }} pekerjaan hari ini</a>
            </p>
        @endif
    </section>
@endif

{{-- Antrean kerja: satu judul, satu kalimat penjelas, angka per tahap.
     Dulu hanya deretan pil tanpa keterangan, sehingga admin menebak sendiri
     arti angkanya — dan tidak tahu cara kembali ke daftar penuh. --}}
<section class="adm-queue" aria-labelledby="adm-queue-title" data-adm-reveal="filters">
    <div class="adm-queue__head">
        <h2 class="adm-queue__title" id="adm-queue-title">Antrean kerja</h2>
        <span class="adm-queue__flow">sesuai alur</span>
    </div>
    <p class="adm-queue__hint">
        Angka di kanan tiap pil adalah jumlah unit yang menunggu di tahap itu.
        Pilih satu pil untuk menyaring daftar di bawah, lalu <strong>Semua pesanan</strong> untuk kembali.
        Tahap yang kosong diletakkan paling belakang, jadi pil pertama selalu langkah berikutnya.
    </p>
    <nav class="adm-chipbar adm-chipbar--queue" aria-label="Antrean kerja">
        <a class="adm-chip adm-chip--link {{ $activeStatus === '' ? 'is-active' : '' }}"
           @if($activeStatus === '') aria-current="page" @endif
           href="{{ route('admin.rental.orders') }}"
           title="Tampilkan semua pesanan tanpa penyaring status">Semua pesanan</a>
        @foreach($antreanIsi as $urutan => $tahap)
            @php $aktif = $pilAktif($tahap); @endphp
            <a class="adm-chip adm-chip--link {{ $aktif ? 'is-active' : '' }} {{ $urutan === 0 ? 'is-next' : '' }}"
               @if($aktif) aria-current="page" @endif
               href="{{ route('admin.rental.orders', ['status' => $tahap['status']]) }}"
               title="{{ $tahap['note'] }}">
                {{ $tahap['label'] }}
                <span class="adm-chip__count">{{ $tahap['count'] }}</span>
                @if($urutan === 0)
                    <span class="adm-chip__next">mulai di sini</span>
                @endif
            </a>
        @endforeach
        @if($antreanKosong)
            <span class="adm-chipbar__divider" aria-hidden="true"></span>
            <span class="adm-chipbar__label" title="Tahap ini tidak punya unit yang menunggu saat ini">Kosong saat ini</span>
            @foreach($antreanKosong as $tahap)
                @php $aktif = $pilAktif($tahap); @endphp
                <a class="adm-chip adm-chip--link is-quiet {{ $aktif ? 'is-active' : '' }}"
                   @if($aktif) aria-current="page" @endif
                   href="{{ route('admin.rental.orders', ['status' => $tahap['status']]) }}"
                   title="{{ $tahap['note'] }}">
                    {{ $tahap['label'] }}
                    <span class="adm-chip__count">{{ $tahap['count'] }}</span>
                </a>
            @endforeach
        @endif
    </nav>
</section>

{{-- Verifikasi berkelompok: menggantikan "buka detail satu per satu". --}}
@include('rental._payment_bulk')

<form class="adm-toolbar" method="get" action="{{ route('admin.rental.orders') }}" data-adm-reveal="filter">
    <div class="adm-field-grid">
        <div class="adm-field adm-field--wide adm-suggest" data-adm-suggest data-adm-suggest-key="admin" data-adm-suggest-url="{{ route('search.suggest', ['scope' => 'admin']) }}">
            <label for="adm-order-q">Cari referensi, pelanggan, penerima, atau papan</label>
            <input id="adm-order-q" type="search" autocomplete="off" name="q" maxlength="160" value="{{ $filters['q'] ?? '' }}"
                   data-adm-search data-adm-suggest-input role="combobox" aria-expanded="false" aria-autocomplete="list"
                   aria-controls="adm-order-q-panel" aria-describedby="adm-order-q-hint"
                   placeholder="Contoh: BK-261127-001 atau nama penerima">
            {{-- Dulu admin harus menebak kolom mana yang dicari. Sekarang
                 ditulis, sependek mungkin. --}}
            <p class="adm-help adm-suggest__scope" id="adm-order-q-hint">Mencari di: nomor referensi, nama atau telepon pelanggan, nama penerima, dan nama papan.</p>
            <div class="adm-suggest__panel" id="adm-order-q-panel" data-adm-suggest-panel role="listbox" aria-label="Saran pencarian pesanan" hidden></div>
        </div>
        <div class="adm-field">
            <label for="adm-order-status">Status atau tugas</label>
            <select id="adm-order-status" name="status">
                <option value="">Semua</option>
                <optgroup label="Status unit">
                    @foreach(\App\Support\RentalLabels::UNIT_STATUS as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </optgroup>
                {{-- Tugas dari antrean kerja ikut di sini supaya satu kendali
                     mengenali semua nilai filter, bukan hanya status unit. --}}
                <optgroup label="Tugas">
                    @foreach($antrean as $tahap)
                        <option value="{{ $tahap['status'] }}" @selected(($filters['status'] ?? '') === $tahap['status'])>{{ $tahap['label'] }}</option>
                    @endforeach
                    <option value="today" @selected(($filters['status'] ?? '') === 'today')>Hari ini (serah terima &amp; kembali)</option>
                    {{-- Bukan tahap alur, jadi bukan pil; tetapi harus bisa disaring. --}}
                    @if(\App\Models\RentalUnitScheduleRequest::tersedia())
                        <option value="schedule" @selected(($filters['status'] ?? '') === 'schedule')>Ubah jadwal (pengajuan menunggu)</option>
                    @endif
                </optgroup>
            </select>
        </div>
        <div class="adm-field">
            <label for="adm-order-from">Tanggal acara mulai</label>
            <input id="adm-order-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
        </div>
        <div class="adm-field">
            <label for="adm-order-to">Tanggal acara sampai</label>
            <input id="adm-order-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
        </div>
        @php $urutan = $filters['sort'] ?? ''; @endphp
        <div class="adm-field">
            <label for="adm-order-sort">Urutkan</label>
            <select id="adm-order-sort" name="sort">
                {{-- Tanpa pilihan = perilaku bawaan halaman (antrean konfirmasi
                     memakai tenggat terdekat, selebihnya pesanan terbaru). --}}
                <option value="" @selected($urutan === '')>Bawaan</option>
                <option value="tenggat" @selected($urutan === 'tenggat')>Tenggat konfirmasi terdekat</option>
                <option value="acara" @selected($urutan === 'acara')>Tanggal acara terdekat</option>
            </select>
        </div>
    </div>
    <div class="adm-row">
        <button class="btn" type="submit">Tampilkan</button>
        <a class="btn secondary" href="{{ route('admin.rental.orders') }}">Atur ulang filter</a>
        <span class="adm-help adm-push">{{ $orders->total() }} pesanan ditemukan</span>
    </div>
    <p class="adm-toolbar__hint">Pilihan langsung berlaku saat diubah. Daftar memuat pesanan yang punya minimal satu unit sesuai filter; antrean menunggu diurutkan menurut batas konfirmasi terdekat.</p>
</form>

@php
    $hapusFilter = fn (string $kunci) => route('admin.rental.orders', array_filter(array_merge($filters, [$kunci => null])));
    $chipFilter = [];
    if (! empty($filters['status'])) {
        // "Status:" untuk status unit, "Tugas:" untuk antrean kerja — dan
        // labelnya selalu bahasa manusia, bukan nilai kolom.
        $awalan = \App\Support\AdminQueues::isUnitStatus($filters['status']) ? 'Status: ' : 'Tugas: ';
        $chipFilter[] = ['label' => $awalan.\App\Support\AdminQueues::label($filters['status']), 'remove' => $hapusFilter('status')];
    }
    if (! empty($filters['q'])) {
        $chipFilter[] = ['label' => 'Cari: '.$filters['q'], 'remove' => $hapusFilter('q')];
    }
    if (! empty($filters['from'])) {
        $chipFilter[] = ['label' => 'Acara mulai '.\Carbon\Carbon::parse($filters['from'])->format('d/m/Y'), 'remove' => $hapusFilter('from')];
    }
    if (! empty($filters['to'])) {
        $chipFilter[] = ['label' => 'Acara sampai '.\Carbon\Carbon::parse($filters['to'])->format('d/m/Y'), 'remove' => $hapusFilter('to')];
    }
    if (! empty($filters['sort'])) {
        $labelUrutan = ['tenggat' => 'Tenggat konfirmasi', 'acara' => 'Tanggal acara'][$filters['sort']] ?? $filters['sort'];
        $chipFilter[] = ['label' => 'Urutan: '.$labelUrutan, 'remove' => $hapusFilter('sort')];
    }
@endphp
@include('layouts.component.admin._filter_state', ['chips' => $chipFilter, 'resetUrl' => route('admin.rental.orders')])

@forelse($orders as $order)
    @php
        $unitCount = $order->units->count();
        $pending = $order->units->where('status', 'pending')->count();
        $confirmed = $order->units->where('status', 'confirmed')->count();
        $cancelled = $order->units->where('status', 'cancelled')->count();

        /* Satu baris tugas per pesanan: apa yang menunggu admin, dan ke bagian
           mana harus pergi. Dulu kartu hanya menampilkan badge status, jadi
           admin harus membuka tiap pesanan untuk tahu mana yang mendesak. */
        $tugas = [];
        // Tenggat konfirmasi lewat = tugas paling mendesak; beri nada peringatan.
        $tenggatLewat = $order->confirmation_deadline->isPast();
        foreach ($order->units as $unit) {
            $bukti = $unit->status === 'cancelled' ? 0 : $unit->payments->where('status', 'pending')->count();
            if ($unit->payment_review_hold) {
                $tugas[] = ['Tinjau manual unit '.$unit->product_name, 'pembayaran-'.$unit->id, 'warn'];
            }
            if ($bukti > 0) {
                $tugas[] = [$bukti.' bukti bayar diperiksa', 'pembayaran-'.$unit->id, 'warn'];
            }
            if ($unit->status === 'pending') {
                $tugas[] = ['Konfirmasi '.$unit->product_name, 'unit-'.$unit->id, $tenggatLewat ? 'warn' : 'info'];
            }
            if ($unit->status === 'confirmed' && $unit->progress === 'waiting' && $unit->previews->isEmpty()) {
                $tugas[] = ['Pratinjau awal '.$unit->product_name, 'desain-'.$unit->id, 'info'];
            }
            if ($unit->status === 'confirmed' && $unit->transportRequired() && $unit->transport_quote === null) {
                $tugas[] = ['Ongkos '.$unit->product_name.' belum ditawar', 'ongkos-'.$unit->id, 'info'];
            }
            if ($unit->status === 'confirmed' && $unit->progress === 'handed_over' && $unit->ends_on->isBefore(now('Asia/Jakarta')->startOfDay())) {
                $tugas[] = ['Tandai kembali '.$unit->product_name, 'riwayat-'.$unit->id, 'warn'];
            }
            if ($unit->previews->first()?->status === 'pending') {
                $tugas[] = ['Pelanggan meninjau desain', 'desain-'.$unit->id, 'calm'];
            }
        }
        $tugasTeratas = array_slice($tugas, 0, 3);
        $sisaTugas = count($tugas) - count($tugasTeratas);
    @endphp
    <article class="adm-card adm-card--hover" data-adm-reveal="stores" aria-labelledby="adm-order-{{ $order->id }}">
        <div class="adm-row adm-row--between adm-row--top">
            <div class="adm-min0">
                <span class="adm-kicker">Pesanan</span>
                {{-- Nama pelanggan sekaligus pintu masuk kartu: sasaran tap
                     selebar judul, tanpa menjadikan seluruh kartu bisa diklik
                     (chip tugas di bawahnya punya alamat sendiri). --}}
                <h2 id="adm-order-{{ $order->id }}"><a class="adm-card__link" href="{{ route('admin.rental.orders.show', $order) }}">{{ $order->customer?->name ?? 'Pelanggan tidak tersedia' }}</a></h2>
                <p class="muted adm-note-line">Nomor pesanan <span class="adm-ref">{{ $order->reference }}</span></p>
            </div>
            <div class="adm-row adm-row--end adm-row--tight">
                <span class="adm-chip">{{ $unitCount }} unit</span>
                @if($pending)<span class="adm-badge adm-badge--pending">{{ $pending }} menunggu</span>@endif
                @if($confirmed)<span class="adm-badge adm-badge--confirmed">{{ $confirmed }} dikonfirmasi</span>@endif
                @if($cancelled)<span class="adm-badge adm-badge--cancelled">{{ $cancelled }} dibatalkan</span>@endif

            </div>
        </div>

        <div class="adm-row adm-row--between adm-mt-3">
            <div class="adm-min0">
                @php
                    $namaPapan = $order->units->pluck('product_name')->filter()->unique();
                    $sisaPapan = max(0, $namaPapan->count() - 2);
                @endphp
                <p class="muted adm-flat">
                    {{ $namaPapan->take(2)->implode(' · ') }}{{ $sisaPapan > 0 ? ' · dan '.$sisaPapan.' papan lain' : '' }}
                </p>
                @php
                    // Tahap pengerjaan per pesanan: admin bisa memilah pekerjaan
                    // tanpa membuka satu per satu. Urut sesuai alur, dan unit
                    // yang sudah dikembalikan diringkas di ujung.
                    $tahapUnit = [];
                    foreach (\App\Support\RentalLabels::PROGRESS_STEPS as $kunciTahap) {
                        $jumlah = $order->units->where('status', 'confirmed')->where('progress', $kunciTahap)->count();
                        if ($jumlah > 0) {
                            $tahapUnit[] = [$kunciTahap, $jumlah];
                        }
                    }
                @endphp
                @if($tahapUnit)
                    <ul class="adm-stages" aria-label="Tahap pengerjaan tiap unit">
                        @foreach(array_slice($tahapUnit, 0, 3) as [$kunciTahap, $jumlah])
                            <li class="adm-stages__item" data-state="{{ $kunciTahap === 'returned' ? 'done' : 'jalan' }}">
                                <b>{{ $jumlah }}</b> {{ \App\Support\RentalLabels::progress($kunciTahap) }}
                            </li>
                        @endforeach
                        @if(count($tahapUnit) > 3)
                            <li class="adm-stages__item">+{{ count($tahapUnit) - 3 }} tahap lain</li>
                        @endif
                    </ul>
                @endif
                <p class="adm-help adm-meta">
                    @if($pending)
                        Batas konfirmasi: {{ $order->confirmation_deadline->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                    @else
                        Dibuat {{ $order->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                    @endif
                </p>
            </div>
            <a class="btn secondary adm-btn--sm" href="{{ route('admin.rental.orders.show', $order) }}">Lihat detail pesanan</a>
        </div>

        @if($tugasTeratas)
            <ul class="adm-tasklist" aria-label="Tugas yang menunggu pada pesanan ini">
                @foreach($tugasTeratas as [$label, $anchor, $tone])
                    <li class="adm-tasklist__item" data-tone="{{ $tone }}">
                        <a href="{{ route('admin.rental.orders.show', $order) }}#{{ $anchor }}">{{ $label }}</a>
                    </li>
                @endforeach
                @if($sisaTugas > 0)
                    <li class="adm-tasklist__more">+{{ $sisaTugas }} tugas lain</li>
                @endif
            </ul>
        @else
            <p class="adm-help adm-flat adm-mt-2">Tidak ada yang menunggu admin di pesanan ini.</p>
        @endif
    </article>
@empty
    @php
        $adaKataKunci = trim((string) ($filters['q'] ?? '')) !== '';
        $adaFilterLain = array_filter([
            $filters['status'] ?? '',
            $filters['month'] ?? '',
            $filters['from'] ?? '',
            $filters['to'] ?? '',
        ]);
        $urlTanpaKataKunci = route('admin.rental.orders', array_filter(array_merge(
            request()->query(),
            ['q' => null, 'page' => null]
        )));
    @endphp
    <div class="adm-empty" data-adm-reveal="empty">
        <span class="adm-empty__icon" aria-hidden="true"><span class="bk-i">@include('layouts.component._icon', ['name' => 'folder-open', 'size' => 24])</span></span>
        @if($adaKataKunci)
            <span class="adm-empty__title">Tidak ada pesanan untuk “{{ $filters['q'] }}”</span>
            <p>Kata kunci hanya dicocokkan dengan nomor referensi, nama pelanggan, nama penerima, dan nama papan. Periksa ejaannya, atau mulai dari daftar penuh.</p>
            <p class="adm-empty__actions">
                <a class="btn secondary" href="{{ $urlTanpaKataKunci }}">Hapus kata kunci</a>
                <a class="btn secondary" href="{{ route('admin.rental.orders') }}">Tampilkan semua pesanan</a>
            </p>
        @elseif($adaFilterLain)
            <span class="adm-empty__title">Tidak ada pesanan pada filter ini</span>
            <p>Filter status atau tanggal terlalu sempit untuk saat ini. Longgarkan dulu, lalu persempit lagi bila perlu.</p>
            <a class="btn secondary" href="{{ route('admin.rental.orders') }}">Longgarkan filter</a>
        @else
            <span class="adm-empty__title">Belum ada pesanan sama sekali</span>
            <p>Pesanan baru muncul di sini begitu pelanggan menyelesaikan pemesanan dari etalase.</p>
            <a class="btn secondary" href="{{ route('admin.catalog.index') }}">Buka katalog</a>
        @endif
    </div>
@endforelse

<div class="pagination">{{ $orders->links() }}</div>
@endsection
