@extends('layouts.admin')
@section('back', route('dashboard.admin'))
@section('title', 'Buku kas')
@section('crumbs')<strong>Buku kas</strong>@endsection
@section('content')
@php
    $currentIncome = (int) ($current['income'] ?? 0);
    $currentExpense = (int) ($current['expense'] ?? 0);
    $previousIncome = (int) ($previous['income'] ?? 0);
    $previousExpense = (int) ($previous['expense'] ?? 0);
    $currentNet = $currentIncome - $currentExpense;
    $previousNet = $previousIncome - $previousExpense;

    /* Rupiah dengan tanda minus di depan "Rp", bukan "Rp -150.000". Nilai
       negatif muncul di baris selisih ketika pengeluaran lebih besar dari
       pemasukan — kalimat "Rp -150.000" terbaca seperti salah ketik. */
    $rp = function (int $nilai): string {
        return ($nilai < 0 ? '−Rp ' : 'Rp ').number_format(abs($nilai), 0, ',', '.');
    };

    /* Perbandingan dengan periode sebelumnya: angka mentah sudah ada di kartu
       sebelah, tetapi admin tetap harus menghitung sendiri selisihnya. Di sini
       selisihnya diubah menjadi satu penanda arah (naik / turun / tetap) plus
       persentase, dan angka lengkapnya diucapkan pembaca layar. */
    $banding = function (int $sekarang, int $sebelum): ?array {
        if ($sebelum === 0) {
            return $sekarang === 0 ? null : ['arah' => 'baru', 'label' => 'baru', 'persen' => null];
        }
        $persen = (int) round((($sekarang - $sebelum) / $sebelum) * 100);
        if ($persen === 0) {
            return ['arah' => 'tetap', 'label' => 'tetap', 'persen' => 0];
        }

        return [
            'arah' => $persen > 0 ? 'naik' : 'turun',
            'label' => ($persen > 0 ? '+' : '−').abs($persen).'%',
            'persen' => $persen,
        ];
    };
    $bandingMasuk = $banding($currentIncome, $previousIncome);
    $bandingKeluar = $banding($currentExpense, $previousExpense);

    /* Kalimat pembanding untuk pembaca layar: penanda persentase saja tidak
       cukup, angka aslinya ikut disebut supaya tidak perlu menghitung. Kata
       "tetap" dan "baru ada" tidak diberi embel-embel "0 persen". */
    $kataBanding = function (array $b): string {
        if ($b['arah'] === 'baru') {
            return 'baru ada';
        }
        if ($b['arah'] === 'tetap' || $b['persen'] === 0) {
            return 'tetap';
        }

        return $b['arah'].' '.abs((int) $b['persen']).' persen';
    };
    $kalimatBanding = [];
    if ($bandingMasuk) {
        $kalimatBanding[] = 'pemasukan '.$kataBanding($bandingMasuk).' ('.
            $rp($previousIncome).' menjadi '.$rp($currentIncome).')';
    }
    if ($bandingKeluar) {
        $kalimatBanding[] = 'pengeluaran '.$kataBanding($bandingKeluar).' ('.
            $rp($previousExpense).' menjadi '.$rp($currentExpense).')';
    }

    $labelPeriode = ['day' => 'Harian', 'week' => 'Mingguan', 'month' => 'Bulanan', 'year' => 'Tahunan'][$period] ?? $period;

    /* Tautan ke periode sebelumnya: periode tetap, tanggal acuan digeser ke
       awal periode sebelumnya. Tanpa ini, "periode kosong" hanya memberi tahu
       bahwa tidak ada data, bukan cara melihat data terdekat. */
    $tautanSebelum = route('admin.rental.cashbook.index', [
        'period' => $period,
        'date' => $previousStart->toDateString(),
    ]);

    // Melepas satu filter tidak boleh ikut menghapus yang lain: tanggal acuan
    // tetap dibawa saat yang dilepas adalah periode.
    $hapusKas = fn (string $kunci) => route('admin.rental.cashbook.index', array_filter(array_merge(
        ['period' => $period, 'date' => $date->toDateString()],
        [$kunci => null]
    )));
    $chipKas = [
        ['label' => 'Periode: '.$labelPeriode, 'remove' => $hapusKas('period')],
        ['label' => 'Tanggal acuan '.$date->format('d/m/Y'), 'remove' => null],
    ];

    /* Penanda arah: "naik" dan "turun" sengaja tanpa warna (kartu statistik
       bukan tempat menghakimi), hanya "baru ada" yang diberi nada informasi. */
    $kelasDelta = fn (array $b): string => 'adm-delta'.($b['arah'] === 'baru'
        ? ' adm-delta--baru'
        : ($b['arah'] === 'tetap' ? ' adm-delta--tetap' : ''));

    /* Sumber catatan ditulis dalam bahasa manusia. Sebelumnya kolom ini
       menampilkan nilai mentah basis data ("rental_payment", "manual"), yang
       tidak berarti apa pun bagi admin baru. */
    $sumberKas = [
        'rental_payment' => ['Pembayaran sewa', 'otomatis'],
        'rental_refund' => ['Pengembalian dana', 'otomatis'],
        'manual' => ['Catatan manual', 'manual'],
    ];

    /* Dua kategori ditulis mesin ('income', 'pengembalian'), sisanya diketik
       admin apa adanya. Yang mesin diterjemahkan; yang manusia dibiarkan utuh
       supaya tidak terasa "diperbaiki" tanpa izin. */
    $kategoriMesin = ['income' => 'Pemasukan sewa', 'pengembalian' => 'Pengembalian dana'];
    $labelKategori = fn ($kategori) => $kategoriMesin[$kategori] ?? ($kategori ?: '-');
