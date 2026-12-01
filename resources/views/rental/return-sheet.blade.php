<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<meta name="viewport" content="width=device-width, initial-scale=1">
{{-- Dokumen kertas: jangan pernah ikut tema gelap perangkat. --}}
<meta name="color-scheme" content="light">
@include('layouts.component._page_shell')
<title>Lembar pengembalian · Berkah Kreatif</title>
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/icon-32.png') }}">
<style>
    :root { color-scheme: light; }
    * { box-sizing: border-box; }
    body {
        margin: 0;
        padding: 24px;
        padding-block: max(24px, env(safe-area-inset-top, 0px)) max(24px, env(safe-area-inset-bottom, 0px));
        background: #faf4f3;
        color: #301722;
        font-family: system-ui, sans-serif;
        line-height: 1.5;
    }
    .sheet {
        max-width: 900px; margin: auto;
        background: #fff; padding: 28px;
        border-radius: 16px;
        box-shadow: 0 10px 30px -22px rgba(84, 5, 31, .35);
    }
    .actions { display: flex; gap: 12px; flex-wrap: wrap; }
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
    h2 { font-size: 1.15rem; margin: 24px 0 8px; }
    p { margin: 0 0 8px; overflow-wrap: anywhere; }
    .notice {
        margin: 16px 0 0; padding: 12px;
        background: #fff3e8; border-radius: 10px;
    }
    .summary {
        display: flex; gap: 18px; flex-wrap: wrap;
        margin: 12px 0; padding: 0;
        list-style: none;
        font-variant-numeric: tabular-nums;
    }
    .summary strong { color: #85092d; }
    table { width: 100%; border-collapse: collapse; font-size: 1rem; }
    caption { text-align: left; color: #6d4a56; padding-bottom: 6px; }
    th, td { border-bottom: 1px solid #e8d6dc; padding: 8px 6px; text-align: left; vertical-align: top; }
    th { font-size: 1rem; letter-spacing: .02em; color: #6d4a56; }
    .num { width: 28px; color: #6d4a56; font-variant-numeric: tabular-nums; }
    .muted { color: #6d4a56; }
    .late { color: #9d1a30; font-weight: 800; white-space: nowrap; }
    .box {
        display: inline-block; width: 16px; height: 16px;
        border: 1.5px solid #9a6b7b; border-radius: 4px;
        vertical-align: -2px;
    }
    .tanda { width: 18%; }
    .sign { display: flex; gap: 24px; flex-wrap: wrap; margin-top: 28px; }
    .sign div { flex: 1 1 200px; }
    .sign span {
        display: block; margin-top: 48px; padding-top: 6px;
        border-top: 1px solid #301722;
        font-size: 1rem; color: #6d4a56;
    }
    /* Di ponsel, delapan kolom tidak mungkin terbaca. Baris berubah menjadi
       blok dengan label di kiri — kolom Kondisi dan Paraf tetap ada karena
       kotaknya diisi tangan saat papan diterima. */
    @media (max-width: 640px) {
        body { padding: 8px; }
        .sheet { padding: 16px; }
        table { font-size: 1rem; }
        thead { display: none; }
        tbody tr { display: grid; gap: 2px; padding: 10px 0; border-bottom: 1px solid #e8d6dc; }
        tbody td {
            border: 0; padding: 2px 0;
            display: grid; grid-template-columns: minmax(88px, 34%) 1fr; gap: 10px;
        }
        tbody td::before { content: attr(data-label); color: #6d4a56; font-size: 1rem; }
        .num { width: auto; }
        .box { width: 18px; height: 18px; }
    }
    @media print {
        @page { margin: 14mm; }
        body { background: #fff; padding: 0; }
        .sheet { padding: 0; border-radius: 0; box-shadow: none; max-width: none; }
        .actions { display: none; }
        tr { break-inside: avoid; }
        thead { display: table-header-group; }
        .notice { background: #fff3e8; border: 1px solid #ccc; }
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
    <a class="action" href="{{ route('admin.rental.schedule') }}">Kembali ke jadwal</a>
</div>

<header class="sheet__head">
    <h1>Berkah Kreatif · Lembar pengembalian</h1>
    <p class="sheet__date"><strong>{{ $hariIni->locale('id')->translatedFormat('l, d F Y') }}</strong> · WIB</p>
    <p class="sheet__meta">
        Dicetak {{ now('Asia/Jakarta')->format('d/m/Y H:i') }} WIB @if(auth()->user()) · oleh {{ auth()->user()->name }}@endif
    </p>
</header>

<ul class="summary">
    <li><strong>{{ $units->count() }}</strong> papan belum ditandai kembali</li>
    @if($lewat > 0)
        <li><span class="late">{{ $lewat }}</span> lewat tanggal kembali</li>
    @endif
</ul>

<p class="notice">Hanya unit berstatus dikonfirmasi yang papannya sudah diserahkan ke pelanggan. Daftar ini alat bantu pemeriksaan di lapangan, bukan bukti pengembalian: status baru berubah setelah ditandai di panel jadwal. Dokumen memuat data pribadi — simpan dengan aman.</p>

@if($units->isEmpty())
    <p class="notice">Semua papan sudah tercatat kembali. Tidak ada yang perlu dicoret hari ini.</p>
@else
    <table>
        <caption>Urut tanggal kembali. Kolom kondisi dan paraf diisi tangan saat papan diterima.</caption>
        <thead>
            <tr>
                <th scope="col" class="num">No</th>
                <th scope="col">Papan</th>
                <th scope="col">Pesanan</th>
                <th scope="col">Pelanggan</th>
                <th scope="col">Cara kembali</th>
                <th scope="col">Tanggal</th>
                <th scope="col" class="tanda">Kondisi</th>
                <th scope="col" class="tanda">Paraf</th>
            </tr>
        </thead>
        <tbody>
            @foreach($units as $i => $unit)
                <tr>
                    <td class="num" data-label="No">{{ $i + 1 }}</td>
                    <td data-label="Papan">
                        <strong>{{ $unit->product_name }}</strong><br>
                        <span class="muted">unit #{{ $unit->id }}</span>
                    </td>
                    <td data-label="Pesanan">{{ $unit->order->reference }}</td>
                    <td data-label="Pelanggan">
                        {{ $unit->order->customer?->name ?? 'Pelanggan tidak tersedia' }}<br>
                        <span class="muted">Penerima: {{ $unit->recipient_name }}</span>
                    </td>
                    <td data-label="Cara kembali">
                        {{ $unit->return_method === 'collection' ? 'Diambil penjual' : 'Dikembalikan pelanggan' }}@if($unit->return_method === 'collection' && $unit->return_address)<br><span class="muted">{{ $unit->return_address }}</span>@endif
                    </td>
                    <td data-label="Tanggal">
                        {{ $unit->ends_on->locale('id')->translatedFormat('d M Y') }}@if($unit->ends_on->toDateString() < $hariIni->toDateString())<br><span class="late">lewat</span>@endif
                    </td>
                    <td data-label="Kondisi"><span class="box" aria-hidden="true"></span></td>
                    <td data-label="Paraf"><span class="box" aria-hidden="true"></span></td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="sign">
        <div><span>Petugas yang menyerahkan</span></div>
        <div><span>Pelanggan yang mengembalikan</span></div>
    </div>
@endif
</main>
</body>
</html>
