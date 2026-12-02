{{--
|--------------------------------------------------------------------------
| Bukti pembayaran menunggu diperiksa (putaran 55)
|--------------------------------------------------------------------------
| Dulu verifikasi hanya bisa satu per satu: delapan bukti = delapan kali buka
| halaman detail, delapan formulir. Untuk toko yang menerima 5–15 pesanan
| sehari, itu biaya waktu paling nyata di panel admin.
|
| Panel ini memakai pola yang sudah ada di lembar pengembalian (`data-adm-pick`):
| kotak centang, penghitung pilihan, tombol "Pilih semua/Lepas semua". Bedanya
| hanya di sini barisnya bukti bayar, bukan unit.
|
| Aturan yang dijaga server (`RentalPaymentController::verifyMany`): satu bukti
| gagal TIDAK membatalkan yang lain, dan alasan tiap yang dilewati disebutkan
| namanya. Baris yang nominalnya melebihi sisa tagihan sudah tidak bisa dicentang
| sejak awal supaya admin tidak menunggu hasil yang pasti gagal.
--}}
@php
    $adaBukti = isset($buktiMenunggu) && $buktiMenunggu->isNotEmpty();
    $rpBukti = fn (int $angka) => 'Rp '.number_format($angka, 0, ',', '.');
@endphp

{{-- Rincian hasil verifikasi berkelompok bertahan di halaman: yang berhasil,
     lalu nama tiap baris yang dilewati beserta alasannya. Toast hanya sebentar,
     sedangkan daftar ini yang dibaca admin setelah mengirim. --}}
