{{-- Satu kalimat tanggal unit, dipakai bagian info dan bagian ubah jadwal.
     Bila admin menyetujui jadwal baru, keduanya diganti bersamaan lewat
     penjajakan (`[data-live-dates]`), jadi tidak ada dua kalimat tanggal yang
     bisa berbeda di satu halaman. Variabel: $unit. --}}
@if($unit->starts_on->isSameDay($unit->event_on))
    Acara dan penerimaan: {{ $unit->event_on->format('d/m/Y') }}
@else
    Penerimaan: {{ $unit->starts_on->format('d/m/Y') }} · Acara: {{ $unit->event_on->format('d/m/Y') }}
@endif
 · Pengembalian: {{ $unit->ends_on->format('d/m/Y') }}
