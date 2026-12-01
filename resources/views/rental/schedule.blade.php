@extends('layouts.admin')
@section('back', route('dashboard.admin'))
@section('title', 'Jadwal sewa')
@section('crumbs')<a href="{{ route('admin.rental.orders') }}">Pesanan sewa</a><span class="adm-crumbs__sep" aria-hidden="true">/</span><strong>Jadwal sewa</strong>@endsection
@section('content')
@php
    $prevMonth = $month->copy()->subMonth()->format('Y-m');
    $nextMonth = $month->copy()->addMonth()->format('Y-m');
@endphp

<div class="adm-page-head" data-adm-reveal="head">
    <div class="adm-page-head__text">
        <span class="adm-kicker">Operasional</span>
        <h1>Jadwal sewa</h1>
        <p class="adm-page-sub">Semua hari dalam periode sewa, termasuk penerimaan dan pengembalian.</p>
        <details class="adm-page-note">
            <summary>Selengkapnya</summary>
            <p>Unit menunggu sudah menahan tanggal sampai tenggat konfirmasi; unit terkonfirmasi menahannya secara tetap. Jadwal ini perkiraan, bukan bukti serah terima aktual.</p>
        </details>
    </div>
    <div class="adm-actions">
        <a class="btn secondary" href="{{ route('admin.rental.orders') }}">Pesanan sewa</a>
    </div>
</div>