@endphp

<div class="adm-page-head" data-adm-reveal="head">
    <div class="adm-page-head__text">
        <span class="adm-kicker">Keuangan</span>
        <h1>Buku kas</h1>
        <p class="adm-page-sub">Pembayaran sewa tercatat otomatis; di sini kamu hanya menambah transaksi manual.</p>
        <details class="adm-page-note">
            <summary>Selengkapnya</summary>
            <p>Pembayaran sewa masuk otomatis pada tanggal verifikasi. Jangan catat pembayaran itu lagi secara manual. Pengembalian dana dicatat dari pembayaran terkait, begitu pula koreksi nominal.</p>
        </details>
    </div>
    <div class="adm-actions">
        <a class="btn secondary" href="{{ route('admin.rental.cashbook.export', ['period' => $period, 'date' => $date->toDateString()]) }}">Unduh CSV periode ini</a>
    </div>
</div>

<form class="adm-toolbar" method="get" action="{{ route('admin.rental.cashbook.index') }}" data-adm-reveal="filter">
    <div class="adm-field-grid">
        <div class="adm-field">
            <label for="adm-cash-period">Periode</label>
            <select id="adm-cash-period" name="period">
                <option value="day" @selected($period === 'day')>Harian</option>
                <option value="week" @selected($period === 'week')>Mingguan</option>
                <option value="month" @selected($period === 'month')>Bulanan</option>
                <option value="year" @selected($period === 'year')>Tahunan</option>
            </select>
        </div>
        <div class="adm-field">
            <label for="adm-cash-date">Tanggal acuan</label>
            <input id="adm-cash-date" type="date" name="date" value="{{ $date->toDateString() }}" required>
        </div>
    </div>
    <div class="adm-row">
        <button class="btn" type="submit">Tampilkan</button>
        <a class="btn secondary" href="{{ route('admin.rental.cashbook.index') }}">Atur ulang filter</a>
    </div>
    <p class="adm-toolbar__hint">Periode dan tanggal langsung berlaku saat diubah.</p>
</form>

@include('layouts.component.admin._filter_state', ['chips' => $chipKas])

