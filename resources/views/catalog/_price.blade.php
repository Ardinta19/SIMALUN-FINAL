@php
    // Harga satuan ditulis server supaya halaman tetap benar tanpa JavaScript.
    // `data-unit-price` dan `data-unit-days` dipakai berkah-price.js untuk
    // menghitung ulang angka saat jumlah unit (dan durasi) berubah.
    $priceUnitLabel = $product->price_unit === 'day' ? 'hari' : 'acara';
    $priceBase = (int) $product->base_price;
    $priceDays = isset($dates['starts_on'], $dates['ends_on'])
        ? max(1, (int) \Carbon\Carbon::parse($dates['starts_on'])->diffInDays(\Carbon\Carbon::parse($dates['ends_on'])) + 1)
        : 1;
    $priceTotal = $priceBase * $priceDays;
@endphp
{{-- Satu baris harga untuk kartu katalog dan halaman detail. Angka total
     menempati baris pertama, keterangan "× n unit" hanya muncul ketika jumlah
     unit lebih dari satu. Angka memakai tabular-nums supaya tidak "melompat"
     saat berubah. --}}
<p class="price" data-bk-price data-unit-price="{{ $priceBase }}" data-unit-label="{{ $priceUnitLabel }}" data-unit-days="{{ $priceDays }}">
    <span class="price__total" data-bk-price-total aria-live="polite" aria-atomic="true">Rp {{ number_format($priceTotal, 0, ',', '.') }}</span>
    <span class="price__per" data-bk-price-per>{{ $priceDays > 1 ? 'untuk '.$priceDays.' hari' : '/ '.$priceUnitLabel }}</span>
    <span class="price__calc" data-bk-price-calc></span>
</p>
