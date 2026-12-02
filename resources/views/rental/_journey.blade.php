{{--
|--------------------------------------------------------------------------
| Langkah berikutnya menurut `UnitJourney` (putaran 56)
|--------------------------------------------------------------------------
| Sebelumnya blok ini adalah rantai `@if` sepanjang 2.900 karakter di dalam
| `unit.blade.php`: empat ajakan bisa muncul sekaligus, sehingga tidak ada yang
| terasa sebagai "langkah berikutnya", dan kalimatnya tidak pernah dijamin sama
| dengan yang dibaca admin.
|
| Sekarang blok ini hanya membaca hasil `UnitJourney`: satu kosakata (siapa
| yang ditunggu), satu tahap, satu kalimat kerja, satu tombol utama. Tautan
| sekunder tetap ada, tetapi turun jadi tautan — bukan tombol yang bersaing.

| Variabel: $journey (hasil UnitJourney::for), $unit, $unitNumber, $order, $waAdmin
--}}
@php
    $aksiJourney = $journey['action'];
    // Kalimat kerja hanya untuk giliran pelanggan; bila bola di admin,
    // judulnya berbunyi "menunggu …" supaya tidak terasa menyuruh.
    $judulJourney = \App\Support\UnitJourney::customerLabel($journey);
    $dibatalkan = $journey['key'] === 'cancelled';
    $masihBolehBayar = $dibatalkan && $journey['action'] === 'payment-submit';
@endphp

<section class="bk-journey" data-tone="{{ $journey['tone'] }}"
         aria-label="Langkah berikutnya untuk unit {{ $unitNumber }}">
    {{-- Tahap tidak diulang di sini: stepper lima langkah tepat di atas blok ini
         sudah menyebutnya ("Tahap N dari 5 · …"). Yang belum ada di sana — dan
         karena itu ada di sini — hanya siapa yang ditunggu. --}}
    <div class="bk-journey__head">
        <span class="bk-journey__vocabulary">{{ $journey['vocabulary'] }}</span>
    </div>

    <h3 class="bk-journey__title">{{ $judulJourney }}</h3>
    <p class="bk-journey__why">{{ $journey['why'] }}</p>

    @if($journey['deadline_label'])
        <p class="bk-journey__deadline">
            <strong>{{ $journey['deadline_label'] }}:</strong> {{ $journey['deadline_teks'] }}
        </p>
    @endif

    <div class="bk-journey__actions">
        @switch($aksiJourney)
            @case('transport-approve')
                <a class="btn" href="#transport-{{ $unit->id }}">Periksa ongkos</a>
                @break

            @case('schedule-decide')
                <a class="btn" href="#jadwal-{{ $unit->id }}">Lihat pengajuan jadwal</a>
                @break

            @case('design-review')
                <a class="btn" href="#design-{{ $unit->id }}">Periksa pratinjau</a>
                @break

            @case('payment-submit')
                <a class="btn" href="#payment-{{ $unit->id }}">
                    {{ $masihBolehBayar ? 'Kirim bukti pembayaran terlambat' : 'Buka pembayaran' }}
                </a>
                @break

            @case('rating')
                <a class="btn" href="#rating-{{ $unit->id }}">Beri rating</a>
                @break

            @case('reorder')
                <form method="post" action="{{ route('rental.unit.reorder', $unit) }}">
                    @csrf
                    <button type="submit" class="btn">Pesan ulang unit ini</button>
                </form>
                <p class="muted bk-journey__note">Isian unit disalin ke keranjang; pilih tanggal baru di checkout.</p>
                @break

            @default
                @if($journey['waiting_admin'])
                    {{-- Bola di tangan admin: pelanggan tidak disuruh menekan apa pun,
                         tetapi tetap diberi jalan melihat perkembangannya. --}}
                    <a class="btn secondary" href="#unit-progress-{{ $unit->id }}">Lihat perkembangan</a>
                @endif
        @endswitch

        @if($dibatalkan && $aksiJourney !== 'reorder')
            {{-- Unit batal tetap bisa dipesan ulang, termasuk yang masih boleh
                 membayar terlambat: dulu pilihan itu hilang begitu tombol
                 pembayaran muncul. --}}
            <form method="post" action="{{ route('rental.unit.reorder', $unit) }}">
                @csrf
                <button type="submit" class="btn secondary">Pesan ulang unit ini</button>
            </form>
        @endif

        @if($dibatalkan)
            <a class="bk-journey__wa" href="#unit-info-{{ $unit->id }}">Lihat alasan pembatalan</a>
        @endif

        @if($waAdmin)
            <a class="bk-journey__wa" href="{{ $waAdmin }}" target="_blank" rel="noopener noreferrer">
                Tanya admin via WhatsApp
            </a>
        @endif
    </div>
</section>