@if(session('bulk_verifikasi'))
    @php $hasil = session('bulk_verifikasi'); @endphp
    <div class="adm-note adm-note--info adm-bulk-pay__hasil" role="status">
        <span class="adm-note__title">Hasil verifikasi terakhir</span>
        @if($hasil['berhasil'] > 0)
            <strong>{{ $hasil['berhasil'] }} bukti</strong> diverifikasi dan dicatat di buku kas.
        @else
            Tidak ada bukti yang diverifikasi.
        @endif
        @if($hasil['dilewati'] !== [])
            <p class="adm-mt-2">Dilewati {{ count($hasil['dilewati']) }}:</p>
            <ul class="adm-list">
                @foreach($hasil['dilewati'] as $alasan)
                    <li>{{ $alasan }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif

@if($adaBukti)
<section class="adm-card adm-bulk-pay" aria-labelledby="judul-bukti-bayar" data-adm-reveal="bulk">
    <div class="adm-card__head">
        <div class="adm-min0">
            <span class="adm-kicker">Pembayaran</span>
            <h2 class="adm-title--tight" id="judul-bukti-bayar">{{ $buktiMenungguTotal }} bukti pembayaran menunggu diperiksa</h2>
        </div>
        <a class="adm-btn adm-btn--ghost adm-btn--sm" href="{{ route('admin.rental.orders', ['status' => 'payment_pending']) }}">Lihat pesanannya</a>
    </div>

    <p class="adm-help">
        Centang bukti yang sudah benar-benar kamu terima, lalu verifikasi sekaligus — semuanya masuk buku kas.
        Baris yang nominalnya melebihi sisa tagihan tidak bisa dicentang, dan alasannya tertulis di barisnya.
        @if($buktiMenungguTotal > $buktiMenunggu->count())
            <strong>{{ $buktiMenunggu->count() }} bukti tertua</strong> ditampilkan di sini; sisanya lewat daftar tersaring.
        @endif
    </p>

    <form method="post" action="{{ route('admin.rental.payment.verify-many') }}" data-adm-pick data-adm-pick-noun="bukti">
        @csrf
        <div class="adm-scroll-x" tabindex="0" role="region" aria-label="Bukti pembayaran yang menunggu diperiksa">
            <table class="adm-table adm-table--stack">
                <caption class="adm-help">Bukti pembayaran pelanggan yang menunggu pemeriksaan admin</caption>
                <thead>
                    <tr>
                        <th scope="col">Pilih</th>
                        <th scope="col">Papan</th>
                        <th scope="col">Pesanan</th>
                        <th scope="col">Nominal</th>
                        <th scope="col">Sisa tagihan</th>
                        <th scope="col">Diterima</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($buktiMenunggu as $bukti)
                        @php
                            $unit = $bukti->unit;
                            $tagihan = $unit?->payableAmount();
                            $sisa = ($unit && $tagihan !== null)
                                ? $tagihan - (int) ($terverifikasiUnit[$unit->id] ?? 0)
                                : null;
                            $bisa = $sisa !== null && (int) $bukti->amount <= $sisa;
                            $alasan = $tagihan === null
                                ? 'Ongkos belum disetujui, jadi tagihan belum pasti'
                                : ($bisa ? null : 'Nominal melebihi sisa tagihan');
                            $diterima = $bukti->submitted_at?->copy()->timezone('Asia/Jakarta');
                        @endphp
                        <tr>
                            <td data-label="Pilih">
                                <span class="adm-pickbox">
                                    <input id="bukti-{{ $bukti->id }}" type="checkbox" name="payments[]" value="{{ $bukti->id }}"
                                           aria-label="Pilih bukti pembayaran {{ $unit?->product_name ?? 'unit' }} sebesar {{ $rpBukti((int) $bukti->amount) }}"
                                           @if(! $bisa) disabled @endif
                                           @if($alasan) aria-describedby="bukti-{{ $bukti->id }}-alasan" @endif>
                                </span>
                            </td>
                            <td data-label="Papan">
                                <span class="adm-ref">{{ $unit?->product_name ?? 'Unit tidak tersedia' }}</span>
                                @if($unit?->variant_name)
                                    <p class="adm-help adm-note-line">warna {{ $unit->variant_name }}</p>
                                @endif
                                @if($alasan)
                                    <p class="adm-help adm-note-line adm-help--warn" id="bukti-{{ $bukti->id }}-alasan">{{ $alasan }}</p>
                                @endif
                            </td>
                            <td data-label="Pesanan">
                                @if($unit?->order)
                                    <a href="{{ route('admin.rental.orders.show', $unit->order) }}#pembayaran-{{ $unit->id }}">{{ $unit->order->reference }}</a>
                                    <p class="adm-help adm-note-line">{{ $unit->order->customer?->name ?? 'Pelanggan tidak tersedia' }}</p>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td data-label="Nominal" class="adm-table__num">{{ $rpBukti((int) $bukti->amount) }}</td>
                            <td data-label="Sisa tagihan" class="adm-table__num">
                                {{ $sisa === null ? '—' : $rpBukti(max(0, $sisa)) }}
                            </td>
                            <td data-label="Diterima">
                                @if($diterima)
                                    {{ $diterima->format('d/m H:i') }} WIB
                                    <p class="adm-help adm-note-line">{{ $diterima->diffForHumans() }}</p>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Penghitung di bawah tabel: yang perlu diketahui admin adalah "berapa
             yang akan saya kirim", tepat sebelum menekan tombolnya. Tanpa
             JavaScript angkanya tetap benar karena server mencetaknya, dan
             server tetap menolak kiriman kosong dengan kalimat yang jelas. --}}
        <div class="adm-row adm-row--between adm-row--top adm-mt-3">
            <p class="adm-help adm-flat" aria-live="polite" data-adm-pick-count>0 bukti dipilih</p>
            <div class="adm-row adm-row--tight">
                <button class="btn" type="submit" data-adm-pick-submit>Verifikasi pilihan</button>
                <button class="adm-btn adm-btn--ghost adm-btn--sm" type="button" data-adm-pick-toggle hidden>Pilih semua</button>
            </div>
        </div>
    </form>
</section>
@endif
