@extends('catalog.layout')
@section('title', 'Notifikasi')
@section('content')
<div class="bk-inbox">
    <a data-smart-back class="bk-back" href="{{ route('customer.dashboard') }}">← Kembali ke beranda</a>
    <div class="bk-page-heading"><div><span class="bk-kicker">Kabar untukmu</span><h1>Notifikasi</h1><p class="muted">Pembaruan pesanan dan informasi akun ada di sini.</p></div>
        @if($notifications->count() > 0)<form method="post" action="{{ route('customer.notifications.read-all') }}">@csrf<button class="btn secondary" type="submit">Tandai semua dibaca</button></form>@endif
    </div>
    @if($notifications->count() > 0)
    {{-- `data-live-notif-list`: kabar yang tiba saat halaman terbuka disisipkan
         di sini tanpa muat ulang. --}}
    <div class="bk-inbox-list" data-live-notif-list aria-label="Daftar notifikasi" aria-live="polite">
        @foreach($notifications as $notif)
        {{-- Markup baris dipakai bersama dengan penyisipan real-time. --}}
        @include('layouts.component._realtime_item', ['notif' => $notif, 'role' => 'customer'])
        @endforeach
    </div>
    <div class="pagination">{{ $notifications->links('vendor.pagination.berkah') }}</div>
    @else
    <div class="bk-inbox-empty"><span aria-hidden="true"><span class="bk-i">@include('layouts.component._icon', ['name' => 'flower-2', 'size' => 24])</span></span><h2>Belum ada notifikasi</h2><p>Notifikasi pesananmu akan muncul di sini.</p><a href="{{ route('welcome') }}" class="btn secondary">Lihat katalog</a></div>
    @endif
</div>
@endsection
