@extends('layouts.admin')

@section('back', route('dashboard.admin'))
@section('title', 'Dasbor')
@section('crumbs')<strong>Ringkasan</strong>@endsection

{{-- Dulu halaman mandiri `<style>` ~300 baris + `_navbar_admin`. Semua gaya
     sekarang datang dari `berkah-admin.css` (shell admin) ditambah satu berkas
     khusus dasbor, jadi topbar, sidebar, toast, dan tema gelap otomatis sama
     dengan halaman admin lain.

     Susunan (putaran 58): papan kerja empat petak metrik → grafik arus kas
     berdampingan dengan antrean tugas yang bisa disaring → baris ringan
     "Hari ini", "Menunggu pelanggan", pesanan terbaru, dan pintasan. Tujuannya
     memangkas gulir: informasi yang paling sering dicari admin muat dalam satu
     layar, sisanya satu gulir pendek. --}}
@push('head')
    @php $berkasDasbor = public_path('css/berkah-dashboard.css'); @endphp
    <link rel="stylesheet" href="{{ asset('css/berkah-dashboard.css') }}{{ $berkasDasbor ? '?v='.filemtime($berkasDasbor) : '' }}">
@endpush

@section('content')
@php
    $fullName = trim(auth()->user()->name ?? 'Admin');
    $adminName = explode(' ', $fullName)[0] ?: 'Admin';
    $jam = (int) now('Asia/Jakarta')->format('H');
    $sapaan = $jam < 11 ? 'Selamat pagi' : ($jam < 15 ? 'Selamat siang' : ($jam < 19 ? 'Selamat sore' : 'Selamat malam'));
    $tanggal = now('Asia/Jakarta')->locale('id')->isoFormat('dddd, D MMMM YYYY');

    /* Baris yang angkanya nol tidak ditampilkan: daftar "perlu tindakan" yang
       penuh baris kosong membuat admin memindai tujuh baris untuk menemukan dua
       tugas. Urutan mengikuti tenggat — konfirmasi paling mendesak lebih dulu.
       `short` dipakai sebagai label ringkas di legenda bilah komposisi. */
    $attention = array_values(array_filter([
        [
            'route' => 'admin.rental.orders', 'status' => 'pending', 'icon' => 'orders', 'count' => $rentalPending,
            'text' => 'unit menunggu konfirmasi', 'short' => 'Konfirmasi',
            'note' => $rentalPendingNearest
                ? 'batas konfirmasi terdekat '.$rentalPendingNearest->format('d/m H:i').' WIB'
                : null,
        ],
        [
            'route' => 'admin.rental.orders', 'status' => 'schedule', 'icon' => 'time', 'count' => $rentalSchedule,
            'text' => 'pengajuan ubah jadwal menunggu keputusan', 'short' => 'Ubah jadwal', 'note' => null,
        ],
        [
            'route' => 'admin.rental.orders', 'status' => 'payment_pending', 'icon' => 'payment', 'count' => $rentalPaymentPending,
            'text' => 'bukti menunggu pemeriksaan', 'short' => 'Bukti bayar',
            'note' => $paymentPendingOldest
                ? 'bukti tertua '.$paymentPendingOldest->format('d/m H:i').' WIB'
                : null,
        ],
        [
            'route' => 'admin.rental.orders', 'status' => 'return_overdue', 'icon' => 'time', 'count' => $rentalReturnOverdue,
            'text' => 'unit sudah lewat tanggal kembali · tandai sudah dikembalikan', 'short' => 'Lewat kembali', 'note' => null,
        ],
        [
            'route' => 'admin.rental.orders', 'status' => 'review', 'icon' => 'search', 'count' => $rentalReview,
            'text' => 'unit dalam peninjauan manual', 'short' => 'Tinjau', 'note' => null,
        ],
        [
            'route' => 'admin.rental.orders', 'status' => 'transport_quote', 'icon' => 'location', 'count' => $rentalQuoteNeeded,
            'text' => 'unit memerlukan penawaran ongkos', 'short' => 'Ongkos', 'note' => null,
        ],
        [
            'route' => 'admin.rental.orders', 'status' => 'design_initial', 'icon' => 'archive', 'count' => $rentalDesignNeeded,
            'text' => 'unit memerlukan pratinjau awal', 'short' => 'Pratinjau', 'note' => null,
        ],
        [
            'route' => 'admin.rental.orders', 'status' => 'seller_cancelled', 'icon' => 'undo', 'count' => $rentalSellerCancelled,
            'text' => 'unit dibatalkan karena penjual · periksa tindak lanjut', 'short' => 'Batal penjual', 'note' => null,
        ],
    ], fn (array $baris) => $baris['count'] > 0));
    $attentionTotal = array_sum(array_column($attention, 'count'));

    /* Catatan penjelas hanya relevan bila baris pembatalan penjual ada. Dulu
       kalimatnya selalu tampil — termasuk saat nol pembatalan — sehingga kartu
       tugas ditutup keterangan tentang hal yang tidak ada di daftar. */
    $adaBatalPenjual = collect($attention)->contains(fn (array $baris) => $baris['status'] === 'seller_cancelled');

    /* Keadaan tugas otomatis, dalam kata yang bisa dibaca layar pembaca. */
    $labelDenyut = ['ok' => 'berjalan normal', 'late' => 'terlambat', 'never' => 'belum tercatat', 'error' => 'gagal'];

    /* Judul pita menyesuaikan sebabnya: pemasangan baru belum pernah menulis
       denyut (bukan "berhenti"), sedangkan tugas yang tadinya jalan lalu diam
       memang berhenti. Menyamakan keduanya membuat admin baru panik tanpa
       alasan, dan admin lama menganggapnya wajar. */
    $judulPita = $denyut['semua_bermasalah']
        ? 'Penjadwal tidak berjalan'
        : match ($denyut['utama']['state'] ?? '') {
            'never' => 'Penjadwal belum tercatat berjalan',
            'error' => 'Sebagian tugas otomatis gagal',
            default => 'Sebagian tugas otomatis berhenti',
        };

    /* ── Angka turunan: dihitung dari data yang sudah dimuat pengendali ───────
       Tidak ada kueri tambahan. Semua agregat 30 hari diambil dari $arusBulanan
       yang juga dipakai grafik, jadi angkanya mustahil berbeda dengan batang. */
    $masuk30 = array_sum(array_column($arusBulanan, 'masuk'));
    $keluar30 = array_sum(array_column($arusBulanan, 'keluar'));
    $net30 = $masuk30 - $keluar30;
    $rataMasuk = (int) round($masuk30 / max(1, count($arusBulanan)));
    $hariTerbaik = collect($arusBulanan)->sortByDesc('masuk')->first();
    $netBulan = (int) $pemasukanBulan - (int) $pengeluaranBulan;
    $marjinBulan = (int) $pemasukanBulan > 0 ? (int) round($netBulan / (int) $pemasukanBulan * 100) : null;
    $netBulanTeks = ($netBulan < 0 ? '−' : '').'Rp '.number_format(abs($netBulan), 0, ',', '.');

    $netHari = (int) $pemasukanHari - (int) $pengeluaranHari;
    $selisihKemarin = (int) $pemasukanHari - (int) $arusKemarin;
    $porsiKeluar = (int) $pemasukanHari > 0
        ? min(999, (int) round((int) $pengeluaranHari / (int) $pemasukanHari * 100))
        : null;

    /* Garis tren: polyline + poligon isian dihitung di server, jadi petak
       metrik tetap punya bentuk grafik tanpa JavaScript. Panjang garis ikut
       dihitung supaya animasi gambar (stroke-dashoffset) pas di kedua tema. */
    $spark = function (array $nilai, int $lebar = 120, int $tinggi = 40, bool $bertanda = false): array {
        $nilai = array_values(array_map('intval', $nilai));
        if ($nilai === []) {
            return ['line' => '0,'.$tinggi.' '.$lebar.','.$tinggi, 'area' => '', 'len' => 1];
        }

        $n = count($nilai);
        // Grafik selisih bisa negatif: skala dihitung dari titik terendah, bukan
        // dari nol, supaya hari minus tetap terlihat (bukan garis rata di dasar).
        $bawah = $bertanda ? min(0, min($nilai)) : 0;
        $skala = max(1, max($nilai) - $bawah);
        $langkah = $n > 1 ? $lebar / ($n - 1) : 0;
        $titik = [];
        $panjang = 0.0;
        $sebelum = null;

        foreach ($nilai as $i => $v) {
            $x = round($i * $langkah, 1);
            $y = round($tinggi - 2 - (($v - $bawah) / $skala) * ($tinggi - 6), 1);
            if ($sebelum !== null) {
                $panjang += sqrt((($x - $sebelum[0]) ** 2) + (($y - $sebelum[1]) ** 2));
            }
            $sebelum = [$x, $y];
            $titik[] = $x.','.$y;
        }

        return [
            'line' => implode(' ', $titik),
            'area' => '0,'.$tinggi.' '.implode(' ', $titik).' '.$lebar.','.$tinggi,
            'len' => (int) ceil($panjang),
        ];
    };

    $sparkMasuk = $spark(array_column($arusBulanan, 'masuk'));
    $sparkKeluar = $spark(array_column($arusBulanan, 'keluar'));
    $sparkNet = $spark(array_map(fn (array $hari) => $hari['masuk'] - $hari['keluar'], $arusBulanan), 120, 40, true);