<form class="adm-toolbar" method="get" action="{{ route('admin.rental.schedule') }}" data-adm-reveal="filter">
    <div class="adm-field-grid">
        <div class="adm-field">
            <label for="adm-schedule-month">Bulan</label>
            <input id="adm-schedule-month" type="month" name="month" value="{{ $month->format('Y-m') }}" required>
        </div>
        <div class="adm-field">
            <label for="adm-schedule-status">Status unit</label>
            <select id="adm-schedule-status" name="status">
                <option value="">Semua status aktif</option>
                @foreach(\App\Support\RentalLabels::SCHEDULE_STATUS as $value => $label)
                    <option value="{{ $value }}" @selected(($input['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="adm-field">
            <label for="adm-schedule-activity">Kegiatan</label>
            <select id="adm-schedule-activity" name="activity">
                <option value="">Seluruh periode sewa</option>
                @foreach(\App\Support\RentalLabels::SCHEDULE_ACTIVITY as $value => $label)
                    <option value="{{ $value }}" @selected(($input['activity'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="adm-row">
        <button class="btn" type="submit">Tampilkan</button>
        <a class="btn secondary" href="{{ route('admin.rental.schedule') }}">Atur ulang filter</a>
        <span class="adm-row adm-push adm-row--tight">
            <a class="btn secondary adm-btn--sm" href="{{ route('admin.rental.schedule', array_merge($input, ['month' => $prevMonth])) }}">← Bulan sebelumnya</a>
            <a class="btn secondary adm-btn--sm" href="{{ route('admin.rental.schedule', array_merge($input, ['month' => $nextMonth])) }}">Bulan berikutnya →</a>
        </span>
    </div>
    <p class="adm-toolbar__hint">Bulan, status, dan kegiatan langsung berlaku saat diubah.</p>
</form>

@php
    $hariIni = now('Asia/Jakarta')->toDateString();
    $hariTerisi = collect($days)->filter(fn ($day) => count($day['units']) > 0)->values();
    $hariKosong = collect($days)->reject(fn ($day) => count($day['units']) > 0)->values();
    $jumlahUnit = collect($days)->sum(fn ($day) => count($day['units']));
    $hariIniAda = collect($days)->first(fn ($day) => $day['date']->toDateString() === $hariIni);
    /* Kalender indeks: hari-hari bulan ini disusun menjadi baris mingguan,
       Senin lebih dulu. Sel kosong di awal/akhir bulan diisi `null` supaya
       tanggal 1 selalu jatuh di kolom hari yang benar. */
    $mingguKal = [];
    $selKal = array_fill(0, (int) $month->dayOfWeekIso - 1, null);
    foreach ($days as $hariKal) {
        $selKal[] = $hariKal;
        if (count($selKal) === 7) {
            $mingguKal[] = $selKal;
            $selKal = [];
        }
    }
    if ($selKal !== []) {
        $selKal = array_pad($selKal, 7, null);
        $mingguKal[] = $selKal;
    }

    /* Tanggal kosong diringkas menjadi rentang: "1–5, 8, 12–15 Nov" lebih
       cepat dibaca daripada delapan belas butir tanggal. */
    $rentangKosong = [];
    $awalRentang = null;
    $akhirRentang = null;
    foreach ($hariKosong as $hariKosongIni) {
        $tanggalKosong = $hariKosongIni['date'];
        if ($awalRentang === null) {
            $awalRentang = $akhirRentang = $tanggalKosong;
            continue;
        }
        if ($tanggalKosong->toDateString() === $akhirRentang->copy()->addDay()->toDateString()) {
            $akhirRentang = $tanggalKosong;
            continue;
        }
        $rentangKosong[] = [$awalRentang, $akhirRentang];
        $awalRentang = $akhirRentang = $tanggalKosong;
    }
    if ($awalRentang !== null) {
        $rentangKosong[] = [$awalRentang, $akhirRentang];
    }

    $hapusJadwal = fn (string $kunci) => route('admin.rental.schedule', array_filter(array_merge($input, ['month' => $month->format('Y-m'), $kunci => null])));
    $chipJadwal = [];
    if (! empty($input['status'])) {
        $chipJadwal[] = ['label' => 'Status: '.(\App\Support\RentalLabels::SCHEDULE_STATUS[$input['status']] ?? $input['status']), 'remove' => $hapusJadwal('status')];
    }
    if (! empty($input['activity'])) {
        $labelKegiatan = \App\Support\RentalLabels::activity($input['activity']);
        $chipJadwal[] = ['label' => 'Kegiatan: '.$labelKegiatan, 'remove' => $hapusJadwal('activity')];
    }
@endphp
@include('layouts.component.admin._filter_state', ['chips' => $chipJadwal, 'resetUrl' => route('admin.rental.schedule')])

{{-- ── Pengembalian berkelompok ────────────────────────────────────────────
     Papan kembali berkelompok (satu pelanggan tiga papan, atau lima papan
     dari satu acara). Menandainya satu per satu membuat admin kehilangan
     jejak mana yang sudah dicoret. Panel ini memakai daftar yang sama dengan
     lembar cetaknya, jadi angka di layar dan di kertas tidak bisa berbeda. --}}
@if($pengembalian->isNotEmpty())
    <section class="adm-card adm-mt-4 adm-bulk-return" aria-labelledby="judul-pengembalian" data-adm-reveal="bulk">
        <div class="adm-card__head">
            <div>
                <span class="adm-kicker">Pengembalian</span>
                <h2 class="adm-title--tight" id="judul-pengembalian">{{ $pengembalian->count() }} papan belum ditandai kembali</h2>
            </div>
            <a class="adm-btn adm-btn--ghost adm-btn--sm" href="{{ route('admin.rental.schedule.return-sheet') }}">Lembar cetak pengembalian</a>
        </div>
        <p class="adm-help">Centang papan yang sudah benar-benar kamu terima, lalu tandai sekaligus. Papan yang belum diserahkan akan dilewati dan disebut namanya, jadi tidak ada status yang berubah tanpa sengaja.</p>

        <form method="post" action="{{ route('admin.rental.return-many') }}" data-adm-pick>
            @csrf
            <div class="adm-scroll-x" tabindex="0" role="region" aria-label="Papan yang menunggu ditandai kembali">
                <table class="adm-table adm-table--stack">
                    <caption class="adm-help">Papan yang sudah diserahkan dan menunggu kembali</caption>
                    <thead>
                        <tr>
                            <th scope="col">Pilih</th>
                            <th scope="col">Papan</th>
                            <th scope="col">Pesanan</th>
                            <th scope="col">Pelanggan</th>
                            <th scope="col">Tanggal kembali</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($pengembalian as $unit)
                            @php $terlambat = $unit->ends_on->toDateString() < $hariIni; @endphp
                            <tr>
                                <td data-label="Pilih">
                                    <span class="adm-pickbox">
                                        <input id="kembali-{{ $unit->id }}" type="checkbox" name="units[]" value="{{ $unit->id }}" checked aria-label="Pilih unit {{ $unit->product_name }} untuk ditandai kembali">
                                    </span>
                                </td>
                                <td data-label="Papan">
                                    <span class="adm-ref">{{ $unit->product_name }}</span>
                                    <p class="adm-help adm-note-line">{{ $unit->return_method === 'collection' ? 'Diambil penjual' : 'Dikembalikan pelanggan' }}</p>
                                </td>
                                <td data-label="Pesanan"><a href="{{ route('admin.rental.orders.show', $unit->order) }}#unit-{{ $unit->id }}">{{ $unit->order->reference }}</a></td>
                                <td data-label="Pelanggan">{{ $unit->order->customer?->name ?? 'Pelanggan tidak tersedia' }}</td>
                                <td data-label="Tanggal kembali" class="adm-table__num">
                                    {{ $unit->ends_on->format('d/m/Y') }}
                                    @if($terlambat)<span class="adm-badge adm-badge--pending">Lewat</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="adm-row adm-row--between adm-row--top adm-mt-3">
                <div class="adm-field">
                    <label for="catatan-pengembalian">Catatan pengembalian (opsional)</label>
                    <input id="catatan-pengembalian" name="note" type="text" maxlength="1000" placeholder="Contoh: Papan kembali lengkap tanpa kerusakan" @error('note') aria-invalid="true" aria-describedby="catatan-pengembalian-error" @enderror>
                    @error('note')<p class="adm-help" id="catatan-pengembalian-error" role="alert">{{ $message }}</p>@enderror
                </div>
                {{-- Penghitung dipasang di sini, bukan di atas tabel: yang perlu
                     diketahui admin adalah "berapa yang akan saya kirim", tepat
                     sebelum menekan tombolnya. Tanpa JavaScript angkanya sudah
                     benar karena server mencetaknya. --}}
                <div class="adm-stack">
                    <p class="adm-help adm-flat" aria-live="polite" data-adm-pick-count>{{ $pengembalian->count() }} papan dipilih</p>
                    <div class="adm-row adm-row--tight">
                        <button class="btn" type="submit" data-adm-pick-submit>Tandai pilihan kembali</button>
                        <button class="adm-btn adm-btn--ghost adm-btn--sm" type="button" data-adm-pick-toggle hidden>Lepas semua</button>
                    </div>
                </div>
            </div>
        </form>
    </section>
@endif

{{-- Tombol bulan sebelumnya/berikutnya juga ada di toolbar, tetapi saat admin
     sudah menggulir ke kalender, kembali ke atas hanya untuk berpindah bulan
     terasa memutus alur. Pasangan ini mengapit judul bulan. --}}
<div class="adm-row adm-row--between adm-month-row" data-adm-reveal="month">
    <div class="adm-row adm-row--tight adm-month-nav">
        <a class="adm-iconbtn" href="{{ route('admin.rental.schedule', array_merge($input, ['month' => $prevMonth])) }}" aria-label="Bulan sebelumnya" title="Bulan sebelumnya">@include('layouts.component._icon', ['name' => 'chevron-left', 'size' => 18])</a>
        <h2>{{ $month->locale('id')->translatedFormat('F Y') }}</h2>
        <a class="adm-iconbtn" href="{{ route('admin.rental.schedule', array_merge($input, ['month' => $nextMonth])) }}" aria-label="Bulan berikutnya" title="Bulan berikutnya">@include('layouts.component._icon', ['name' => 'chevron-right', 'size' => 18])</a>
    </div>
    <span class="adm-row adm-row--tight">
        @if($hariIniAda)
            <a class="adm-btn adm-btn--ghost adm-btn--sm" href="#hari-ini">Hari ini</a>
        @endif
        <span class="adm-chip">{{ $jumlahUnit }} unit terjadwal · {{ $hariTerisi->count() }} tanggal terisi</span>
    </span>
</div>

@if($hariTerisi->isEmpty())
    <div class="adm-empty" data-adm-reveal="empty">
        <span class="adm-empty__icon" aria-hidden="true"><span class="bk-i">@include('layouts.component._icon', ['name' => 'calendar', 'size' => 24])</span></span>
        <span class="adm-empty__title">Belum ada unit di {{ $month->locale('id')->translatedFormat('F Y') }}</span>
        <p>Tanggal baru terisi setelah pesanan dikonfirmasi. Lihat bulan lain, atau buka antrean pesanan yang menunggu konfirmasi.</p>
        <span class="adm-row adm-row--center adm-row--tight">
            <a class="btn secondary" href="{{ route('admin.rental.schedule', ['month' => $prevMonth]) }}">← {{ $month->copy()->subMonth()->locale('id')->translatedFormat('F Y') }}</a>
            <a class="btn secondary" href="{{ route('admin.rental.schedule', ['month' => $nextMonth]) }}">{{ $month->copy()->addMonth()->locale('id')->translatedFormat('F Y') }} →</a>
            <a class="btn" href="{{ route('admin.rental.orders', ['status' => 'pending']) }}">Pesanan menunggu konfirmasi</a>
        </span>
    </div>
@else
    {{-- Kalender indeks: bentuk bulan dalam satu pandangan. Angka besar adalah
         tanggal, angka kecil di bawahnya jumlah unit; tanggal yang bertaut
         melompat ke kartunya di bawah. Hanya hari ber-unit yang menjadi
         tautan, jadi tidak ada tautan yang mendarat di tempat kosong. --}}
    <table class="adm-monthgrid" data-adm-reveal="monthgrid">
        <caption class="bk-sr-only">
            Kalender {{ $month->locale('id')->translatedFormat('F Y') }}:
            {{ $jumlahUnit }} unit pada {{ $hariTerisi->count() }} tanggal.
            Angka besar adalah tanggal; tanggal yang bertaut bisa diketuk untuk
            melompat ke daftar hari itu.
        </caption>
        <thead>
            <tr>
                <th scope="col" abbr="Senin">Sen</th>
                <th scope="col" abbr="Selasa">Sel</th>
                <th scope="col" abbr="Rabu">Rab</th>
                <th scope="col" abbr="Kamis">Kam</th>
                <th scope="col" abbr="Jumat">Jum</th>
                <th scope="col" abbr="Sabtu">Sab</th>
                <th scope="col" abbr="Minggu">Min</th>
            </tr>
        </thead>
        <tbody>
            @foreach($mingguKal as $mingguIni)
                <tr>
                    @foreach($mingguIni as $hariSel)
                        @if(! $hariSel)
                            <td aria-hidden="true"></td>
                        @else
                            @php
                                $tanggalSel = $hariSel['date']->toDateString();
                                $jumlahSel = count($hariSel['units']);
                                $kelasSel = $jumlahSel > 0
                                    ? 'is-filled'.($jumlahSel >= 3 ? ' is-dense' : '')
                                    : 'is-empty'.($hariSel['date']->dayOfWeekIso >= 6 ? ' is-weekend' : '');
                                $kelasSel .= $tanggalSel === $hariIni ? ' is-today' : '';
                            @endphp
                            <td>
                                @if($jumlahSel > 0)
                                    {{-- Kartu hari ini ber-id `hari-ini` (dipakai juga oleh
                                         tombol "Hari ini" di atas), jadi tautannya harus
                                         menunjuk ke sana — bukan ke #hari-<tanggal> yang
                                         tidak pernah ada. --}}
                                    <a class="adm-monthgrid__cell {{ $kelasSel }}" href="{{ $tanggalSel === $hariIni ? '#hari-ini' : '#hari-'.$tanggalSel }}"
                                       @if($tanggalSel === $hariIni) aria-current="date" @endif
                                       aria-label="{{ $hariSel['date']->locale('id')->translatedFormat('l, j F Y') }}, {{ $jumlahSel }} unit">
                                        <span class="adm-monthgrid__num">{{ $hariSel['date']->format('j') }}</span>
                                        <span class="adm-monthgrid__count">{{ $jumlahSel }}</span>
                                    </a>
                                @else
                                    <span class="adm-monthgrid__cell {{ $kelasSel }}"
                                          @if($tanggalSel === $hariIni) aria-current="date" @endif>
                                        <span class="adm-monthgrid__num">{{ $hariSel['date']->format('j') }}</span>
                                    </span>
                                @endif
                            </td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="adm-help adm-flat">Tanggal yang bertaut bisa diketuk untuk melompat ke kartunya; angka kecil di bawah tanggal adalah jumlah unit pada hari itu.</p>

    <div class="adm-grid adm-grid--auto">
        @foreach($hariTerisi as $day)
            @php
                $tanggal = $day['date']->toDateString();
                $terima = $day['units']->filter(fn ($unit) => $unit->starts_on->toDateString() === $tanggal)->count();
                $kembali = $day['units']->filter(fn ($unit) => $unit->ends_on->toDateString() === $tanggal)->count();
                $acara = $day['units']->filter(fn ($unit) => $unit->event_on->toDateString() === $tanggal)->count();
                // Kelas dihitung di sini, bukan disisipkan di dalam atribut:
                // pemindai kelas pada tes hanya membaca atribut `class` yang
                // berisi nama kelas, bukan potongan Blade di tengahnya.
                $kelasKartu = 'adm-card adm-card--hover'.($tanggal === $hariIni ? ' adm-card--today' : '');
            @endphp
            <section class="{{ $kelasKartu }}" id="{{ $tanggal === $hariIni ? 'hari-ini' : 'hari-'.$tanggal }}" data-adm-reveal="days">
                <div class="adm-card__head">
                    <div>
                        <span class="adm-kicker">{{ $day['date']->locale('id')->translatedFormat('l') }}{{ $tanggal === $hariIni ? ' · hari ini' : '' }}</span>
                        <h3 class="adm-title--tight">{{ $day['date']->locale('id')->translatedFormat('d F Y') }}</h3>
                    </div>
                    <span class="adm-chip">{{ count($day['units']) }} unit</span>
                </div>

                @if($terima || $kembali || $acara)
                    <p class="adm-row adm-row--tight adm-flat">
                        @if($terima)<span class="adm-badge adm-badge--confirmed">{{ $terima }} serah terima</span>@endif
                        @if($acara)<span class="adm-badge adm-badge--info">{{ $acara }} acara</span>@endif
                        @if($kembali)<span class="adm-badge adm-badge--pending">{{ $kembali }} pengembalian</span>@endif
                    </p>
                @endif

                @foreach($day['units'] as $unit)
                    @php
                        $keadaan = \App\Support\RentalLabels::unitState($unit->status, $unit->progress);
                        $antar = $unit->delivery_method === 'delivery'
                            ? 'Diantar penjual'.($unit->delivery_address ? ' · '.$unit->delivery_address : '')
                            : 'Diambil sendiri';
                        $jemput = $unit->return_method === 'collection'
                            ? 'Diambil kembali penjual'.($unit->return_address ? ' · '.$unit->return_address : '')
                            : 'Dikembalikan sendiri';
                    @endphp
                    <div class="adm-divider-row">
                        <div class="adm-row adm-row--between adm-row--top adm-row--tight">
                            <div class="adm-unitline">
                                <span class="adm-unitline__name">{{ $unit->product_name }}</span>
                                <p class="adm-unitline__meta">{{ $unit->order->customer?->name ?? 'Pelanggan tidak tersedia' }} · Penerima {{ $unit->recipient_name }}</p>
                                <p class="adm-unitline__meta">Acara {{ $unit->event_on->format('d/m') }} · kembali {{ $unit->ends_on->format('d/m') }}</p>
                            </div>
                            <span class="adm-state" data-tone="{{ $keadaan['tone'] }}">{{ $keadaan['label'] }}</span>
                        </div>

                        {{-- Hanya kegiatan yang benar-benar terjadi pada tanggal kartu
                             ini. Dulu ada baris "Acara hari ini" yang mengulang
                             tanggal di baris atas tanpa menambah informasi. --}}
                        @if($unit->starts_on->toDateString() === $tanggal)
                            <p class="adm-unitline__today"><b>Serah terima</b><span>{{ $antar }}</span></p>
                        @endif
                        @if($unit->ends_on->toDateString() === $tanggal)
                            <p class="adm-unitline__today"><b>Pengembalian</b><span>{{ $jemput }}</span></p>
                        @endif

                        <div class="adm-row adm-row--between adm-mt-3">
                            {{-- Nomor pesanan ikut ditampilkan: admin sering
                                 memegang daftar pesanan di layar lain dan perlu
                                 mencocokkan unit tanpa membukanya. --}}
                            <span class="adm-ref">{{ $unit->order->reference }}</span>
                            <a href="{{ route('admin.rental.orders.show', $unit->order) }}#unit-{{ $unit->id }}">Buka unit</a>
                        </div>
                    </div>
                @endforeach

                {{-- Lembar itu hanya berisi serah terima. Menawarkannya pada
                     hari yang isinya cuma pengembalian membuat admin membuka
                     halaman kosong dan mengira datanya hilang. --}}
                @if($terima)
                    <div class="adm-card__foot">
                        <a class="adm-btn adm-btn--ghost adm-btn--sm" href="{{ route('admin.rental.schedule.daily-sheet', ['date' => $tanggal]) }}">Lembar serah terima ({{ $terima }} unit)</a>
                    </div>
                @endif
            </section>
        @endforeach
    </div>

    @if($hariKosong->isNotEmpty())
        <div class="adm-quietdays adm-mt-4" data-adm-reveal="quiet">
            <details>
                <summary>{{ $hariKosong->count() }} tanggal lain tanpa unit di bulan ini</summary>
                <ul>
                    @foreach($rentangKosong as [$dariKosong, $sampaiKosong])
                        <li>
                            {{ $dariKosong->format('j') }}@if($dariKosong->toDateString() !== $sampaiKosong->toDateString())–{{ $sampaiKosong->format('j') }}@endif
                            {{ $dariKosong->locale('id')->translatedFormat('M') }}
                        </li>
                    @endforeach
                </ul>
            </details>
        </div>
    @endif
@endif
@endsection
