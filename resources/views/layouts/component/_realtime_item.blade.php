{{--
|--------------------------------------------------------------------------
| Satu baris notifikasi yang tiba tanpa muat ulang halaman
|--------------------------------------------------------------------------
| Markup-nya sama dengan baris yang dirender server (`roles.customer.notifications`
| dan `roles.admin.notifications`), karena baris baru yang datang lewat
| penjajakan harus duduk di daftar lama tanpa terlihat berbeda. Karena itu
| partial ini yang dipakai kedua jalur: halaman daftar (lewat JS) dan
| penggantian isi daftar.
|
| Variabel: $notif, $role ('admin'|'customer').
--}}
@php
    $judulNotif = is_scalar($notif->data['title'] ?? null) ? (string) $notif->data['title'] : 'Notifikasi';
    $pesanNotif = is_scalar($notif->data['message'] ?? null) ? (string) $notif->data['message'] : '';
    $belum = is_null($notif->read_at);
@endphp
@if($role === 'admin')
    <a href="{{ route('admin.notifications.open', $notif->id) }}"
       class="adm-notif {{ $belum ? 'is-unread' : '' }}"
       data-notif-id="{{ $notif->id }}"
       @if($belum) aria-label="{{ $judulNotif }} (belum dibaca)" @endif>
        <span class="adm-notif__icon" aria-hidden="true">
            @include('layouts.component._icon', ['name' => $belum ? 'bell' : 'check-circle', 'size' => 16])
        </span>
        <span class="adm-min0">
            <span class="adm-notif__title">
                {{ $judulNotif }}
                @if($belum)
                    <span class="adm-badge adm-badge--info">Belum dibaca</span>
                @endif
            </span>
            @if($pesanNotif !== '')
                <span class="adm-notif__msg">{{ $pesanNotif }}</span>
            @endif
        </span>
        <span class="adm-notif__side">
            <time class="adm-notif__time" datetime="{{ $notif->created_at->toIso8601String() }}">{{ $notif->created_at->timezone('Asia/Jakarta')->format('d/m H:i') }} WIB</time>
            <span class="adm-notif__ago">{{ $notif->created_at->diffForHumans() }}</span>
            <span class="adm-notif__chev" aria-hidden="true">@include('layouts.component._icon', ['name' => 'chevron-right', 'size' => 16])</span>
        </span>
    </a>
@else
    <a href="{{ route('customer.notifications.open', ['id' => $notif->id]) }}"
       class="bk-inbox-item {{ $belum ? 'is-unread' : '' }}"
       data-notif-id="{{ $notif->id }}">
        <span class="bk-inbox-icon" aria-hidden="true">@include('layouts.component._icon', ['name' => 'bell', 'size' => 20])</span>
        <span class="bk-inbox-content"><span class="bk-inbox-title">{{ $judulNotif }} @if($belum)<small>Belum dibaca</small>@endif</span><span class="bk-inbox-message">{{ $pesanNotif }}</span><time datetime="{{ $notif->created_at->toIso8601String() }}">{{ $notif->created_at->diffForHumans() }}</time></span>
        <span class="bk-inbox-arrow" aria-hidden="true">↗</span>
    </a>
@endif
