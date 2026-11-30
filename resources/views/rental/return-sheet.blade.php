<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="robots" content="noindex"><meta name="viewport" content="width=device-width, initial-scale=1">@include('layouts.component._page_shell')
<title>Lembar pengembalian · Berkah Kreatif</title>
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/icon-32.png') }}">
<style>*{box-sizing:border-box}body{margin:0;background:#faf4f3;color:#301722;font-family:system-ui,sans-serif;padding:24px}.sheet{max-width:900px;margin:auto;background:#fff;padding:28px;border-radius:16px}.actions{display:flex;gap:12px;flex-wrap:wrap}button,.action{background:#85092d;color:#fff;border:0;border-radius:10px;padding:10px 16px;font:inherit;text-decoration:none;cursor:pointer}.summary{display:flex;gap:18px;flex-wrap:wrap;margin:12px 0}h1{font-size:1.5rem;color:#85092d}h2{font-size:1.15rem;margin:24px 0 8px}p{line-height:1.5;overflow-wrap:anywhere}.notice{padding:12px;background:#fff3e8;border-radius:10px}table{width:100%;border-collapse:collapse;font-size:1rem}caption{text-align:left;color:#6d4a56;padding-bottom:6px}th,td{border-bottom:1px solid #e8d6dc;padding:8px 6px;text-align:left;vertical-align:top}th{font-size:1rem;letter-spacing:.02em;color:#6d4a56}.num{width:28px;color:#6d4a56}.box{display:inline-block;width:16px;height:16px;border:1.5px solid #9a6b7b;border-radius:4px}.tanda{width:18%}.sign{display:flex;gap:24px;flex-wrap:wrap;margin-top:28px}.sign div{flex:1 1 200px}.sign span{display:block;border-top:1px solid #301722;margin-top:48px;padding-top:6px;font-size:1rem;color:#6d4a56}@media(max-width:640px){body{padding:8px}.sheet{padding:16px}table{font-size:1rem}}@media print{body{background:#fff;padding:0}.sheet{padding:0;border-radius:0}.actions{display:none}tr{break-inside:avoid}.notice{background:none;border:1px solid #ccc}}</style></head>
<body>
@include('layouts.component._skip_link')
<main class="sheet" id="main-content" tabindex="-1">
<div class="actions"><button type="button" onclick="window.print()">Cetak / simpan PDF</button><a class="action" href="{{ route('admin.rental.schedule') }}">Kembali ke jadwal</a></div>
<h1>Berkah Kreatif · Lembar pengembalian</h1>
<p><strong>{{ $hariIni->locale('id')->translatedFormat('l, d F Y') }}</strong> · WIB</p>
<div class="summary"><span>{{ $units->count() }} papan belum ditandai kembali</span>@if($lewat > 0)<span>{{ $lewat }} lewat tanggal kembali</span>@endif</div>
<p class="notice">Hanya unit berstatus dikonfirmasi yang papannya sudah diserahkan ke pelanggan. Daftar ini alat bantu pemeriksaan di lapangan, bukan bukti pengembalian: status baru berubah setelah ditandai di panel jadwal. Dokumen memuat data pribadi — simpan dengan aman.</p>
@if($units->isEmpty())
<p>Semua papan sudah tercatat kembali. Tidak ada yang perlu dicoret hari ini.</p>
@else
<table>
<caption>Urut tanggal kembali. Kolom kondisi dan paraf diisi tangan saat papan diterima.</caption>
<thead><tr><th scope="col" class="num">No</th><th scope="col">Papan</th><th scope="col">Pesanan</th><th scope="col">Pelanggan</th><th scope="col">Cara kembali</th><th scope="col">Tanggal</th><th scope="col" class="tanda">Kondisi</th><th scope="col" class="tanda">Paraf</th></tr></thead>
<tbody>
@foreach($units as $i => $unit)
<tr>
<td class="num">{{ $i + 1 }}</td>
<td><strong>{{ $unit->product_name }}</strong><br><span class="num">unit #{{ $unit->id }}</span></td>
<td>{{ $unit->order->reference }}</td>
<td>{{ $unit->order->customer?->name ?? 'Pelanggan tidak tersedia' }}<br><span class="num">Penerima: {{ $unit->recipient_name }}</span></td>
<td>{{ $unit->return_method === 'collection' ? 'Diambil penjual' : 'Dikembalikan pelanggan' }}@if($unit->return_method === 'collection' && $unit->return_address)<br>{{ $unit->return_address }}@endif</td>
<td>{{ $unit->ends_on->locale('id')->translatedFormat('d M Y') }}@if($unit->ends_on->toDateString() < $hariIni->toDateString())<br><strong>lewat</strong>@endif</td>
<td><span class="box" aria-hidden="true"></span></td>
<td><span class="box" aria-hidden="true"></span></td>
</tr>
@endforeach
</tbody>
</table>
<div class="sign"><div><span>Petugas yang menyerahkan</span></div><div><span>Pelanggan yang mengembalikan</span></div></div>
@endif
</main></body></html>
