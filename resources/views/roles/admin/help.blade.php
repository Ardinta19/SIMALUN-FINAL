@extends('layouts.admin')
@section('back', route('dashboard.admin'))
@section('title', 'Panduan admin')
@section('crumbs')<strong>Panduan admin</strong>@endsection
@section('content')
{{-- Halaman ini dulu memakai tata letak bantuan pelanggan: kepala halaman
     berbeda, nomor daftar bertumpuk, dan tema gelap tidak ikut. Sekarang ikut
     shell admin yang sama dengan halaman lain. --}}
@php
    $langkah = [
        ['id' => 'langkah-katalog', 'judul' => 'Rapikan katalog', 'teks' =>
            'Kelola papan, kategori, stok dan paket di %katalog%. Atur tarif universitas jika tersedia.'],
        ['id' => 'langkah-konfirmasi', 'judul' => 'Konfirmasi unit', 'teks' =>
            'Periksa %pending%. Tanggal sudah ditahan sejak pesanan dikirim, jadi konfirmasi hanya mengunci unit untuk dikerjakan. Pastikan kesiapan sebelum menyetujui jadwal dekat.'],
        ['id' => 'langkah-desain', 'judul' => 'Ongkos dan desain', 'teks' =>
            'Jika ada pengantaran atau penjemputan, periksa ongkos dan tunggu persetujuan pelanggan. Unggah pratinjau untuk setiap unit dan tunggu persetujuan sebelum memulai pengerjaan.'],
        ['id' => 'langkah-bayar', 'judul' => 'Verifikasi pembayaran', 'teks' =>
            'Periksa bukti pembayaran per unit. Verifikasi hanya setelah memastikan dana diterima; pelunasan terverifikasi diperlukan sebelum serah terima.'],
        ['id' => 'langkah-serah', 'judul' => 'Catat serah terima', 'teks' =>
            'Perbarui perkembangan tiap unit dan gunakan %jadwal% sebagai rencana serah terima, bukan bukti bahwa serah terima sudah terjadi.'],
    ];

    $tautan = [
        '%katalog%' => '<a href="'.route('admin.catalog.index').'">kelola katalog</a>',
        '%pending%' => '<a href="'.route('admin.rental.orders', ['status' => 'pending']).'">unit menunggu konfirmasi</a>',
        '%jadwal%' => '<a href="'.route('admin.rental.schedule').'">jadwal</a>',
    ];

    $tanya = [
        ['id' => 'tanya-qris', 'judul' => 'Bagaimana mengatur QRIS dan WhatsApp?',
            'isi' => 'Gunakan %pengaturan%. Pastikan QRIS dan nomor tujuan benar. Sistem tidak memeriksa transfer secara otomatis; jangan masukkan PIN atau kata sandi.'],
        ['id' => 'tanya-pemasukan', 'judul' => 'Kapan pemasukan dicatat?',
            'isi' => 'Pembayaran sewa masuk ke %kas% saat admin memverifikasi bukti. Jangan mencatat pembayaran yang sama lagi sebagai pemasukan manual. Koreksi nominal dilakukan melalui pembayaran terkait.'],
        ['id' => 'tanya-kembali', 'judul' => 'Bagaimana mencatat pengembalian?',
            'isi' => 'Kembalikan dana terlebih dahulu, lalu catat pengembalian pada pembayaran terverifikasi yang terkait. Form pengembalian hanya mencatat; sistem tidak mengirim dana.'],
        ['id' => 'tanya-tinjau', 'judul' => 'Apa yang dilakukan jika ada peninjauan manual?',
            'isi' => 'Periksa ongkos, jadwal dan bukti. Jika ada bukti yang perlu diperbaiki, berikan alasan. Lepaskan peninjauan setelah penanganan selesai dengan memahami bahwa penjadwal akan memeriksa kembali tenggat.'],
    ];

    $tautanTanya = [
        '%pengaturan%' => '<a href="'.route('admin.rental.payment-settings.edit').'">pengaturan pembayaran</a>',
        '%kas%' => '<a href="'.route('admin.rental.cashbook.index').'">buku kas</a>',
    ];

    $ingat = [
        'Bukti yang masuk setelah tenggat pelunasan masih dapat diverifikasi sampai H+1 pukul 12.00 WIB; setelah itu DP hangus.',
        'Pelanggan yang tidak merespons desain sampai batasnya: pakai "Lanjutkan dengan catatan" di bagian pratinjau.',
        'Pembatalan akibat kesalahan penjual dan pengembalian dana diperiksa manual.',
        'Hasil cetak dan jadwal hanya mencerminkan keadaan saat halaman dibuka.',
    ];

    $hubungkan = static function (string $teks, array $peta): string {
        return strtr($teks, $peta);
    };
