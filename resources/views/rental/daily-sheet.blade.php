<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<meta name="viewport" content="width=device-width, initial-scale=1">
{{-- Dokumen kertas: jangan pernah ikut tema gelap perangkat. --}}
<meta name="color-scheme" content="light">
@include('layouts.component._page_shell')
<title>Lembar serah terima · Berkah Kreatif</title>
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/icon-32.png') }}">
<style>
    :root { color-scheme: light; }
    * { box-sizing: border-box; }
    body {
        margin: 0;
        /* Padding vertikal mengikuti takik layar; 24px tetap jadi jarak minimum. */
        padding: 24px;
        padding-block: max(24px, env(safe-area-inset-top, 0px)) max(24px, env(safe-area-inset-bottom, 0px));
        background: #faf4f3;
        color: #301722;
        font-family: system-ui, sans-serif;
        line-height: 1.5;
    }
    .sheet {
        max-width: 850px; margin: auto;
        background: #fff; padding: 28px;
        border-radius: 16px;
        box-shadow: 0 10px 30px -22px rgba(84, 5, 31, .35);
    }
    .actions { display: flex; gap: 12px; flex-wrap: wrap; }
    /* Sasaran sentuh 44 px juga untuk halaman cetak: tombol ini ditekan di
       ponsel sebelum kertas keluar dari printer. */
    button, .action {
        display: inline-flex; align-items: center; justify-content: center;
        min-height: 44px; padding: 10px 16px;
        background: #85092d; color: #fff; border: 0; border-radius: 10px;
        font: inherit; font-weight: 700; text-decoration: none; cursor: pointer;
    }
    button:hover, .action:hover { background: #6f0726; }
    .sheet__head { margin-top: 22px; }
    h1 { font-size: 1.5rem; color: #85092d; margin: 0 0 4px; }
    .sheet__date { margin: 0; }
    .sheet__meta {
        margin: 2px 0 0;
        font-size: 1rem; color: #6d4a56;
        font-variant-numeric: tabular-nums;
    }
    h2 { font-size: 1.15rem; margin: 24px 0 4px; }
    p { margin: 0 0 8px; overflow-wrap: anywhere; }
    .notice {
        margin: 16px 0 0; padding: 12px;
        background: #fff3e8; border-radius: 10px;
    }
    /* Daftar bernomor: nomor dipakai saat menelepon unit ("nomor 3 belum
       datang"), jadi ditulis sebagai <ol> yang bisa dibacakan pembaca layar. */
    .units { list-style: none; margin: 8px 0 0; padding: 0; }
    .unit {
        border: 1px solid #e8d6dc; border-radius: 12px;
        padding: 16px; margin: 12px 0;
        break-inside: avoid;
    }
    .unit__head { display: flex; gap: 10px; align-items: baseline; margin: 0 0 8px; }
    .unit__no {
        flex: none;
        display: inline-grid; place-items: center;
        min-width: 28px; height: 28px; padding: 0 7px;
        border-radius: 999px;
        background: #f7e7ec; color: #85092d;
        font-size: 1rem; font-weight: 800;
        font-variant-numeric: tabular-nums;
    }
    .muted { color: #6d4a56; }
    .sign { display: flex; gap: 24px; flex-wrap: wrap; margin-top: 28px; }
    .sign div { flex: 1 1 200px; }
    .sign span {
        display: block; margin-top: 48px; padding-top: 6px;
        border-top: 1px solid #301722;
        font-size: 1rem; color: #6d4a56;
    }
    @media (max-width: 480px) {
        body { padding: 8px; }
        .sheet { padding: 16px; }
    }
    @media print {
        /* Margin kertas ditentukan di sini, bukan oleh padding body. */
        @page { margin: 14mm; }
        body { background: #fff; padding: 0; }
        .sheet { padding: 0; border-radius: 0; box-shadow: none; max-width: none; }
        .actions { display: none; }
        .unit { border-color: #999; }
        .notice { background: #fff3e8; border: 1px solid #ccc; }
        /* Latar peringatan tetap tercetak: tanpa ini peramban membuangnya dan
           kalimat pentingnya menyatu dengan isi lain. */
        body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        h1, h2 { break-after: avoid; }
    }
</style>
</head>
<body>
@include('layouts.component._skip_link')
<main class="sheet" id="main-content" tabindex="-1">
<div class="actions">
    <button type="button" onclick="window.print()">Cetak / simpan PDF</button>
    <a class="action" href="{{ route('admin.rental.schedule', ['month' => $date->format('Y-m')]) }}">Kembali ke jadwal</a>
</div>

<header class="sheet__head">
    <h1>Berkah Kreatif · Lembar serah terima</h1>
    <p class="sheet__date"><strong>{{ $date->locale('id')->translatedFormat('l, d F Y') }}</strong> · WIB</p>
    <p class="sheet__meta">
        Dicetak {{ now('Asia/Jakarta')->format('d/m/Y H:i') }} WIB @if(auth()->user()) · oleh {{ auth()->user()->name }}@endif
    </p>
</header>

<p class="notice">Hanya unit berstatus dikonfirmasi yang ditampilkan. Daftar ini adalah rencana, bukan bukti serah terima atau pembayaran. Periksa status dan pembayaran terbaru sebelum bertindak. Dokumen memuat data pribadi: simpan dengan aman.</p>

@if($receiving->isEmpty() && $returning->isEmpty())
    <p class="notice">Tidak ada unit terkonfirmasi untuk serah terima atau pengembalian pada tanggal ini.</p>
@else
    @foreach(['Penerimaan' => $receiving, 'Pengembalian' => $returning] as $heading => $items)
        {{-- Bagian kosong tidak dicetak: selembar kertas dengan judul
             "Pengembalian · 0 unit" hanya menambah kebisingan. Kalau kedua
             bagian kosong, penjelasannya sudah diberikan di atas. --}}
        @continue($items->isEmpty())
        <section>
            <h2>{{ $heading }} · {{ $items->count() }} unit</h2>
            <ol class="units" role="list">
                @foreach($items as $i => $unit)
                    <li class="unit">
                        <p class="unit__head">
                            <span class="unit__no" aria-hidden="true">{{ $i + 1 }}</span>
                            <span><strong>{{ $unit->product_name }} · unit #{{ $unit->id }}</strong></span>
                        </p>
                        <p>
                            Referensi: {{ $unit->order->reference }}<br>
                            Pelanggan: {{ $unit->order->customer?->name ?? 'Pelanggan tidak tersedia' }}<br>
                            Penerima: {{ $unit->recipient_name }}
                        </p>
                        @if($heading === 'Penerimaan')
                            <p>
                                Metode: {{ $unit->delivery_method === 'delivery' ? 'Diantar penjual' : 'Diambil sendiri' }}@if($unit->delivery_method === 'delivery')<br>Alamat: {{ $unit->delivery_address }}@endif
                            </p>
                        @else
                            <p>
                                Metode: {{ $unit->return_method === 'collection' ? 'Diambil kembali penjual' : 'Dikembalikan sendiri' }}@if($unit->return_method === 'collection')<br>Alamat: {{ $unit->return_address }}@endif
                            </p>
                        @endif
                        <p class="muted">Perkembangan tercatat: {{ \App\Support\RentalLabels::progress($unit->progress) }}</p>
                    </li>
                @endforeach
            </ol>
        </section>
    @endforeach

    <div class="sign">
        <div><span>Yang menyerahkan</span></div>
        <div><span>Yang menerima</span></div>
    </div>
@endif
</main>
</body>
</html>
