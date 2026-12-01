{{--
|--------------------------------------------------------------------------
| Jejak lima tahap untuk satu unit (panel admin)
|--------------------------------------------------------------------------
| Sebelum ini admin hanya melihat chip "Tahap 1/5" tanpa nama tahapnya, dan
| urutan lengkapnya tersembunyi di lipatan "Riwayat dan perkembangan" di dasar
| kartu. Akibatnya admin harus menggulir dan membuka lipatan hanya untuk tahu
| "ini sudah sampai mana".
|
| Sekarang lima tahap tampil sekaligus di bawah judul unit: yang sudah lewat
| diberi centang, tahap sekarang diwarnai, sisanya abu-abu. Semua dari data —
| tanpa JavaScript dan tanpa permintaan tambahan.
--}}
@php
    $trailSteps = \App\Support\RentalLabels::PROGRESS_STEPS;
    $trailIndex = \App\Support\RentalLabels::progressStep($unit->progress ?: 'waiting') ?? 0;
    $trailCancelled = $unit->status === 'cancelled';
    $trailPending = $unit->status === 'pending';
@endphp

@if($trailPending)
    <p class="adm-help adm-flat adm-trail-note">Tahap pengerjaan dimulai setelah unit dikonfirmasi.</p>
@else
    <ol class="adm-trail" aria-label="Tahap pengerjaan {{ $unit->product_name }}{{ $unit->variantLabel() }}">
        @foreach($trailSteps as $i => $step)
            @php
                if ($trailCancelled) {
                    $state = $i < $trailIndex ? 'lewat' : 'batal';
                } else {
                    $state = $i < $trailIndex ? 'lewat' : ($i === $trailIndex ? 'sekarang' : 'belum');
                }
            @endphp
            <li class="adm-trail__item" data-state="{{ $state }}" @if($state === 'sekarang') aria-current="step" @endif>
                <span class="adm-trail__no" aria-hidden="true">
                    @if($state === 'lewat')
                        <span class="bk-i">@include('layouts.component._icon', ['name' => 'check', 'size' => 12])</span>
                    @else
                        {{ $i + 1 }}
                    @endif
                </span>
                <span class="adm-trail__label">{{ \App\Support\RentalLabels::progress($step) }}</span>
            </li>
        @endforeach
    </ol>
@endif
