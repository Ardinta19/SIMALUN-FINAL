@extends('layouts.admin')
@section('back', route('admin.rental.orders'))
@section('title', 'Peninjauan Xendit test')
@section('crumbs')<strong>Peninjauan Xendit test</strong>@endsection
@section('content')
<div class="adm-page-head"><div class="adm-page-head__text"><span class="adm-kicker">Keuangan · mode uji</span><h1>Peninjauan pembayaran uji</h1><p class="adm-page-sub">Daftar ini bukan konfirmasi pembayaran dan tidak memproses pengembalian dana.</p></div></div>
<div class="adm-note adm-note--warn"><span class="adm-note__title">Jangan membuat sesi baru saat hasil belum pasti</span>Periksa dasbor Xendit dan riwayat transaksi sebelum mengambil tindakan. Event mentah dapat berisi data pribadi; jangan membagikan token atau isi event.</div>
<section class="adm-card adm-mt-gap"><h2>Sesi tanpa pembukuan ({{ $counts['attempts'] }})</h2><p class="adm-help">Menampilkan paling banyak 50 sesi tertua. Status open belum berarti uang diterima.</p>
@forelse($attempts as $attempt)
<div class="adm-inline-note"><strong>Sesi #{{ $attempt->id }}</strong> · {{ $attempt->state }} · Rp {{ number_format($attempt->amount, 0, ',', '.') }}
@if($attempt->unit && $attempt->unit->order)<a href="{{ route('admin.rental.orders.show', $attempt->unit->order) }}">Buka pesanan</a>@endif</div>
@empty<p class="muted">Tidak ada sesi dalam antrean ini.</p>@endforelse
</section>
<section class="adm-card adm-mt-gap"><h2>Event belum dicocokkan ({{ $counts['events'] }})</h2><p class="adm-help">Menampilkan paling banyak 50 event tertua; format yang tidak dikenal tetap disimpan.</p>
@forelse($events as $event)<div class="adm-inline-note">Event #{{ $event->id }} · {{ $event->event_name }} · <a href="{{ route('admin.xendit.event', $event) }}">Periksa data event</a></div>@empty<p class="muted">Tidak ada event dalam antrean ini.</p>@endforelse
</section>
<section class="adm-card adm-mt-gap"><h2>Kandidat belum dibukukan ({{ $counts['receipts'] }})</h2>
@forelse($receipts as $receipt)<div class="adm-inline-note">Kandidat #{{ $receipt->id }} · sesi #{{ $receipt->rental_xendit_attempt_id }} · Rp {{ number_format($receipt->amount, 0, ',', '.') }}</div>@empty<p class="muted">Tidak ada kandidat dalam antrean ini.</p>@endforelse
</section>
@endsection
