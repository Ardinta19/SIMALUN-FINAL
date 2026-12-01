{{--
|--------------------------------------------------------------------------
| Progres unit yang sedang berjalan
|--------------------------------------------------------------------------
| Dipakai halaman **Pesanan saya** (`/sewa`), bukan beranda pelanggan.
| Sebelumnya bagian ini menempel di beranda, jauh dari tempat pelanggan
| melihat pesanannya; akibatnya pelanggan harus berpindah halaman untuk
| membandingkan "sedang berjalan" dengan daftar pesanan yang sebenarnya.
|
| Isinya sengaja tetap ringkas: satu baris tahap (`rental._progress_bar`),
| tindakan yang benar-benar menunggu pelanggan, dan tautan ke unit. Stepper
| lima langkah lengkap tetap milik halaman pesanan dan halaman unit.
|
| Parameter:
|   $trackedUnits  kumpulan unit berjalan (wajib)
|   $tautanSemua   tautan kanan judul (opsional; halaman pesanan tidak perlu)
|--------------------------------------------------------------------------
--}}
@if(isset($trackedUnits) && $trackedUnits->isNotEmpty())
<section class="bk-tracking" aria-labelledby="tracking-title" data-bk-reveal="up">
    <div class="bk-section-heading">
        <div><span class="bk-kicker">Sedang berjalan</span><h2 id="tracking-title">Progres pesananmu</h2></div>
        @if(! empty($tautanSemua))
            <a href="{{ $tautanSemua }}">Semua pesanan →</a>
        @else
            <span class="muted">{{ $trackedUnits->count() }} unit berjalan</span>
        @endif
    </div>
    <div class="bk-tracking-list">
        @foreach($trackedUnits as $unit)
            <article class="bk-tracking-item">
                <p class="bk-tracking-item__title"><strong>{{ $unit->product_name }}{{ $unit->variantLabel() }}</strong><span class="muted">{{ $unit->order->reference }}</span></p>
                @include('rental._progress_bar', ['unit' => $unit])
                @php
                    // Tindakan yang benar-benar menunggu pelanggan pada unit ini.
                    // Tanpa ini, pertanyaan "saya harus apa sekarang?" berakhir
                    // di WhatsApp admin.
                    $unitUrl = route('rental.orders.unit', [$unit->order, $unit]);
                    $unitActions = [];
                    if ($unit->transportRequired() && $unit->transport_quote !== null && ! $unit->transport_approved_at) {
                        $unitActions[] = ['Setujui ongkos', $unitUrl.'#transport-'.$unit->id];
                    }
                    if ($unit->previews->first()?->status === 'pending') {
                        $unitActions[] = ['Tinjau desain', $unitUrl.'#design-'.$unit->id];
                    }
                    if ($unit->payments->where('status', 'rejected')->isNotEmpty()) {
                        $unitActions[] = ['Bukti bayar ditolak', $unitUrl.'#payment-'.$unit->id];
                    } elseif ($unit->payableAmount() !== null && $unit->verifiedNet() < $unit->payableAmount() && $unit->payments->where('status', 'pending')->isEmpty()) {
                        $unitActions[] = ['Belum lunas', $unitUrl.'#payment-'.$unit->id];
                    }
                @endphp
                @if($unitActions)
                    <p class="bk-tracking-item__actions">
                        @foreach($unitActions as [$actionLabel, $actionUrl])
                            <a href="{{ $actionUrl }}">{{ $actionLabel }}</a>
                        @endforeach
                    </p>
                @endif
                <a class="bk-tracking-item__link" href="{{ $unitUrl }}">Buka unit <span aria-hidden="true">↗</span></a>
            </article>
        @endforeach
    </div>
</section>
@endif