<div class="adm-grid adm-grid--2">
    <section class="adm-card" data-adm-reveal="summary">
        <div class="adm-card__head">
            <h2>Periode dipilih</h2>
            <span class="adm-chip">{{ $start->format('d/m/Y') }} – {{ $end->format('d/m/Y') }}</span>
        </div>
        <div class="adm-stats">
            <div class="adm-stat">
                <div class="adm-stat__top">
                    <span class="adm-stat__icon adm-stat__icon--green" aria-hidden="true">@include('layouts.component._icon', ['name' => 'dollar-sign', 'size' => 20])</span>
                    @if($bandingMasuk)
                        <span class="{{ $kelasDelta($bandingMasuk) }}" aria-hidden="true">
                            @include('layouts.component._icon', ['name' => $bandingMasuk['arah'] === 'naik' ? 'chevron-up' : ($bandingMasuk['arah'] === 'turun' ? 'chevron-down' : ($bandingMasuk['arah'] === 'baru' ? 'sparkles' : 'minus')), 'size' => 14])
                            <span>{{ $bandingMasuk['label'] }}</span>
                        </span>
                    @endif
                </div>
                <div class="adm-stat__value" data-adm-count data-to="{{ $currentIncome }}" data-prefix="Rp ">{{ $rp($currentIncome) }}</div>
                <div class="adm-stat__label">Pemasukan</div>
                @if($bandingMasuk)
                    <div class="adm-stat__hint">Periode lalu {{ $rp($previousIncome) }}</div>
                @endif
            </div>
            <div class="adm-stat">
                <div class="adm-stat__top">
                    <span class="adm-stat__icon adm-stat__icon--amber" aria-hidden="true">@include('layouts.component._icon', ['name' => 'receipt', 'size' => 20])</span>
                    @if($bandingKeluar)
                        <span class="{{ $kelasDelta($bandingKeluar) }}" aria-hidden="true">
                            @include('layouts.component._icon', ['name' => $bandingKeluar['arah'] === 'naik' ? 'chevron-up' : ($bandingKeluar['arah'] === 'turun' ? 'chevron-down' : ($bandingKeluar['arah'] === 'baru' ? 'sparkles' : 'minus')), 'size' => 14])
                            <span>{{ $bandingKeluar['label'] }}</span>
                        </span>
                    @endif
                </div>
                <div class="adm-stat__value" data-adm-count data-to="{{ $currentExpense }}" data-prefix="Rp ">{{ $rp($currentExpense) }}</div>
                <div class="adm-stat__label">Pengeluaran</div>
                @if($bandingKeluar)
                    <div class="adm-stat__hint">Periode lalu {{ $rp($previousExpense) }}</div>
                @endif
            </div>
            <div class="adm-stat {{ $currentNet < 0 ? 'adm-stat--minus' : '' }}">
                <div class="adm-stat__top">
                    <span class="adm-stat__icon adm-stat__icon--blue" aria-hidden="true">@include('layouts.component._icon', ['name' => 'bar-chart', 'size' => 20])</span>
                </div>
                <div class="adm-stat__value" data-adm-count data-to="{{ $currentNet }}" data-prefix="Rp " data-prefix-negative="−Rp ">{{ $rp($currentNet) }}</div>
                <div class="adm-stat__label">Selisih</div>
                <div class="adm-stat__hint">{{ $currentNet < 0 ? 'Pengeluaran lebih besar dari pemasukan.' : 'Sisa setelah pengeluaran.' }}</div>
            </div>
        </div>
        @if($kalimatBanding)
            <p class="bk-sr-only">Dibanding {{ $previousStart->format('d/m/Y') }}–{{ $previousEnd->format('d/m/Y') }}: {{ implode(', ', $kalimatBanding) }}.</p>
        @endif
    </section>

    <section class="adm-card adm-cash-prev" data-adm-reveal="summary">
        <div class="adm-card__head">
            <h2>Periode sebelumnya</h2>
            <span class="adm-chip">{{ $previousStart->format('d/m/Y') }} – {{ $previousEnd->format('d/m/Y') }}</span>
        </div>
        <dl class="adm-prev-list">
            <div class="adm-prev-list__row">
                <dt>Pemasukan</dt>
                <dd>{{ $rp($previousIncome) }}</dd>
            </div>
            <div class="adm-prev-list__row">
                <dt>Pengeluaran</dt>
                <dd>{{ $rp($previousExpense) }}</dd>
            </div>
            <div class="adm-prev-list__row {{ $previousNet < 0 ? 'is-minus' : '' }}">
                <dt>Selisih</dt>
                <dd>{{ $rp($previousNet) }}</dd>
            </div>
        </dl>
        <p class="adm-help adm-flat adm-mt-3">Angka pembanding, bukan bagian dari periode yang sedang dipilih.</p>
        <div class="adm-row adm-mt-3">
            <a class="adm-btn adm-btn--ghost adm-btn--sm" href="{{ $tautanSebelum }}">Buka periode ini</a>
        </div>
    </section>
</div>

<section class="adm-card adm-mt-gap adm-cash-entry" id="tambah-catatan" data-adm-reveal="form">
    <div class="adm-card__head">
        <h2>Tambah catatan manual</h2>
        <span class="adm-chip">Bukan pembayaran sewa</span>
    </div>
    <form class="adm-stack" method="post" action="{{ route('admin.rental.cashbook.store') }}">
        @csrf
        @include('rental.cashbook-fields', ['entry' => null])
        <div class="adm-row adm-row--between adm-row--top">
            <button class="btn" type="submit">Simpan catatan</button>
            <p class="adm-help adm-flat">Catatan yang tersimpan langsung muncul di daftar transaksi di bawah.</p>
        </div>
    </form>
