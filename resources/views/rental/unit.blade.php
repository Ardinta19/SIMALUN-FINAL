@extends('catalog.layout')
@section('title', 'Detail unit')
{{-- Section blok menjaga tanda kutip JSON agar dapat dibaca oleh json_decode. --}}
@section('realtime_units'){!! json_encode([['id' => $unit->id, 'url' => route('realtime.unit', $unit)]], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}@endsection
@section('content')
<p><a data-smart-back class="bk-back" href="{{ route('rental.orders.show', $order) }}">← Kembali ke unit pesanan</a></p>
{{-- Kepala halaman memakai bahasa visual yang sama dengan checkout dan halaman
     pesanan. Catatan "penjadwal harus berjalan" adalah keterangan teknis untuk
     pengembang, bukan untuk pelanggan, jadi diganti satu peringatan pengujian. --}}
<div class="bk-order__top">
    <div class="bk-order__intro">
        <span class="bk-kicker">Pesanan {{ $order->reference }}</span>
        <h1>Detail unit</h1>
        <p class="bk-order__lead">Yang perlu kamu putuskan untuk papan ini: ongkos, desain, pembayaran, dan perkembangannya.</p>
        <ul class="bk-order__meta">
            <li>Unit {{ $unitNumber }} · {{ $unit->product_name }}{{ $unit->variant_name ? ' · warna '.$unit->variant_name : '' }}</li>
            <li>{{ \App\Support\RentalLabels::unitStatus($unit->status) }}</li>
            {{-- Kalimat ini dulu tercetak untuk semua orang, termasuk pelanggan
                 sungguhan di server produksi. Sekarang mengikuti
                 `config('app.pilot_mode')`, jadi bisa dimatikan lewat
                 `PILOT_MODE=false` saat toko benar-benar dibuka. --}}
            @if(config('app.pilot_mode'))
            <li>Mode uji: jangan kirim pembayaran nyata</li>
            @endif
        </ul>
    </div>
</div>{{-- Kerangka yang sama dengan halaman detail pesanan: `bk-order-detail`
     menormalkan radius, garis, dan padding kartu `.card` di dalamnya, sehingga
     halaman unit tidak lagi memakai rupa kartu lama. --}}
<div class="bk-order-detail"><div class="items">
@php
    // Satu sumber jawaban: sekarang siapa yang harus bergerak, apa langkahnya,
    // mengapa, dan sampai kapan. Hasil yang sama dipakai daftar pesanan dan
    // panel admin, jadi tidak mungkin berbeda.
    $journey = \App\Support\UnitJourney::for($unit, $bayar, (bool) $productRating);

    // Bagian yang sedang berlaku (§3.3). Halaman ini punya tujuh lipatan, dan
    // membuka semuanya sama buruknya dengan membuka satu pun tidak: pelanggan
    // harus mencari. Karena itu satu bagian yang relevan dengan langkah
    // berikutnya dibuka, dan bagian itu juga naik ke urutan pertama pada
    // navigasi lompat di atas halaman.
    $bagianAktif = match ($journey['key']) {
        'schedule_decide' => 'jadwal',
        'transport_quote', 'transport_approve' => 'transport',
        'design_review', 'design_upload' => 'design',
        'payment_retry', 'payment_verify', 'payment_submit' => 'payment',
        'hand_over', 'mark_return', 'start_work', 'mark_ready' => 'progress',
        'rating' => 'rating',
        default => 'info',
    };
@endphp

@php
    // Satu daftar untuk navigasi: bagian aktif lebih dulu, sisanya tetap urut
    // kerja. Disusun di sini supaya navigasi dan lipatan tidak mungkin berbeda
    // pendapat soal bagian mana yang sedang berlaku.
    $bagianUnit = array_values(array_filter([
        ['kunci' => 'info', 'label' => 'Jadwal & ucapan', 'tampil' => true],
        ['kunci' => 'jadwal', 'label' => 'Ubah jadwal', 'tampil' => $unit->bolehUbahJadwal()],
        ['kunci' => 'transport', 'label' => 'Ongkos', 'tampil' => $unit->transportRequired()],
        ['kunci' => 'progress', 'label' => 'Perkembangan', 'tampil' => true],
        ['kunci' => 'payment', 'label' => 'Pembayaran', 'tampil' => true],
        ['kunci' => 'design', 'label' => 'Desain', 'tampil' => true],
        ['kunci' => 'rating', 'label' => 'Rating', 'tampil' => true],
    ], fn ($bagian) => $bagian['tampil']));
    usort($bagianUnit, fn ($a, $b) => ($a['kunci'] === $bagianAktif ? 0 : 1) <=> ($b['kunci'] === $bagianAktif ? 0 : 1));
@endphp
<nav class="bk-jump bk-unit-jump" aria-label="Lompat ke bagian unit"><strong>Lihat bagian</strong><div>@foreach($bagianUnit as $bagian)<a href="#{{ in_array($bagian['kunci'], ['info', 'progress'], true) ? 'unit-'.$bagian['kunci'] : $bagian['kunci'] }}-{{ $unit->id }}"@if($bagian['kunci'] === $bagianAktif) aria-current="true" @endif>{{ $bagian['label'] }}</a>@endforeach</div></nav><noscript><p class="muted">Setelah menuju bagian, buka judul bagian untuk melihat isinya.</p></noscript>
<article class="card body"><h2>Unit {{ $unitNumber }} · {{ $unit->product_name }}{{ $unit->variant_name ? ' · warna '.$unit->variant_name : '' }}</h2>
@php $waAdmin = \App\Support\RentalWhatsApp::adminLink($order, $unit); @endphp
<div class="bk-progress-wrap" data-live-progress-steps="{{ $unit->id }}">@include('rental._progress_steps', ['unit' => $unit])</div>

{{-- Blok ini bergerak sendiri bila keadaan unit berubah (bukti pembayaran
     masuk, desain disetujui, jadwal diputuskan) tanpa memuat ulang halaman. --}}
<div data-live-unit="{{ $unit->id }}" data-live-key="{{ $journey['key'] }}"><div data-live-journey>
@include('rental._journey', [
    'journey' => $journey,
    'unit' => $unit,
    'unitNumber' => $unitNumber,
    'order' => $order,
    'waAdmin' => $waAdmin,
])
</div></div><details class="unit-section" id="unit-info-{{ $unit->id }}" @if($bagianAktif === 'info') open @endif><summary>Jadwal, ucapan, dan serah terima</summary><p><span data-live-dates>@include('rental.unit._dates')</span></p><p>Untuk {{ $unit->recipient_name }} · {{ $unit->greeting }}</p><p>Permintaan desain: {{ $unit->design_notes ?: 'Tidak ada catatan tambahan' }}</p><p>Penerimaan: {{ $unit->delivery_method === 'delivery' ? 'Diantar penjual' : 'Diambil sendiri' }}@if($unit->delivery_method === 'delivery') · {{ $unit->delivery_address }}@endif</p><p>Pengembalian: {{ $unit->return_method === 'collection' ? 'Diambil kembali penjual' : 'Dikembalikan sendiri' }}@if($unit->return_method === 'collection') · {{ $unit->return_address }}@endif</p>@if($unit->package_name)<p>Paket: {{ $unit->package_name }} · {{ $unit->package_days }} hari</p>@endif<p>Biaya sewa: Rp {{ number_format($unit->rental_amount, 0, ',', '.') }} (belum termasuk ongkos)</p><p>Status: {{ \App\Support\RentalLabels::UNIT_STATUS[$unit->status] ?? $unit->status }}</p>@if($unit->cancel_reason)<p>Alasan: {{ $unit->cancel_reason }}</p>@if($unit->cancel_responsibility === 'seller')<p>Jika ada pembayaran, admin akan menindaklanjuti pengembalian dana.</p>@endif @endif
@if($unit->delivery_university)<p>Universitas pengantaran: {{ $unit->delivery_university }} · Rp {{ number_format($unit->delivery_university_fee, 0, ',', '.') }}</p>@endif @if($unit->return_university)<p>Universitas pengambilan kembali: {{ $unit->return_university }} · Rp {{ number_format($unit->return_university_fee, 0, ',', '.') }}</p>@endif
@if($unit->status === 'confirmed' && $unit->progress === 'waiting' && (int) $bayar->netPaid === 0)
<details><summary class="bk-disclosure">Perbaiki nama, ucapan, atau alamat</summary><p class="muted">Perubahan dicatat di riwayat unit dan dikirim ke admin. Setelah ada pembayaran terverifikasi atau desain disetujui, perubahan nama/ucapan/permintaan desain harus melalui admin.</p>
<form class="stack" method="post" action="{{ route('rental.unit.update', $unit) }}">@csrf
<label>Nama penerima<input placeholder="Contoh: Ibu Sari Wulandari" name="recipient_name" maxlength="160" value="{{ is_scalar(old('recipient_name', $unit->recipient_name)) ? old('recipient_name', $unit->recipient_name) : '' }}" required @error('recipient_name') aria-invalid="true" aria-describedby="unit-recipient-error" @enderror autocomplete="name">@error('recipient_name')<p class="bk-field-error" id="unit-recipient-error" role="alert">{{ $message }}</p>@enderror</label>
<label>Ucapan<textarea placeholder="Contoh: Turut berduka cita, semoga keluarga yang ditinggalkan diberi ketabahan." name="greeting" maxlength="1000" required @error('greeting') aria-invalid="true" aria-describedby="unit-greeting-error" @enderror rows="4">{{ is_scalar(old('greeting', $unit->greeting)) ? old('greeting', $unit->greeting) : '' }}</textarea>@error('greeting')<p class="bk-field-error" id="unit-greeting-error" role="alert">{{ $message }}</p>@enderror</label>
<label>Permintaan desain (opsional)<textarea placeholder="Contoh: Dominan putih dan emas, tanpa bunga plastik." name="design_notes" maxlength="2000" rows="4">{{ is_scalar(old('design_notes', $unit->design_notes)) ? old('design_notes', $unit->design_notes) : '' }}</textarea></label>
@if($unit->delivery_method === 'delivery')<label>Alamat pengantaran<textarea placeholder="Contoh: Jl. Merdeka No. 12, RT 03, Palembang" name="delivery_address" maxlength="1000" required @error('delivery_address') aria-invalid="true" aria-describedby="unit-delivery-error" @enderror rows="4">{{ is_scalar(old('delivery_address', $unit->delivery_address)) ? old('delivery_address', $unit->delivery_address) : '' }}</textarea>@error('delivery_address')<p class="bk-field-error" id="unit-delivery-error" role="alert">{{ $message }}</p>@enderror</label>@endif
@if($unit->return_method === 'collection')<label>Alamat pengambilan kembali<textarea placeholder="Contoh: Jl. Merdeka No. 12, RT 03, Palembang" name="return_address" maxlength="1000" required @error('return_address') aria-invalid="true" aria-describedby="unit-return-error" @enderror rows="4">{{ is_scalar(old('return_address', $unit->return_address)) ? old('return_address', $unit->return_address) : '' }}</textarea>@error('return_address')<p class="bk-field-error" id="unit-return-error" role="alert">{{ $message }}</p>@enderror</label>@endif
@error('unit')<p class="bk-field-error" role="alert">{{ $message }}</p>@enderror
<p><button type="submit" class="btn secondary">Simpan perubahan data unit</button></p>
</form></details>
@endif
</details>
@include('rental.unit._schedule')
@if(in_array($unit->status, ['pending', 'confirmed'], true) && in_array($unit->progress, ['waiting', 'production'], true))
<details class="unit-section" id="cancel-{{ $unit->id }}" @if($errors->has('cancel')) open @endif><summary>Batalkan unit ini</summary>
@if($unit->progress === 'production')
<p class="muted">Pengerjaan sudah berjalan, jadi pembatalan sekarang memakai DP untuk menutup bahan dan tenaga yang sudah dipakai. Bila pembayaranmu melebihi DP, admin akan menindaklanjuti sisanya. Tanggal akan dilepas dan papan dihentikan.</p>
@else
<p class="muted">Pembatalan langsung melepas tanggal. DP tidak dikembalikan otomatis; bila sudah ada pembayaran, admin akan menindaklanjuti pengembalian dana secara manual.</p>
@endif
<form class="stack" method="post" action="{{ route('rental.cancel.customer', $unit) }}">@csrf
<label>Alasan pembatalan<textarea placeholder="Contoh: Acara ditunda ke bulan depan." name="reason" maxlength="500" required @error('reason') aria-invalid="true" aria-describedby="cancel-reason-error" @enderror rows="4">{{ is_scalar(old('reason')) ? old('reason') : '' }}</textarea></label>@error('reason')<p class="bk-field-error" id="cancel-reason-error" role="alert">{{ $message }}</p>@enderror
@error('cancel')<p class="bk-field-error" role="alert">{{ $message }}</p>@enderror
<label><input type="checkbox" name="confirmed" value="1" required> {{ $unit->progress === 'production' ? 'Saya memahami DP dipakai menutup bahan, dan tanggal akan dilepas.' : 'Saya memahami DP tidak dikembalikan dan tanggal akan dilepas.' }}</label>
<p><button type="submit" class="btn secondary">Batalkan unit</button></p>
</form></details>
@endif
@if($unit->transportRequired())<details class="unit-section" id="transport-{{ $unit->id }}" @if(!$unit->transport_approved_at || $errors->hasAny(['transport', 'version'])) open @endif><summary>Ongkos antar dan/atau penjemputan</summary>
@php $lastTransportEvent = $unit->transportQuoteEvents->last(); @endphp
<p class="muted">Ongkos hanya muncul pada unit yang diantar atau dijemput. Unit dengan pengambilan sendiri tidak menunggu persetujuan apa pun.</p>
@if($unit->transport_quote === null)
<p>Menunggu penawaran admin.</p>
@if($lastTransportEvent && $lastTransportEvent->action === 'reject')<p class="muted">Penawaran versi {{ $lastTransportEvent->version }} ditolak pada {{ $lastTransportEvent->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB. Alasanmu: {{ $lastTransportEvent->note }}</p>@endif
@else
<p>Penawaran versi {{ $unit->transport_quote_version }}: Rp {{ number_format($unit->transport_quote, 0, ',', '.') }} · {{ $unit->transport_approved_at ? ((int) $unit->transport_quote === 0 ? 'Gratis' : 'Disetujui') : 'Menunggu persetujuan' }}</p>
@if($unit->transport_quote_note)<p>{{ $unit->transport_quote_note }}</p>@endif
@if(!$unit->transport_approved_at && $unit->status !== 'cancelled')
<form class="stack" method="post" action="{{ route('rental.transport.approve', $unit) }}">@csrf<input type="hidden" name="version" value="{{ $unit->transport_quote_version }}"><p><button type="submit" class="btn">Setujui ongkos</button></p></form>
<form class="stack" method="post" action="{{ route('rental.transport.reject', $unit) }}">@csrf<input type="hidden" name="version" value="{{ $unit->transport_quote_version }}"><label>Ajukan keberatan atau tolak ongkos<textarea placeholder="Contoh: Ongkos ke lokasi ini di luar perkiraan saya." name="note" maxlength="500" required @error('transport') aria-invalid="true" aria-describedby="transport-error" @enderror rows="4">{{ is_scalar(old('note')) ? old('note') : '' }}</textarea></label>@error('transport')<p class="bk-field-error" id="transport-error" role="alert">{{ $message }}</p>@enderror<p class="muted">Setelah ditolak, admin dapat mengirim penawaran baru. Pembayaran belum dapat dikirim selama ongkos belum disetujui.</p><p><button type="submit" class="btn secondary">Tolak dan minta penawaran baru</button></p></form>
@endif
@endif
@if($unit->transportQuoteEvents->isNotEmpty())<h3>Riwayat penawaran</h3><ul>@foreach($unit->transportQuoteEvents as $event)<li>{{ ['quote' => 'Penawaran dikirim', 'approve' => 'Disetujui', 'reject' => 'Ditolak'][$event->action] ?? $event->action }} · versi {{ $event->version }}@if($event->amount !== null) · Rp {{ number_format($event->amount, 0, ',', '.') }}@endif · {{ $event->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
@if($event->note) — {{ $event->note }}@endif</li>@endforeach</ul>@endif
</details>@endif
@if($unit->payment_review_hold)<p class="notice">Bukti pembayaran atau jadwal khusus sedang ditinjau manual oleh admin.</p>@endif
@if($unit->cancel_code === 'payment_timeout')<p class="notice">Unit dibatalkan karena tenggat pelunasan. @if($bayar->graceDeadline)Kamu masih dapat mengirim bukti paling lambat {{ $bayar->graceDeadline->format('d/m/Y H:i') }} WIB; kelanjutan memerlukan pembayaran terverifikasi dan pemeriksaan stok oleh admin. Setelah batas itu DP hangus dan unit tidak dapat dilanjutkan.@else Masa toleransi sudah berakhir; DP hangus dan unit tidak dapat dilanjutkan.@endif</p>@endif
<details class="unit-section" id="unit-progress-{{ $unit->id }}" @if($bagianAktif === 'progress') open @endif><summary>Riwayat dan perkembangan</summary>
@include('rental.cancellation-history')
<div data-live-progress-history="{{ $unit->id }}">@include('rental.progress', ['admin' => false])</div>
</details>
<details class="unit-section" id="payment-{{ $unit->id }}" @if(($bayar->canSubmit && $bayar->payable !== null && $bayar->netPaid + $bayar->pendingAmount < $bayar->payable) || $errors->hasAny(['amount', 'proof', 'payment'])) open @endif><summary>Pembayaran</summary><p>Batas pelunasan normal: {{ $unit->plannedPaymentDeadline()->format('d/m/Y H:i') }} WIB. Bukti yang dikirim tepat waktu dapat menahan pembatalan sambil menunggu verifikasi. Untuk unit yang dibatalkan karena tenggat pembayaran, masa toleransi paling lambat {{ $bayar->graceDeadlineBatas->format('d/m/Y H:i') }} WIB; kelanjutan memerlukan verifikasi dan pemeriksaan stok.</p>
@if($bayar->payable !== null && $bayar->hasOutstanding() && ! $unit->payment_review_hold && ($unit->status === 'confirmed' || $bayar->lateEligible))
<div class="notice" data-payment-countdowns data-server-time="{{ now()->getTimestamp() }}">
@if($unit->status === 'confirmed' && now()->lessThan($unit->plannedPaymentDeadline()->addSecond()))
<p>Batas pelunasan normal: <strong data-payment-countdown="{{ $unit->plannedPaymentDeadline()->addSecond()->getTimestamp() }}">{{ $unit->plannedPaymentDeadline()->format('d/m/Y H:i') }} WIB</strong></p>
@endif
<p>Batas akhir toleransi: <strong data-payment-countdown="{{ $bayar->graceDeadlineBatas->getTimestamp() }}">{{ $bayar->graceDeadlineBatas->format('d/m/Y H:i') }} WIB</strong></p>
<p class="muted">Hitung mundur adalah perkiraan. Ketersediaan kirim bukti juga bergantung pada status unit dan pemeriksaan server; setelah tenggat normal, masa toleransi berlaku pada unit yang batal karena tenggat pembayaran. Muat ulang untuk status terbaru.</p>
</div>
@elseif($unit->payment_review_hold && $bayar->hasOutstanding())
<p class="notice">Pembayaran sedang dalam pemeriksaan khusus. Hubungi admin untuk memastikan apakah bukti tambahan dapat dikirim.</p>
@endif
@if($bayar->canSubmit && $bayar->payable !== null && $bayar->netPaid + $bayar->pendingAmount < $bayar->payable)
@php
    $qrisDemo = $paymentSettings?->isDemoQris() ?? false;
    $qrisPayable = $bayar->payable;
    $qrisSisa = $bayar->payable !== null ? max(0, $bayar->payable - $bayar->netPaid - $bayar->pendingAmount) : null;
    $qrisDpMinimum = $bayar->payable !== null ? \App\Support\DepositPolicy::minimum($bayar->payable) : null;
    $orderReference = $order->reference;
    $appBase = url('/');
    $appHost = parse_url($appBase, PHP_URL_HOST);
@endphp
<h3>{{ $qrisDemo && app()->environment(['local', 'testing']) ? '1. Pembayaran demo (QRIS demo lokal)' : '1. Bayar melalui QRIS' }}</h3>
@if($qrisDemo && ! app()->environment(['local', 'testing']))
<p class="notice">QRIS belum tersedia. Hubungi admin sebelum melakukan pembayaran.</p>
@elseif($paymentSettings?->qris_path && $qrisDemo)
@if(config('rental_demo.secure_links') && app()->environment(['local', 'testing']))
@if($secureDemoStorageReady)
@include('rental.unit._secure_demo_payment')
@else
<p class="notice">Tautan demo belum siap. Hubungi pengelola; jangan gunakan tautan demo lama.</p>
@endif
@else
<div class="bk-demo-pay" data-demo-pay data-demo-base="{{ $appBase }}" data-demo-reference="{{ $orderReference }}" data-demo-unit="{{ $unit->id }}" data-demo-payable="{{ $qrisPayable }}" data-demo-dp="{{ $qrisDpMinimum }}" data-demo-remaining="{{ $qrisSisa }}">
<p><span class="bk-demo-pay__badge">Demo lokal</span> <strong>QRIS Demo — Bukan pembayaran sungguhan</strong></p>
<p>Merchant demo: Berkah Kreatif · Pesanan {{ $order->reference }}</p>
@if($qrisSisa !== null)
<p>Pilih nominal demo. Tautan dan QR mengikuti pilihanmu atau nominal yang kamu ketik pada langkah 2.</p>
<p class="bk-demo-pay__actions">
<button type="button" class="btn secondary bk-demo-pay__amount-opt" data-demo-amount="{{ $qrisDpMinimum }}" aria-pressed="false">DP minimum · Rp {{ number_format($qrisDpMinimum, 0, ',', '.') }}</button>
<button type="button" class="btn secondary bk-demo-pay__amount-opt" data-demo-amount="{{ $qrisSisa }}" aria-pressed="true">Pelunasan sisa · Rp {{ number_format($qrisSisa, 0, ',', '.') }}</button>
</p>
<p><a class="btn" data-demo-direct href="{{ route('rental.payment.demo', ['reference' => $orderReference, 'nominal' => $qrisSisa, 'unit' => $unit->id]) }}">Buka konfirmasi demo di perangkat ini</a></p>
<noscript><p class="notice">Tanpa JavaScript, tautan memakai nominal sisa tagihan awal. Untuk mengubah nominal, aktifkan JavaScript atau gunakan formulir bukti pada langkah 2.</p></noscript>
@endif
<div class="bk-demo-pay__qr" data-demo-qr><img class="bk-qris" src="{{ route('rental.payment.qris') }}" alt="QRIS demo lokal Berkah Kreatif, bukan pembayaran sungguhan" loading="lazy" decoding="async" width="320" height="320"></div>
@if($qrisSisa !== null)<p>Nominal demo terpilih: <strong data-demo-amount-label>Rp {{ number_format($qrisSisa, 0, ',', '.') }}</strong> · Sisa tagihan demo: <strong>Rp {{ number_format($qrisSisa, 0, ',', '.') }}</strong></p><p class="muted">Jika isian nominal dikosongkan atau tidak valid, pilihan terakhir tetap digunakan. Periksa nominal di atas sebelum membuka konfirmasi.</p>@endif
@if(in_array($appHost, ['127.0.0.1', 'localhost', '::1'], true))<p class="notice">Tautan QR saat ini menunjuk alamat komputer ini, jadi hanya bisa dibuka di komputer ini — bukan di HP. Agar bisa dipindai dan dibuka dari HP atau jaringan lain, alamat situs harus alamat publik atau tunnel yang sedang aktif.</p>@endif
<ol>
<li>Jika membuka halaman di HP, tekan <strong>Buka konfirmasi demo di perangkat ini</strong>. Jika membuka di laptop, kamu juga bisa memindai QR dengan kamera HP. Keduanya membuka konfirmasi demo, bukan aplikasi pembayaran; QR ini tidak akan memindahkan uang sungguhan.</li>
<li>Di halaman konfirmasi nominal mengikuti pilihan: kirim konfirmasi demo di sana (bukti boleh dikosongkan), atau gunakan formulir bukti pada langkah 2 di bawah.</li>
<li>Admin memeriksa konfirmasi atau bukti tersebut. Tagihan baru lunas bila pembayaran terverifikasi menutup seluruh tagihan.</li>
</ol>
<p class="muted">Jangan transfer uang sungguhan. QR ini tidak terhubung ke bank, e-wallet, atau Xendit. Tautannya mengikuti alamat situs yang sedang aktif, jadi tautan dapat dibuka dari jaringan mana pun hanya selama alamat publik atau tunnel itu sedang berjalan.</p>
</div>
@endif
@elseif($paymentSettings?->qris_path)<p>Pindai QRIS berikut melalui aplikasi pembayaran kamu. Pastikan nama penerima benar. Simpan bukti untuk dikirim pada unit ini.</p><img class="bk-qris" src="{{ route('rental.payment.qris') }}" alt="QRIS Berkah Kreatif" loading="lazy" decoding="async" width="320" height="320">@else<p class="notice">QRIS belum tersedia. Hubungi admin sebelum melakukan pembayaran.</p>@endif
@php
    // Nomor khusus pembayaran didahulukan; bila admin belum mengisinya, nomor
    // WhatsApp usaha dipakai supaya pelanggan tidak kehilangan kanal bertanya.
    $unitWa = $paymentSettings?->whatsapp_number ?: \App\Support\Laundry::whatsapp();
@endphp
@if($unitWa)<p><a class="btn secondary" href="https://wa.me/{{ $unitWa }}?text={{ rawurlencode('Halo Berkah Kreatif, saya ingin menanyakan metode pembayaran lain untuk pesanan '.$order->reference.'.') }}" target="_blank" rel="noopener noreferrer">Tanya metode lain via WhatsApp</a></p>@else<p class="muted">Kontak WhatsApp untuk metode lain belum diatur oleh admin.</p>@endif
@if($paymentSettings?->instructions)<p>Petunjuk tambahan:</p><p style="white-space:pre-wrap">{{ $paymentSettings->instructions }}</p>@endif
<p><strong>2. Kirim bukti pembayaran di bawah ini.</strong> Pembayaran baru dinyatakan lunas setelah admin memverifikasi bukti.@if($qrisDemo && app()->environment(['local', 'testing'])) Jika sudah mengirim konfirmasi dari HP, jangan kirim lagi untuk pembayaran yang sama. Muat ulang halaman ini untuk melihat statusnya.@endif</p>
@elseif($unit->status === 'pending')<p class="muted">Tunggu konfirmasi admin sebelum melakukan pembayaran.</p>@elseif($bayar->payable === null)<p class="muted">Setujui ongkos terlebih dahulu sebelum mengirim pembayaran.</p>@endif<p>Tagihan: {{ $unit->payableAmount() === null ? 'Menunggu ongkos unit ini disetujui' : 'Rp '.number_format($unit->payableAmount(), 0, ',', '.') }} · Terverifikasi bersih: Rp {{ number_format($bayar->netPaid, 0, ',', '.') }} · Bukti menunggu: Rp {{ number_format($bayar->pendingAmount, 0, ',', '.') }}</p>
@if($unit->addons->isNotEmpty())
@php
    $addonText = $unit->addons->map(fn ($addon) => $addon->label())->implode(', ');
@endphp
<p>Item tambahan: {{ $addonText }} · Rp {{ number_format((int) $unit->addon_amount, 0, ',', '.') }}</p>
@endif
@if($unit->totalDiscount() > 0)
<p>Potongan voucher{{ $order->voucher_code ? ' '.$order->voucher_code : '' }}: −Rp {{ number_format($unit->totalDiscount(), 0, ',', '.') }} · Harga sewa setelah potongan Rp {{ number_format($unit->rentalAfterDiscount(), 0, ',', '.') }}@if($unit->transport_discount_amount > 0) · Ongkos setelah potongan Rp {{ number_format($unit->transportAfterDiscount(), 0, ',', '.') }}@endif</p>
@endif
@if($bayar->payable !== null)<p>Status pembayaran: @if($bayar->payable === 0) Tidak ada tagihan @elseif($bayar->netPaid >= $bayar->payable) Lunas terverifikasi @else Belum lunas · Sisa terverifikasi Rp {{ number_format(max(0, $bayar->payable - $bayar->netPaid), 0, ',', '.') }} @endif</p>@endif
@forelse($unit->payments as $payment)<div class="card body bk-row-card"><p>Rp {{ number_format($payment->amount, 0, ',', '.') }} · {{ \App\Support\RentalLabels::paymentStatus($payment->status) }}</p>@if($payment->isXenditSystemPayment())<p class="muted">Pembayaran Xendit</p>@elseif($payment->isDemoPhoneNoProof())<p class="muted">Konfirmasi demo dari HP (tanpa berkas)</p>@else<a class="btn secondary" href="{{ route('rental.payment.proof', $payment) }}">Lihat bukti</a>@endif @foreach($payment->corrections as $correction)<p>Koreksi nominal: Rp {{ number_format($correction->old_amount, 0, ',', '.') }} → Rp {{ number_format($correction->new_amount, 0, ',', '.') }} · {{ $correction->reason }}</p>@endforeach
@foreach($payment->refunds as $refund)<p>Pengembalian Rp {{ number_format($refund->amount, 0, ',', '.') }} · {{ $refund->refunded_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB · {{ $refund->reason }}</p>@endforeach
@if($payment->admin_note)<p>Alasan: {{ $payment->admin_note }}</p>@endif</div>@empty<p class="muted">Belum ada pembayaran.</p>@endforelse
@if($xenditEnabled)
    <div class="card body bk-row-card">
        <p><strong>Xendit · mode uji</strong></p>
        @if($xenditAttempt && $xenditAttempt->state === 'open' && ! $xenditHasReceipt)
            <p class="muted">Sesi telah dibuat. Membuka tautan tidak berarti pembayaran sudah diterima.</p>
            <a class="btn" href="{{ route('rental.xendit.checkout', $xenditAttempt) }}">Lanjutkan pembayaran uji</a>
        @elseif($xenditBooked)
            <p class="muted">Sesi ini sudah diproses; lihat riwayat pembayaran di atas.</p>
        @elseif($xenditHasHistory)
            <p class="muted">Riwayat sesi sedang diproses atau memerlukan pemeriksaan. Jangan membuat pembayaran baru melalui sesi lama; hubungi admin bila diperlukan.</p>
        @elseif($xenditCanStart)
            <form class="stack" method="post" action="{{ route('rental.xendit.store', $unit) }}">
                @csrf
                <label for="xendit-amount">Nominal pembayaran uji (Rp)</label>
                @php $xenditAmountInvalid = $errors->hasAny(['amount', 'xendit']); @endphp
                <input placeholder="Contoh: 30000" id="xendit-amount" type="number" inputmode="numeric" name="amount" value="{{ is_scalar(old('amount')) ? old('amount') : '' }}" min="1" max="{{ min(100000000, $bayar->outstanding()) }}" required @if($xenditAmountInvalid) aria-invalid="true" @endif @error('xendit') aria-describedby="xendit-amount-error" @enderror>
                <p class="muted">Pembayaran pertama mengikuti ketentuan DP yang sama seperti pembayaran manual.</p>
                <button class="btn" type="submit">Bayar dengan Xendit (uji)</button>
            </form>
        @else
            <p class="muted">Pembayaran Xendit tidak tersedia untuk kondisi unit saat ini.</p>
        @endif
        @error('xendit')<p class="bk-field-error" id="xendit-amount-error" role="alert">{{ $message }}</p>@enderror
    </div>
@endif
@if($bayar->canSubmit && $bayar->payable !== null && $bayar->netPaid + $bayar->pendingAmount < $bayar->payable)@php
    $remaining = $bayar->payable - $bayar->netPaid - $bayar->pendingAmount;
    // Pembayaran pertama punya lantai (DP minimal); sesudahnya bebas sampai lunas.
    $pembayaranPertama = $bayar->netPaid === 0 && $bayar->pendingAmount === 0;
    $dpMinimum = \App\Support\DepositPolicy::minimum($bayar->payable);
@endphp
<form class="stack" method="post" action="{{ route('rental.payment.store', $unit) }}" enctype="multipart/form-data">@csrf<p class="muted">Sisa tagihan unit ini: <strong>Rp {{ number_format($remaining, 0, ',', '.') }}</strong>.
@if($pembayaranPertama)
    Pembayaran pertama minimal <strong>Rp {{ number_format($dpMinimum, 0, ',', '.') }}</strong> ({{ \App\Support\DepositPolicy::PERCENT }}% dari total); langsung lunas juga boleh.
@else
    Pembayaran berikutnya bebas nominalnya, sampai lunas sebelum serah terima.
@endif</p><label for="payment-amount">Nominal pembayaran (Rp)</label><input placeholder="Contoh: 250000" id="payment-amount" type="number" inputmode="numeric" name="amount" value="{{ is_scalar(old('amount')) ? old('amount') : '' }}" min="{{ $pembayaranPertama ? max(1, $dpMinimum) : 1 }}" max="{{ min(100000000, $bayar->payable - $bayar->netPaid - $bayar->pendingAmount) }}" required @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror>@error('amount')<p class="bk-field-error" id="amount-error" role="alert">{{ $message }}</p>@enderror<p><button type="button" class="btn secondary" data-fill-remaining="{{ min(100000000, $remaining) }}" hidden>Isi sisa tagihan</button></p><label for="payment-proof">Bukti pembayaran (JPG, PNG, WebP; maksimal 5 MB)</label><input id="payment-proof" type="file" name="proof" accept="image/jpeg,image/png,image/webp" required @error('proof') aria-invalid="true" aria-describedby="proof-error" @enderror>@error('proof')<p class="bk-field-error" id="proof-error" role="alert">{{ $message }}</p>@enderror @if($errors->hasAny(['amount', 'proof', 'payment']))<p class="muted">Pilih ulang berkas bukti sebelum mengirim kembali; browser tidak menyimpannya setelah halaman dimuat ulang.</p>@endif<p><button type="submit" class="btn">Kirim bukti</button></p></form>@endif
</details>
<details class="unit-section" id="design-{{ $unit->id }}" @if(($latestPreview && $latestPreview->status === 'pending') || $errors->hasAny(['decision', 'note', 'design'])) open @endif><summary>Pratinjau desain</summary>
@if($bayar->designDeadline && $latestPreview && $latestPreview->status === 'pending')<p>Batas respons desain: {{ $bayar->designDeadline->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB. Setelah batas ini admin boleh memulai pengerjaan dengan catatan tanpa persetujuan.</p>@endif
@if($bayar->designOverridden)<p class="notice">Admin memulai pengerjaan dengan pratinjau versi {{ $unit->design_override_version }} tanpa persetujuan karena batas respons terlewati. Catatan admin: {{ $unit->design_override_note }}</p>@endif
@forelse($unit->previews as $preview)<div class="card body bk-row-card"><p>Versi {{ $preview->version }} · {{ \App\Support\RentalLabels::designStatus($preview->status) }}</p><img src="{{ route('rental.design.image', $preview) }}" alt="Pratinjau desain versi {{ $preview->version }}" loading="lazy" decoding="async" style="max-width:100%;max-height:360px"><p>{{ $preview->admin_note }}</p>@if($preview->customer_note)<p>Catatan: {{ $preview->customer_note }}</p>@endif
@if($preview->status === 'pending' && $unit->status === 'confirmed')<form class="stack" method="post" action="{{ route('rental.design.respond', $preview) }}" data-design-form>@csrf<label for="design-note-{{ $preview->id }}">Catatan revisi (wajib jika meminta revisi)</label><textarea id="design-note-{{ $preview->id }}" placeholder="Contoh: Tolong ganti pita jadi hitam dan tambahkan nama &quot;Bapak Ahmad&quot;." name="note" maxlength="2000" @error('note') aria-invalid="true" aria-describedby="design-note-error-{{ $preview->id }}" @enderror rows="4">{{ is_scalar(old('note')) ? old('note') : '' }}</textarea>@error('note')<p class="bk-field-error" id="design-note-error-{{ $preview->id }}" role="alert">{{ $message }}</p>@enderror<div class="row"><button type="submit" class="btn" name="decision" value="approved">Setujui desain</button><button type="submit" class="btn secondary" name="decision" value="revision" data-needs-note>Minta revisi</button></div></form>@endif</div>@empty<p class="muted">Belum ada pratinjau.</p>@endforelse</details>
<details class="unit-section" id="rating-{{ $unit->id }}" @if((!$productRating && $unit->status === 'confirmed' && $unit->progress === 'returned') || $errors->has('rating')) open @endif><summary>Rating produk</summary>
@if($productRating)<p>Rating kamu untuk unit ini: {{ $productRating }} dari 5 bintang.</p>
@elseif($unit->status === 'confirmed' && $unit->progress === 'returned')<p class="muted">Berikan penilaian setelah unit dikembalikan. Rating produk akan ditampilkan sebagai rata-rata tanpa identitas.</p><form method="post" action="{{ route('rental.product.rating', [$order, $unit]) }}">@csrf<fieldset class="bk-star-rating" @error('rating') aria-invalid="true" aria-describedby="rating-error" @enderror><legend>Nilai produk ini</legend><div class="bk-star-rating__options">@for($i = 5; $i >= 1; $i--)<input type="radio" id="rating-{{ $unit->id }}-{{ $i }}" name="rating" value="{{ $i }}" @checked(is_scalar(old('rating')) && (string) old('rating') === (string) $i) @if($i === 5) required @endif @error('rating') aria-invalid="true" @enderror><label for="rating-{{ $unit->id }}-{{ $i }}"><span class="bk-i" aria-hidden="true">@include('layouts.component._icon', ['name' => 'star', 'size' => 24])</span><span class="bk-sr-only">{{ $i }} bintang</span></label>@endfor</div></fieldset>@error('rating')<p class="bk-field-error" id="rating-error" role="alert">{{ $message }}</p>@enderror<p class="muted">Pilih 1 sampai 5 bintang. Ulasanmu membantu pelanggan lain.</p><p><button type="submit" class="btn secondary">Simpan rating produk</button></p></form>
@else<p class="muted">Rating tersedia setelah unit selesai dan dikembalikan.</p>@endif</details>
</article></div></div><script>
(() => {
    document.querySelectorAll('[data-design-form]').forEach(form => {
    const note = form.querySelector('textarea[name="note"]');
    if (!note) return;
    const approve = form.querySelector('[value="approved"]');
    const revision = form.querySelector('[data-needs-note]');
    if (revision) revision.addEventListener('click', () => { note.required = true; note.setAttribute('aria-required', 'true'); });
    if (approve) approve.addEventListener('click', () => { note.required = false; note.removeAttribute('aria-required'); });
});
document.querySelectorAll('[data-fill-remaining]').forEach(button => {
        const amount = document.getElementById('payment-amount');
        if (!amount) return;
        button.hidden = false;
        button.addEventListener('click', () => {
            amount.value = button.dataset.fillRemaining;
            amount.dispatchEvent(new Event('input', { bubbles: true }));
            amount.focus();
        });
    });
})();
</script>
<script src="{{ asset('js/berkah-payment-countdown.js') }}" defer></script>
@endsection