@endphp

<div class="adm-page-head" data-adm-reveal="head">
    <div class="adm-page-head__text">
        <span class="adm-kicker">Panduan</span>
        <h1>Panduan admin</h1>
        <p class="adm-page-sub">Urutan pekerjaan harian penyewaan papan bunga, dari katalog sampai buku kas.</p>
    </div>
    <div class="adm-actions">
        <a class="adm-btn adm-btn--ghost adm-btn--sm" href="{{ route('admin.rental.cashbook.index') }}">
            @include('layouts.component._icon', ['name' => 'finance', 'size' => 16])
            Buku kas
        </a>
        <a class="adm-btn adm-btn--sm" href="{{ route('admin.rental.orders') }}">
            @include('layouts.component._icon', ['name' => 'orders', 'size' => 16])
            Buka pesanan
        </a>
    </div>
</div>

<div class="adm-guide" data-adm-guide>
    <div class="adm-guide__side">
        <div class="adm-guide__nav" aria-labelledby="panduan-isi">
            <h2 class="adm-guide__nav-title" id="panduan-isi">Isi panduan</h2>

            <div class="adm-guide__search">
                <label class="bk-sr-only" for="panduan-cari">Cari panduan</label>
                @include('layouts.component._icon', ['name' => 'search', 'size' => 16])
                <input type="search" id="panduan-cari" placeholder="Cari: pelunasan, QRIS…"
                       autocomplete="off" data-adm-guide-search>
            </div>

            <nav class="adm-guide__links" aria-label="Lompat ke bagian panduan">
                <a href="#panduan-urutan"><span>Urutan pekerjaan</span><span class="adm-guide__num">5</span></a>
                <a href="#panduan-keuangan"><span>Pembayaran dan buku kas</span><span class="adm-guide__num">4</span></a>
                <a href="#panduan-pengingat"><span>Pengingat operasional</span><span class="adm-guide__num">4</span></a>
                <a href="#penjadwal"><span>Penjadwal otomatis</span><span class="adm-guide__num">5</span></a>
            </nav>

            <p class="adm-guide__count" data-adm-guide-count aria-live="polite">13 butir panduan</p>
        </div>
    </div>

    <div class="adm-guide__body">
        @if(config('app.pilot_mode'))
        <div class="adm-note adm-note--warn" data-adm-reveal="note">
            <span class="adm-note__title">Mode pengujian</span>
            Masih dalam pengujian. Jangan gunakan sistem untuk transaksi nyata.
        </div>
        @endif

        <section class="adm-card adm-guide__section" id="panduan-urutan"
                 data-adm-guide-section data-adm-reveal="card" aria-labelledby="panduan-urutan-judul">
            <div class="adm-card__head">
                <h2 id="panduan-urutan-judul">Urutan pekerjaan</h2>
                <span class="adm-chip">5 langkah</span>
            </div>
            <ol class="adm-steps">
                @foreach($langkah as $i => $butir)
                    <li class="adm-guide__item" data-adm-guide-item>
                        <span class="adm-steps__num" aria-hidden="true">{{ $i + 1 }}</span>
                        <div class="adm-steps__body">
                            <h3>{{ $butir['judul'] }}</h3>
                            <p>{!! $hubungkan($butir['teks'], $tautan) !!}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        <section class="adm-card adm-guide__section" id="panduan-keuangan"
                 data-adm-guide-section data-adm-reveal="card" aria-labelledby="panduan-keuangan-judul">
            <div class="adm-card__head">
                <h2 id="panduan-keuangan-judul">Pembayaran dan buku kas</h2>
                <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm"
                        data-adm-guide-toggle-all aria-pressed="false">Buka semua jawaban</button>
            </div>

            @foreach($tanya as $t)
                <details class="adm-faq adm-guide__item" id="{{ $t['id'] }}" data-adm-guide-item>
                    <summary>{{ $t['judul'] }}</summary>
                    <p>{!! $hubungkan($t['isi'], $tautanTanya) !!}</p>
                </details>
            @endforeach
        </section>

        <section class="adm-card adm-guide__section" id="panduan-pengingat"
                 data-adm-guide-section data-adm-reveal="card" aria-labelledby="panduan-pengingat-judul">
            <div class="adm-card__head">
                <h2 id="panduan-pengingat-judul">Pengingat operasional</h2>
            </div>
            <p class="adm-copy">Penjadwal harus berjalan agar pembatalan otomatis, pengingat (<code>rental:remind</code>), dan tindak lanjut tenggat tidak berhenti.</p>

            <div class="adm-guide__cmd">
                <code id="perintah-remind">php artisan rental:remind</code>
                <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm adm-copy"
                        data-adm-copy="perintah-remind" hidden>Salin perintah</button>
            </div>

            <ul class="adm-list">
                @foreach($ingat as $kalimat)
                    <li class="adm-guide__item" data-adm-guide-item>{{ $kalimat }}</li>
                @endforeach
            </ul>

            {{-- Bagian ini muncul karena penjadwal yang mati tidak punya gejala:
                 konfirmasi tidak dibatalkan, pengingat tidak terkirim, dan semua
                 layar tampak normal. Dasbor menunjukkan umur denyut, halaman ini
                 menjelaskan apa yang harus dilakukan. --}}
            <h3 class="adm-guide__subhead" id="penjadwal">Penjadwal otomatis</h3>
            <p class="adm-copy">
                Lima tugas di bawah hanya berjalan bila penjadwal hidup. Dasbor menampilkan kapan tiap tugas terakhir
                benar-benar selesai; bila ada yang terlambat, pita peringatan muncul di puncak dasbor.
                Tidak ada layar lain yang berubah ketika penjadwal mati — datanya hanya diam-diam tertinggal.
            </p>

            <ol class="adm-list">
                <li>Buka PowerShell di folder proyek.</li>
                <li>
                    Jalankan <code>php artisan schedule:work</code>, lalu biarkan terminal itu terbuka selama toko beroperasi.
                </li>
                <li>
                    Kalau komputer sering dimatikan, pasang penjadwal Windows supaya perintah dijalankan tiap menit:
                    <span class="adm-guide__cmd"><code id="perintah-schtasks">schtasks /create /tn "Berkah Scheduler" /sc minute /mo 1 /tr "cmd /c cd /d "D:\Berkah kreatif\berkah-preview" &amp;&amp; php artisan schedule:run"</code></span>
                </li>
                <li>
                    Setelah menambah atau mengubah perintah, jalankan <code>php artisan schedule:list</code> untuk memastikan jadwalnya terbaca.
                </li>
            </ol>

            <div class="adm-guide__cmd">
                <code id="perintah-schedule">php artisan schedule:work</code>
                <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm adm-copy"
                        data-adm-copy="perintah-schedule" hidden>Salin perintah</button>
            </div>

            <table class="adm-table adm-mt-3">
                <caption class="adm-help">Tugas otomatis yang dipantau dasbor</caption>
                <thead>
                    <tr><th scope="col">Tugas</th><th scope="col">Jadwal</th><th scope="col">Kalau berhenti</th></tr>
                </thead>
                <tbody>
                    @foreach(\App\Support\ScheduleHeartbeat::tasks() as $kunci => $tugas)
                        <tr>
                            <td data-label="Tugas"><code>{{ $kunci }}</code></td>
                            <td data-label="Jadwal">{{ $tugas['jadwal'] }}</td>
                            <td data-label="Kalau berhenti">{{ $tugas['detail'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <div class="adm-empty adm-guide__empty" data-adm-guide-empty hidden>
            <span class="adm-empty__icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'search', 'size' => 20])</span>
            <p class="adm-empty__title">Tidak ada panduan yang cocok</p>
            <p>Coba kata lain, misalnya "pelunasan", "QRIS", atau "serah terima".</p>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
/* Panduan ini satu halaman panjang, jadi tiga hal dikerjakan skrip:
   1. menyaring butir saat pengguna mengetik (langkah, tanya jawab, pengingat),
   2. membuka/menutup semua jawaban sekaligus,
   3. menandai bagian yang sedang dibaca di daftar isi.
   Semua di sisi peramban: tidak ada data yang dikirim atau diubah. */
(function () {
    'use strict';

    var akar = document.querySelector('[data-adm-guide]');
    if (!akar) return;

    var cari = akar.querySelector('[data-adm-guide-search]');
    var hitung = akar.querySelector('[data-adm-guide-count]');
    var kosong = akar.querySelector('[data-adm-guide-empty]');
    var bagian = akar.querySelectorAll('[data-adm-guide-section]');
    var butir = akar.querySelectorAll('[data-adm-guide-item]');
    var total = butir.length;

    var rapikan = function (nilai) {
        return String(nilai || '').toLowerCase().replace(/\s+/g, ' ').trim();
    };

    var saring = function () {
        var kata = rapikan(cari ? cari.value : '');
        var tampil = 0;

        for (var i = 0; i < butir.length; i++) {
            var cocok = kata === '' || rapikan(butir[i].textContent).indexOf(kata) !== -1;
            butir[i].hidden = !cocok;
            if (cocok) tampil++;

            /* Jawaban yang cocok langsung dibuka supaya isinya terbaca tanpa
               satu klik lagi; saat pencarian dikosongkan semuanya kembali
               tertutup seperti semula. */
            if (butir[i].tagName === 'DETAILS' && kata !== '') {
                butir[i].open = cocok;
            } else if (butir[i].tagName === 'DETAILS' && kata === '') {
                butir[i].open = false;
            }
        }

        for (var s = 0; s < bagian.length; s++) {
            var isi = bagian[s].querySelectorAll('[data-adm-guide-item]');
            var ada = 0;
            for (var j = 0; j < isi.length; j++) {
                if (!isi[j].hidden) ada++;
            }
            bagian[s].hidden = ada === 0;
        }

        if (hitung) {
            hitung.textContent = kata === ''
                ? total + ' butir panduan'
                : tampil + ' dari ' + total + ' butir cocok';
            hitung.classList.toggle('is-filter', kata !== '');
        }

        if (kosong) kosong.hidden = !(tampil === 0 && kata !== '');
    };

    if (cari) {
        cari.addEventListener('input', saring);
        cari.addEventListener('search', saring);
        cari.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                cari.value = '';
                saring();
            }
        });
    }

    var semua = akar.querySelector('[data-adm-guide-toggle-all]');
    if (semua) {
        semua.addEventListener('click', function () {
            var buka = semua.getAttribute('aria-pressed') !== 'true';
            var daftar = akar.querySelectorAll('details.adm-faq');

            for (var d = 0; d < daftar.length; d++) daftar[d].open = buka;

            semua.setAttribute('aria-pressed', buka ? 'true' : 'false');
            semua.textContent = buka ? 'Tutup semua jawaban' : 'Buka semua jawaban';
        });
    }

    /* Penanda bagian aktif: hanya di layar lebar, karena di ponsel daftar isi
       tampil sebagai baris biasa di atas konten. */
    var tautan = akar.querySelectorAll('.adm-guide__links a');
    var target = [];
    for (var t = 0; t < tautan.length; t++) {
        var id = (tautan[t].getAttribute('href') || '').replace('#', '');
        var el = id ? document.getElementById(id) : null;
        if (el) target.push({ link: tautan[t], el: el });
    }

    if (target.length && 'IntersectionObserver' in window) {
        var penanda = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                for (var k = 0; k < target.length; k++) {
                    if (target[k].el !== entry.target) continue;
                    target[k].link.classList.toggle('is-active', entry.isIntersecting);
                }
            });
        }, { rootMargin: '-40% 0px -55% 0px', threshold: 0 });

        for (var n = 0; n < target.length; n++) penanda.observe(target[n].el);
    }

    saring();
})();
</script>
@endpush