</section>

<div class="adm-section-row" data-adm-reveal="table-title">
    <h2 class="adm-section-title">Daftar transaksi</h2>
    @if(!$entries->isEmpty())
        <span class="adm-help">{{ $entries->total() }} catatan · {{ $entries->currentPage() }}/{{ $entries->lastPage() }} halaman</span>
    @endif
</div>

@if($entries->isEmpty())
    <div class="adm-empty" data-adm-reveal="empty">
        <span class="adm-empty__icon" aria-hidden="true"><span class="bk-i">@include('layouts.component._icon', ['name' => 'book-open', 'size' => 24])</span></span>
        <span class="adm-empty__title">Belum ada catatan pada periode ini</span>
        <p>Ubah periode di atas, atau tambahkan catatan manual lewat formulir.</p>
        <div class="adm-empty__actions">
            <a class="btn secondary" href="{{ $tautanSebelum }}">Lihat periode sebelumnya</a>
            <a class="btn" href="#tambah-catatan">Tambah catatan</a>
        </div>
    </div>
@else
    <div class="adm-card adm-card--pad-0" data-adm-reveal="table">
        {{-- Wadah gulir mendatar harus bisa difokus papan ketik (WCAG 2.1.1). --}}
        <div class="adm-scroll-x" tabindex="0" role="region" aria-label="Tabel rincian kas">
            <table class="adm-table adm-table--stack">
                {{-- Keterangan tabel untuk pembaca layar: tanpa ini tabel hanya
                     dikenali sebagai "tabel" tanpa konteks. --}}
                <caption class="bk-sr-only">Rincian kas: tanggal, jenis, kategori, nominal, sumber, dan catatan</caption>
                <thead>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Jenis</th>
                        <th scope="col">Kategori</th>
                        <th scope="col" class="adm-table__amount">Nominal</th>
                        <th scope="col">Sumber</th>
                        <th scope="col">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($entries as $entry)
                        <tr>
                            <td data-label="Tanggal" class="adm-table__num">{{ $entry->entry_date->format('d/m/Y') }}</td>
                            <td data-label="Jenis">
                                <span class="adm-badge {{ $entry->entry_type === 'income' ? 'adm-badge--confirmed' : 'adm-badge--cancelled' }}">
                                    {{ $entry->entry_type === 'income' ? 'Pemasukan' : 'Pengeluaran' }}
                                </span>
                            </td>
                            <td data-label="Kategori">{{ $labelKategori($entry->category) }}</td>
                            <td data-label="Nominal" class="adm-table__num adm-table__amount"><strong>{{ $rp((int) $entry->amount) }}</strong></td>
                            <td data-label="Sumber" class="adm-table__source">
                                <span class="adm-table__source-label">{{ $sumberKas[$entry->source_type][0] ?? 'Catatan lama' }}</span>
                                <span class="adm-table__tag">{{ $sumberKas[$entry->source_type][1] ?? 'manual' }}</span>
                            </td>
                            <td data-label="Catatan">
                                <span>{{ $entry->notes }}</span>
                                @if($entry->source_type === 'manual' && !$entry->source_id)
                                    <details class="adm-table__details">
                                        <summary class="bk-disclosure">Ubah catatan manual</summary>
                                        <form class="adm-stack adm-table__form" method="post" action="{{ route('admin.rental.cashbook.update', $entry) }}">
                                            @csrf
                                            @method('PUT')
                                            @include('rental.cashbook-fields', ['entry' => $entry])
                                            <div><button class="btn secondary adm-btn--sm" type="submit">Simpan perubahan</button></div>
                                        </form>
                                        @include('layouts.component.admin._delete_form', [
                                            'action' => route('admin.rental.cashbook.destroy', $entry),
                                            'label' => 'Hapus catatan',
                                            'confirmLabel' => 'Ya, hapus catatan',
                                            'note' => 'Catatan manual Rp '.number_format($entry->amount, 0, ',', '.').' tanggal '.$entry->entry_date->format('d/m/Y').' akan dihapus dari buku kas.',
                                        ])
                                    </details>
                                @else
                                    <p class="adm-help adm-table__help">Catatan terkait transaksi tidak dapat diubah dari buku kas.</p>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="pagination">{{ $entries->links() }}</div>
@endsection