@endphp

<div class="dash-board">
    {{-- Aurora dekoratif: tiga lapisan lembut yang bergeser berbeda kecepatan
         saat halaman digulir (CSS scroll-driven, lihat berkah-dashboard.css).
         Murni hiasan: aria-hidden, tanpa pointer-events, dan diam bila pengguna
         meminta gerak dikurangi. --}}
    <div class="dash-atmos" aria-hidden="true">
        <span class="dash-atmos__blob dash-atmos__blob--1"></span>
        <span class="dash-atmos__blob dash-atmos__blob--2"></span>
        <span class="dash-atmos__blob dash-atmos__blob--3"></span>
    </div>

    <header class="adm-page-head">
        <div class="adm-page-head__text">
            <span class="adm-kicker">{{ $sapaan }}, {{ $adminName }}</span>
            <h1>Ringkasan operasional</h1>
            <p class="adm-page-sub">{{ $tanggal }} · WIB<span class="dash-sub__extra"> — pantau unit sewa dan tugas yang menunggu tindakan.</span></p>
        </div>
        <div class="adm-actions">
            <a class="adm-btn adm-btn--ghost adm-btn--sm" href="{{ route('admin.rental.cashbook.index') }}">
                @include('layouts.component._icon', ['name' => 'receipt', 'size' => 16])
                Buku kas
            </a>
            {{-- Label tombol menyebut tindakan, bukan keadaan: "1 unit menunggu"
                 membuat admin menebak apa yang terjadi setelah ditekan. Angkanya
                 tetap ada supaya besarnya pekerjaan terbaca sekilas. --}}
            <a class="adm-btn adm-btn--primary" href="{{ route('admin.rental.orders', ['status' => 'pending']) }}">
                <span class="adm-dot" aria-hidden="true"></span>
                {{ $rentalPending > 0 ? 'Tangani '.$rentalPending.' unit' : 'Cek antrean pesanan' }}
            </a>
        </div>
    </header>

    {{-- Pita peringatan penjadwal: satu-satunya gejala yang muncul bila tugas
         otomatis berhenti. Tanpa ini, data terlihat normal padahal tertinggal. --}}
    @if(! $denyut['berjalan'])
        <div class="adm-note adm-note--warn dash-denyut-warn" role="status" data-adm-reveal="note">
            <span class="adm-note__title">{{ $judulPita }}</span>
            @if($denyut['utama'])
                @if($denyut['utama']['state'] === 'never')
                    <strong>{{ $denyut['utama']['label'] }}</strong> belum pernah tercatat berjalan, padahal dijadwalkan
                    {{ $denyut['utama']['jadwal'] }}.
                @elseif($denyut['utama']['state'] === 'error')
                    <strong>{{ $denyut['utama']['label'] }}</strong> gagal saat terakhir dijalankan:
                    {{ $denyut['utama']['error'] }}.
                @else
                    <strong>{{ $denyut['utama']['label'] }}</strong> terakhir {{ $denyut['utama']['umur_teks'] }},
                    padahal dijadwalkan {{ $denyut['utama']['jadwal'] }}.
                @endif
            @endif
            @if($denyut['semua_bermasalah'])
                Semua tugas diam, jadi kemungkinan besar perintah penjadwalnya sendiri yang tidak berjalan.
                Selama mati, pembatalan konfirmasi, tenggat pelunasan, pengingat, dan penutupan unit tidak berjalan —
                data terlihat normal padahal sudah tertinggal.
            @else
                Tugas lain tetap berjalan, jadi yang perlu diperiksa hanya baris yang bertanda di kartu
                <strong>Tugas otomatis</strong>. Selama tugas ini diam, bagian alurnya tertinggal tanpa gejala di layar.
            @endif
            Buka terminal lalu jalankan <code>php artisan schedule:work</code>.
            <a href="{{ route('admin.help') }}#penjadwal">Panduan penjadwal</a>.
        </div>
    @endif

    {{-- Petak metrik: empat angka yang paling sering dicari saat panel dibuka.
         Uang masuk, uang keluar, selisihnya, dan seberapa penuh stok hari ini —
         semuanya berkait ke halaman yang memuat rinciannya. --}}
    <section class="dash-kpis" aria-label="Metrik hari ini">
        <a class="dash-kpi dash-kpi--in" data-adm-reveal="kpi" href="{{ route('admin.rental.cashbook.index') }}">
            <span class="dash-kpi__top">
                <span class="dash-kpi__label">Uang hari ini</span>
                <span class="dash-spark" aria-hidden="true">
                    <svg viewBox="0 0 120 40" preserveAspectRatio="none" focusable="false">
                        <polygon class="dash-spark__area" points="{{ $sparkMasuk['area'] }}"></polygon>
                        <polyline class="dash-spark__line" style="--spark-len:{{ $sparkMasuk['len'] }}" points="{{ $sparkMasuk['line'] }}"></polyline>
                    </svg>
                </span>
            </span>
            <p class="dash-kpi__value"><small>Rp</small> <span data-adm-nilai="{{ (int) $pemasukanHari }}">{{ number_format((int) $pemasukanHari, 0, ',', '.') }}</span></p>
            <p class="dash-kpi__note">
                @if($arusKemarin > 0)
                    {{ $selisihKemarin >= 0 ? '▲' : '▼' }} Rp {{ number_format(abs($selisihKemarin), 0, ',', '.') }}
                    {{ $selisihKemarin >= 0 ? 'di atas' : 'di bawah' }} kemarin
                @else
                    Belum ada pemasukan kemarin
                @endif
            </p>
        </a>

        <a class="dash-kpi dash-kpi--out" data-adm-reveal="kpi" href="{{ route('admin.rental.cashbook.index') }}">
            <span class="dash-kpi__top">
                <span class="dash-kpi__label">Pengeluaran</span>
                <span class="dash-spark" aria-hidden="true">
                    <svg viewBox="0 0 120 40" preserveAspectRatio="none" focusable="false">
                        <polygon class="dash-spark__area" points="{{ $sparkKeluar['area'] }}"></polygon>
                        <polyline class="dash-spark__line" style="--spark-len:{{ $sparkKeluar['len'] }}" points="{{ $sparkKeluar['line'] }}"></polyline>
                    </svg>
                </span>
            </span>
            <p class="dash-kpi__value"><small>Rp</small> <span data-adm-nilai="{{ (int) $pengeluaranHari }}">{{ number_format((int) $pengeluaranHari, 0, ',', '.') }}</span></p>
            <p class="dash-kpi__note">
                @if($porsiKeluar === null)
                    Belum ada uang masuk hari ini
                @else
                    {{ $porsiKeluar }}% dari uang masuk hari ini
                @endif
            </p>
        </a>

        <a class="dash-kpi dash-kpi--net {{ $netHari < 0 ? 'is-minus' : '' }}" data-adm-reveal="kpi" href="{{ route('admin.rental.cashbook.index') }}">
            <span class="dash-kpi__top">
                <span class="dash-kpi__label">Selisih hari ini</span>
                <span class="dash-spark" aria-hidden="true">
                    <svg viewBox="0 0 120 40" preserveAspectRatio="none" focusable="false">
                        <polygon class="dash-spark__area" points="{{ $sparkNet['area'] }}"></polygon>
                        <polyline class="dash-spark__line" style="--spark-len:{{ $sparkNet['len'] }}" points="{{ $sparkNet['line'] }}"></polyline>
                    </svg>
                </span>
            </span>
            <p class="dash-kpi__value">{{ $netHari < 0 ? '−' : '' }}<small>Rp</small> {{ number_format(abs($netHari), 0, ',', '.') }}</p>
            <p class="dash-kpi__note">
                Bulan ini net <b>{{ $netBulanTeks }}</b>{{ $marjinBulan !== null ? ' · marjin '.$marjinBulan.'%' : '' }}
            </p>
        </a>

        {{-- Jam pemakaian: persen tanpa konteks tidak berarti, jadi selalu
             disertai "X dari Y papan" dan tautan ke daftar papan yang keluar. --}}
        <a class="dash-kpi dash-kpi--stock" data-adm-reveal="kpi" href="{{ route('admin.rental.orders', ['status' => 'confirmed']) }}">
            <span class="dash-kpi__top">
                <span class="dash-kpi__label">Papan keluar</span>
                <span class="adm-chip">{{ $papanKeluar }} dari {{ $stokTotal }}</span>
            </span>
            <div class="dash-kpi__stock">
                <div class="adm-gauge" style="--arc:{{ $pemakaianPersen }}">
                    <svg class="adm-gauge__svg" viewBox="0 0 200 116" role="img"
                         aria-label="Pemakaian stok hari ini {{ $pemakaianPersen }} persen: {{ $papanKeluar }} dari {{ $stokTotal }} papan">
                        <path class="adm-gauge__track" d="M16 104 A84 84 0 0 1 184 104"></path>
                        <path class="adm-gauge__value" d="M16 104 A84 84 0 0 1 184 104"></path>
                    </svg>
                </div>
                <div>
                    <p class="dash-kpi__value"><span data-adm-persen="{{ $pemakaianPersen }}">{{ $pemakaianPersen }}</span>%</p>
                    <p class="dash-kpi__note">
                        @if($stokTotal > 0)
                            {{ max(0, $stokTotal - $papanKeluar) }} masih di tempat · {{ $rentalActive }} unit aktif
                        @else
                            Belum ada papan aktif
                        @endif
                    </p>
                </div>
            </div>
        </a>
    </section>

    <div class="dash-grid dash-grid--main dash-stack">
        {{-- Arus kas: 30 hari dikirim sekali sebagai atribut data, lalu pulau
             React menambahkan sakelar 7/14/30 dan sorotan per hari. Batang
             cadangan dirender server, jadi tetap terbaca tanpa JavaScript. --}}
        <section class="adm-card dash-chart-card" data-adm-reveal="arus" aria-labelledby="adm-arus-title">
            <div class="adm-card__head">
                <h2 id="adm-arus-title">Arus kas</h2>
                <span class="adm-legend">
                    <span class="adm-legend__dot adm-legend__dot--in" aria-hidden="true"></span>Masuk
                    <span class="adm-legend__dot adm-legend__dot--out" aria-hidden="true"></span>Keluar
                </span>
            </div>

            <div class="adm-chart" data-adm-chart data-adm-days='@json($arusBulanan)'>
                <div class="adm-bars" role="img"
                     aria-label="Grafik batang arus kas tujuh hari. Masuk Rp {{ number_format((int) $arusMasukTujuhHari, 0, ',', '.') }}, keluar Rp {{ number_format((int) $arusKeluarTujuhHari, 0, ',', '.') }}.">
                    @foreach($arusHarian as $i => $hari)
                        <div class="adm-bars__day">
                            <div class="adm-bars__pair">
                                <span class="adm-bars__fill adm-bars__fill--in"
                                      style="height:{{ $hari['masuk'] > 0 ? max(3, (int) round($hari['masuk'] / $arusPuncak * 100)) : 0 }}%;--i:{{ $i }}"></span>
                                <span class="adm-bars__fill adm-bars__fill--out"
                                      style="height:{{ $hari['keluar'] > 0 ? max(3, (int) round($hari['keluar'] / $arusPuncak * 100)) : 0 }}%;--i:{{ $i }}"></span>
                            </div>
                            <span class="adm-bars__label">{{ $hari['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="dash-figure">
                <div class="dash-figure__item">
                    <span class="dash-figure__label">Masuk 30 hari</span>
                    <span class="dash-figure__value">Rp {{ number_format($masuk30, 0, ',', '.') }}</span>
                </div>
                <div class="dash-figure__item">
                    <span class="dash-figure__label">Keluar 30 hari</span>
                    <span class="dash-figure__value">Rp {{ number_format($keluar30, 0, ',', '.') }}</span>
                </div>
                <div class="dash-figure__item">
                    <span class="dash-figure__label">Selisih 30 hari</span>
                    <span class="dash-figure__value">{{ $net30 < 0 ? '−' : '' }}Rp {{ number_format(abs($net30), 0, ',', '.') }}</span>
                </div>
                <div class="dash-figure__item">
                    <span class="dash-figure__label">Rata-rata masuk</span>
                    <span class="dash-figure__value">Rp {{ number_format($rataMasuk, 0, ',', '.') }}/hari</span>
                </div>
            </div>

            <details class="adm-mt-3">
                <summary class="bk-disclosure">Lihat angka tiap hari</summary>
                <table class="adm-table adm-mt-2">
                    <caption class="bk-sr-only">Arus kas masuk dan keluar per hari selama tujuh hari terakhir</caption>
                    <thead>
                        <tr><th scope="col">Tanggal</th><th scope="col">Masuk</th><th scope="col">Keluar</th></tr>
                    </thead>
                    <tbody>
                        @foreach($arusHarian as $hari)
                            <tr>
                                <td>{{ $hari['tanggal'] }}</td>
                                <td class="adm-table__num">Rp {{ number_format($hari['masuk'], 0, ',', '.') }}</td>
                                <td class="adm-table__num">Rp {{ number_format($hari['keluar'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </details>

            {{-- Satu kalimat, satu rentang. Dulu baris ini menyebut dua-duanya
                 sekaligus: total tujuh hari (yang sudah terbaca di grafik dan
                 di label aksesibilitasnya) lalu "hari terbaik" yang dihitung
                 dari 30 hari — dua rentang berbeda dalam satu kalimat. --}}
            @if($hariTerbaik && $hariTerbaik['masuk'] > 0)
                <p class="adm-help adm-flat">
                    Hari terbaik 30 hari: {{ $hariTerbaik['tanggal'] }} · Rp {{ number_format($hariTerbaik['masuk'], 0, ',', '.') }}
                </p>
            @endif
        </section>

        {{-- Antrean tugas menempel saat digulir: tugas berikutnya selalu terjangkau
             tanpa kembali ke atas. Di bawahnya ada bilah komposisi (visual) dan
             chip per jenis tugas; chip itulah yang menyaring daftar. --}}
        <section class="adm-card adm-attention dash-queue-card" data-adm-reveal="attention"
                 aria-labelledby="adm-attention-title" data-dash-queue>
            <div class="adm-card__head">
                <h2 id="adm-attention-title">Perlu tindakanmu</h2>
                {{-- Dua angka berbeda maksud: satu unit bisa masuk dua antrean
                     (menunggu konfirmasi + perlu ongkos), jadi "7 tugas" dan
                     "5 unit" sama-sama benar. Keduanya dari `AdminQueues`. --}}
                <span class="adm-chip">{{ $attentionTotal }} tugas · {{ $ringkasanAntrean['units'] }} unit</span>
            </div>

            @if($attention === [])
                {{-- Keadaan "semua beres" tetap punya jalan keluar: kartu yang
                     hanya berisi kalimat terima kasih membuat admin berhenti di
                     situ, padahal ia mungkin ingin memeriksa pesanan lain. --}}
                <p class="adm-help adm-flat">Tidak ada yang menunggu tindakan. Semua pesanan sudah ditangani.</p>
                <p class="adm-mt-2">
                    <a class="adm-btn adm-btn--ghost adm-btn--sm" href="{{ route('admin.rental.orders') }}">Lihat semua pesanan</a>
                </p>
            @else
                <ol class="dash-queue">
                    @foreach($attention as $i => $tugas)
                        <li class="dash-queue__item" data-dash-row="{{ $i }}">
                            <a class="dash-queue__link" href="{{ route($tugas['route'], ['status' => $tugas['status']]) }}">
                                <span class="dash-queue__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => $tugas['icon'], 'size' => 20])</span>
                                {{-- Angka dan kalimat dibungkus satu baris. Tanpa
                                     pembungkus, `display: grid` pada induknya memecah
                                     teks inline jadi dua baris: angka "1" sendirian di
                                     atas, kalimatnya di bawah — angka tampak seperti
                                     label yang menggantung. --}}
                                <span class="adm-attention__text dash-queue__text">
                                    <span class="adm-attention__line"><strong>{{ $tugas['count'] }}</strong> {{ $tugas['text'] }}</span>
                                    @if($tugas['note'])
                                        <small>{{ $tugas['note'] }}</small>
                                    @endif
                                </span>
                                <span class="dash-queue__go" aria-hidden="true">@include('layouts.component._icon', ['name' => 'next', 'size' => 16])</span>
                            </a>
                        </li>
                    @endforeach
                </ol>

                <div class="dash-mix" data-dash-mix>
                    {{-- Bilah komposisi: panjang tiap bagian sebanding jumlah tugas.
                         Murni visual (aria-hidden) — yang bisa ditekan adalah chip
                         di bawahnya, supaya sasaran sentuh tetap besar. --}}
                    <div class="dash-mix__bar" aria-hidden="true">
                        @foreach($attention as $i => $tugas)
                            <span class="dash-mix__seg" data-dash-part="{{ $i }}" style="flex:{{ $tugas['count'] }} 1 0"></span>
                        @endforeach
                    </div>
                    <div class="dash-mix__legend" role="group" aria-label="Saring antrean per jenis tugas">
                        @foreach($attention as $i => $tugas)
                            <button type="button" class="dash-mix__chip" data-dash-chip="{{ $i }}"
                                    aria-pressed="false"
                                    aria-label="Saring antrean: {{ $tugas['count'] }} {{ $tugas['text'] }}"
                                    title="Saring: {{ $tugas['count'] }} {{ $tugas['text'] }}">
                                <span class="dash-mix__dot" aria-hidden="true"></span>
                                {{ $tugas['short'] }} <b>{{ $tugas['count'] }}</b>
                            </button>
                        @endforeach
                    </div>
                    <p class="bk-sr-only" role="status" data-dash-status></p>
                    <p class="adm-help adm-flat dash-mix__hint">Tekan nama antrean untuk menyaring daftar.</p>
                </div>
            @endif

            @if($adaBatalPenjual)
                <p class="adm-help adm-inline-note adm-inline-note--top">Pembatalan karena penjual mencakup seluruh riwayat, termasuk yang sudah ditindaklanjuti.</p>
            @endif
        </section>
    </div>

    <div class="adm-grid adm-grid--2 dash-stack">
        <section class="adm-card dash-today-card" aria-labelledby="adm-today-title" data-adm-reveal="today">
            <div class="adm-card__head">
                <h2 id="adm-today-title">Hari ini</h2>
                <span class="adm-chip">{{ $hariIniLabel }}</span>
            </div>
            <div class="adm-today dash-today">
                <a class="adm-today__cell dash-today__cell" href="{{ route('admin.rental.schedule.daily-sheet', ['date' => $hariIni->toDateString()]) }}">
                    <span class="adm-today__num dash-today__num">{{ $hariIniTerima }}</span>
                    <span class="adm-today__label dash-today__label">papan diserahkan</span>
                    <span class="adm-today__meta dash-today__meta">Buka lembar serah terima hari ini</span>
                </a>
                {{-- Pengembalian menuju jadwal dengan kegiatan "pengembalian" aktif:
                     lembar harian hanya memuat serah terima, jadi tautan lama membawa
                     admin ke halaman yang tidak memuat angka di atasnya. --}}
                <a class="adm-today__cell dash-today__cell" href="{{ route('admin.rental.schedule', ['month' => $hariIni->format('Y-m'), 'activity' => 'returning']) }}{{ $hariIniKembali > 0 ? '#hari-ini' : '' }}">
                    <span class="adm-today__num dash-today__num">{{ $hariIniKembali }}</span>
                    <span class="adm-today__label dash-today__label">papan dikembalikan</span>
                    <span class="adm-today__meta dash-today__meta">Periksa kondisi papan yang kembali</span>
                </a>
                <a class="adm-today__cell dash-today__cell" href="{{ route('admin.rental.schedule', ['month' => $hariIni->format('Y-m'), 'activity' => 'event']) }}{{ $hariIniAcara > 0 ? '#hari-ini' : '' }}">
                    <span class="adm-today__num dash-today__num">{{ $hariIniAcara }}</span>
                    <span class="adm-today__label dash-today__label">papan dipakai acara</span>
                    <span class="adm-today__meta dash-today__meta">Pastikan papan sudah di tangan pelanggan</span>
                </a>
            </div>
            <p class="adm-help adm-flat dash-today__foot">
                @if($hariIniAntrean > 0)
                    <a href="{{ route('admin.rental.orders', ['status' => 'today']) }}">Antrean hari ini</a>
                    · {{ $hariIniAntrean }} pekerjaan yang bisa ditandai sekarang.
                @endif
                <a href="{{ route('admin.rental.schedule') }}">Buka jadwal sewa</a> untuk melihat seluruh tanggal.
            </p>
        </section>

        <section class="adm-card dash-waiting-card" data-adm-reveal="waiting" aria-labelledby="adm-waiting-title">
            <div class="adm-card__head">
                <h2 id="adm-waiting-title">Menunggu pelanggan</h2>
                <span class="adm-chip">Bukan tugas admin</span>
            </div>
            @php
                /* Baris berangka nol tidak ditampilkan. Dulu tiga baris "0 unit"
                   tampil setiap kali tidak ada yang menunggu pelanggan: kartu
                   penuh angka nol membuat mata memindai tiga baris untuk
                   menyimpulkan "tidak ada apa-apa". */
                $menungguPelanggan = array_values(array_filter([
                    [
                        'status' => 'design_pending', 'icon' => 'archive', 'count' => $rentalWaitingDesign,
                        'text' => 'unit menunggu persetujuan desain',
                        'note' => $rentalWaitingDesignSince ? '· menunggu sejak '.$rentalWaitingDesignSince->format('d/m H:i').' WIB' : '',
                    ],
                    [
                        'status' => 'transport_approval', 'icon' => 'location', 'count' => $rentalWaitingTransport,
                        'text' => 'unit menunggu persetujuan ongkos',
                        'note' => $rentalWaitingTransportSince ? '· penawaran tertua '.$rentalWaitingTransportSince->format('d/m H:i').' WIB' : '',
                    ],
                    [
                        'status' => 'grace', 'icon' => 'time', 'count' => $rentalWaitingGrace,
                        'text' => 'unit dalam toleransi pembayaran',
                        'note' => $rentalWaitingGraceNearest
                            ? '· batas terdekat '.$rentalWaitingGraceNearest->copy()->timezone('Asia/Jakarta')->format('d/m H:i').' WIB'
                            : '· sampai H+1 pukul 12.00 WIB',
                    ],
                ], fn (array $baris) => $baris['count'] > 0));
            @endphp
            @forelse($menungguPelanggan as $baris)
                <a class="dash-queue__link dash-queue__link--quiet" href="{{ route('admin.rental.orders', ['status' => $baris['status']]) }}">
                    <span class="dash-queue__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => $baris['icon'], 'size' => 20])</span>
                    <span class="dash-queue__text"><span><strong>{{ $baris['count'] }}</strong> {{ $baris['text'] }}{{ $baris['note'] ? ' '.$baris['note'] : '' }}</span></span>
                </a>
            @empty
                <p class="adm-meta adm-flat">Tidak ada unit yang menunggu persetujuan pelanggan saat ini.</p>
            @endforelse
            @php
                /* Antrean toleransi pembayaran paling sensitif waktu: batasnya
                   H+1 pukul 12.00 WIB. Baris berangka nol tetap tidak dipajang,
                   tetapi statusnya disebut satu kalimat supaya admin tahu antrean
                   ini kosong — bukan lupa diperiksa. Kalimat ini dilewati bila
                   kartu sudah memakai kalimat kosong di atas. */
            @endphp
            @if((int) $rentalWaitingGrace === 0 && $menungguPelanggan !== [])
                <p class="dash-queue__idle">Tidak ada unit dalam toleransi pembayaran saat ini.</p>
            @endif
        </section>
    </div>

    <div class="adm-grid adm-grid--2 dash-stack">
        <section class="adm-card dash-orders-card" data-adm-reveal="recent" aria-labelledby="adm-recent-title">
            <div class="adm-card__head">
                <h2 id="adm-recent-title">Pesanan sewa terbaru</h2>
                <a class="adm-btn adm-btn--ghost adm-btn--sm" href="{{ route('admin.rental.orders') }}">Semua pesanan</a>
            </div>
            <div class="dash-orders">
                @forelse($recentRentalOrders as $order)
                    @php $refPenuh = (string) $order->reference; @endphp
                    <a class="dash-order" href="{{ route('admin.rental.orders', ['q' => $refPenuh]) }}">
                        <span class="adm-min0">
                            <span class="dash-order__name">{{ $order->customer?->name ?? 'Pelanggan tidak tersedia' }}</span>
                            <span class="dash-order__meta">
                                {{ $order->units_count }} unit
                                {{-- Nomor pesanan adalah penanda, bukan petunjuk: warnanya
                                     --adm-ink-2 (bukan --adm-ink-3 yang lebih samar), dan
                                     nomor sepanjang UUID dipotong — 36 karakter tak terbaca
                                     sekilas dan mendorong kartu jadi tiga baris. Nomor penuh
                                     tetap ada di atribut title. --}}
                                <span class="adm-ref adm-block" title="{{ $refPenuh }}">{{ \Illuminate\Support\Str::limit($refPenuh, 16, '…') }}</span>
                            </span>
                        </span>
                        <span class="dash-order__when">{{ $order->created_at?->timezone('Asia/Jakarta')->diffForHumans() ?? '—' }}</span>
                    </a>
                @empty
                    <div class="adm-empty adm-pad-y">
                        <p class="adm-empty__title">Belum ada pesanan sewa</p>
                        <p class="adm-help adm-flat">Pesanan baru akan muncul di sini.</p>
                    </div>
                @endforelse
            </div>
        </section>

        <div class="dash-side">
            {{-- Tugas otomatis: bukti bahwa penjadwal hidup. Umur denyut adalah
                 satu-satunya tanda yang muncul sebelum datanya salah. --}}
            <section class="adm-card dash-denyut-card" aria-labelledby="adm-denyut-title" data-adm-reveal="denyut">
                <div class="adm-card__head">
                    <h2 id="adm-denyut-title">Tugas otomatis</h2>
                    <span class="adm-chip">{{ $denyut['sehat'] }}/{{ $denyut['total'] }} berjalan</span>
                </div>
                <p class="adm-help">
                    Berjalan hanya bila penjadwal hidup. Angka kanan = kapan tugas itu terakhir benar-benar selesai.
                </p>
                <ul class="dash-denyut">
                    @foreach($denyutStatus as $baris)
                        <li class="dash-denyut__row" data-state="{{ $baris['state'] }}">
                            <span class="dash-denyut__dot" aria-hidden="true"></span>
                            <span class="dash-denyut__text">
                                <strong>{{ $baris['label'] }}</strong>
                                <small>{{ $baris['jadwal'] }} · {{ $baris['detail'] }}</small>
                                @if($baris['error'])
                                    <small class="dash-denyut__error">Galat terakhir: {{ $baris['error'] }}</small>
                                @endif
                                <span class="bk-sr-only">Keadaan: {{ $labelDenyut[$baris['state']] ?? $baris['state'] }}.</span>
                            </span>
                            <span class="dash-denyut__age">{{ $baris['umur_teks'] }}</span>
                        </li>
                    @endforeach
                </ul>
                @if(! $denyut['berjalan'])
                    <p class="adm-help adm-flat dash-denyut__foot">
                        Jalankan <code>php artisan schedule:work</code> di terminal, atau pasang cron.
                        <a href="{{ route('admin.help') }}#penjadwal">Cara memasang</a>.
                    </p>
                @endif
            </section>

            <section class="adm-card" aria-labelledby="adm-jump-title" data-adm-reveal="jump">
                <div class="adm-card__head">
                    <h2 id="adm-jump-title">Pintasan</h2>
                    <span class="adm-chip">Halaman tersering</span>
                </div>
                <div class="dash-jumps">
                    <a class="dash-jump" href="{{ route('admin.rental.cashbook.index') }}">
                        <span class="dash-jump__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'finance', 'size' => 20])</span>
                        <span><strong>Buku kas</strong><small>Catat masuk &amp; keluar</small></span>
                    </a>
                    <a class="dash-jump" href="{{ route('admin.rental.schedule') }}">
                        <span class="dash-jump__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'date', 'size' => 20])</span>
                        <span><strong>Jadwal sewa</strong><small>Serah terima &amp; acara</small></span>
                    </a>
                    <a class="dash-jump" href="{{ route('admin.rental.vouchers.index') }}">
                        <span class="dash-jump__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'discount', 'size' => 20])</span>
                        <span><strong>Voucher</strong><small>{{ $voucherAktif }} aktif</small></span>
                    </a>
                    <a class="dash-jump" href="{{ route('admin.notifications') }}">
                        <span class="dash-jump__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'notifications', 'size' => 20])</span>
                        <span><strong>Notifikasi</strong><small>{{ $adminUnread }} belum dibaca</small></span>
                    </a>
                </div>
            </section>

            {{-- Penutup halaman. Dasbor adalah halaman terakhir yang dibaca
                 admin sebelum menutup panel, jadi baris terakhirnya memberi dua
                 hal: status sistem yang jujur dan satu jalan keluar bila ada
                 yang belum jelas (panduan admin). --}}
            <div class="adm-note adm-note--warn adm-flat">
                {{-- Pengingat mode uji mengikuti `config('app.pilot_mode')`.
                     Di toko yang sudah berjalan, catatan ini hilang dengan
                     sendirinya (PILOT_MODE=false) tanpa perlu mengubah view. --}}
                @if(config('app.pilot_mode'))
                <span class="adm-note__title">Mode pengujian</span>
                Sistem masih dalam pengujian dan belum untuk transaksi nyata. Ringkasan buku kas dapat mencakup data lama.
                @endif
                <span class="adm-note__foot">
                    <a href="{{ route('admin.help') }}">Buka panduan admin</a> — langkah harian dan jawaban operasional.
                </span>
            </div>
        </div>
    </div>

    {{-- HUD pantau: ringkasan yang menempel di bawah topbar begitu petak metrik
         lewat, lalu dilepas lagi di dasar dasbor. Angkanya salinan dari kartu
         di atas, jadi seluruh HUD disembunyikan dari pembaca layar (aria-hidden)
         dan tautannya keluar dari urutan Tab. Tanpa JavaScript, HUD tidak
         pernah tampil: `data-siap` baru dipasang oleh adm-dashboard.js.
         Posisinya di akhir DOM karena `position: fixed` — urutan baca tidak
         berubah, dan angka pengembalian tetap muncul setelah tautan lembar
         serah terima seperti yang dikunci AdminDashboardLinksTest. --}}
    <div class="dash-hud" data-dash-hud aria-hidden="true">
        <div class="dash-hud__list" data-lenis-prevent>
            <span class="dash-hud__item"><span class="dash-hud__label">Masuk</span><strong>Rp {{ number_format((int) $pemasukanHari, 0, ',', '.') }}</strong></span>
            <span class="dash-hud__item"><span class="dash-hud__label">Keluar</span><strong>Rp {{ number_format((int) $pengeluaranHari, 0, ',', '.') }}</strong></span>
            <span class="dash-hud__item"><span class="dash-hud__label">Tugas</span><strong>{{ $attentionTotal }}</strong></span>
            <span class="dash-hud__item"><span class="dash-hud__label">Serah</span><strong>{{ $hariIniTerima }}</strong></span>
            <span class="dash-hud__item"><span class="dash-hud__label">Kembali</span><strong>{{ $hariIniKembali }}</strong></span>
        </div>
        <a class="dash-hud__cta" href="{{ route('admin.rental.orders', ['status' => 'pending']) }}" tabindex="-1">
            @include('layouts.component._icon', ['name' => 'tasks', 'size' => 16])
            Buka tugas
        </a>
    </div>

</div>
@endsection

@push('scripts')
    @php
        // Pustaka gerak khusus dasbor, semuanya dari server sendiri (tanpa CDN).
        // Urutan wajib: React → ReactDOM → htm → skrip dasbor.
        $asetDasbor = function (string $path) {
            $penuh = public_path($path);
            return asset($path).(file_exists($penuh) ? '?v='.filemtime($penuh) : '');
        };
    @endphp
    <script src="{{ $asetDasbor('vendor/react/react.production.min.js') }}" defer></script>
    <script src="{{ $asetDasbor('vendor/react/react-dom.production.min.js') }}" defer></script>
    <script src="{{ $asetDasbor('vendor/htm/htm.umd.js') }}" defer></script>
    {{-- SplitText hanya dipakai judul dasbor, jadi dimuat di sini — bukan di
         partial bersama yang dipakai setiap halaman. --}}
    <script src="{{ $asetDasbor('vendor/gsap/SplitText.min.js') }}" defer></script>
    <script src="{{ $asetDasbor('js/adm-dashboard.js') }}" defer></script>
@endpush
