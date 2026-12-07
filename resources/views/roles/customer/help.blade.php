@extends('catalog.layout')
@section('title', 'Pusat bantuan')
@section('content')
<div class="bk-help"><a data-smart-back class="bk-back" href="{{ route('customer.dashboard') }}">← Kembali ke beranda</a>
<div class="bk-page-heading" data-bk-reveal="hero"><div><span class="bk-kicker">Kami siap membantu</span><h1>Pusat bantuan</h1><p class="muted">Panduan singkat menyewa papan bunga di Berkah Kreatif.</p></div></div>
<nav class="bk-jump bk-help-jump" aria-label="Lompat ke bagian bantuan"><strong>Ke bagian</strong><div><a href="#mulai-pesanan">Mulai pesanan</a><a href="#pertanyaan-umum">Pertanyaan umum</a><a href="#hubungi-admin">Hubungi admin</a></div></nav>
@if(config('app.pilot_mode'))
<div class="help-card help-notice"><strong>Masih dalam pengujian.</strong> Jangan melakukan transaksi atau pembayaran nyata.</div>
@endif
<section class="help-card" id="mulai-pesanan"><h2>Mulai pesanan</h2><ol>
<li>Pilih papan di <a href="{{ route('welcome') }}">katalog</a> dan tambahkan ke keranjang. Tanggal baru ditahan saat pesanan dikirim, belum saat masuk keranjang.</li>
<li>Kamu bisa mengisi keranjang lebih dulu tanpa akun. Saat siap, masuk atau daftar di perangkat yang sama — keranjang tetap tersimpan — lalu lengkapi tanggal, ucapan, desain dan serah terima untuk setiap unit di checkout.</li>
<li>Kirim pesanan dan tunggu konfirmasi admin. Periksa halaman <a href="{{ route('rental.orders.index') }}">Pesanan saya</a> untuk melihat langkah berikutnya.</li>
</ol></section>
<section class="help-card" id="pertanyaan-umum"><h2>Pertanyaan umum</h2>
<details><summary>Kapan tanggal ditahan?</summary><p>Tanggal ditahan segera setelah pesanan dikirim, paling lama 24 jam sampai admin mengonfirmasi. Bila belum dikonfirmasi sampai tenggat itu, unit dibatalkan dan tanggalnya dilepas kembali untuk pelanggan lain. Jadwal dekat memerlukan persetujuan khusus.</p></details>
<details><summary>Sampai kapan tanggal bisa dipesan?</summary><p>Tanggal acara dan pengembalian harus berada dalam {{ \App\Services\RentalAvailability::BOOKING_HORIZON_DAYS }} hari ke depan, dan satu unit maksimal {{ \App\Services\RentalAvailability::BOOKING_HORIZON_DAYS }} hari. Di katalog, tanggal yang penuh untuk semua papan ditandai dan tidak bisa dipilih; di halaman papan, tanggal yang unitnya habis juga ditandai.</p></details>
<details><summary>Bagaimana cara memilih desain?</summary><p>Isi nama penerima, ucapan dan permintaan desain untuk setiap unit saat checkout. Setelah admin mengirim pratinjau, buka detail pesanan untuk menyetujui atau meminta revisi. Pengerjaan dimulai setelah pratinjau terbaru disetujui. Bila kamu tidak merespons sampai batas respons (48 jam atau 3 hari sebelum acara), admin dapat memulai pengerjaan dengan catatan dan kamu tetap dapat menyetujui atau meminta revisi.</p></details>
<details><summary>Bagaimana cara membayar?</summary><p>Setelah unit dikonfirmasi dan ongkos disetujui jika diperlukan, buka bagian pembayaran pada unit. QRIS adalah pilihan utama; untuk metode lain gunakan WhatsApp jika sudah diatur admin. Kirim bukti pada unit terkait. Bukti diperiksa manual dan tidak otomatis menjadi pembayaran terverifikasi.</p></details>
<details><summary>Kapan batas pelunasan?</summary><p>Pembayaran pertama minimal {{ \App\Support\DepositPolicy::PERCENT }}% dari total tagihan per unit, dengan minimum Rp {{ number_format(\App\Support\DepositPolicy::MINIMUM_RUPIAH, 0, ',', '.') }}; boleh langsung lunas. Jika tagihan lebih kecil dari batas minimum, pembayaran pertama cukup sebesar total tagihan. Cicilan selanjutnya tidak memiliki minimum DP dan tidak boleh melebihi sisa tagihan. Tidak ada tenggat khusus untuk DP, tetapi setiap unit harus lunas paling lambat H-1 pukul 23.59 WIB sebelum penerimaan. Bukti pelunasan yang dikirim tepat waktu menahan pembatalan selama menunggu verifikasi. Bila tenggat terlewati, bukti masih dapat dikirim sampai H+1 pukul 12.00 WIB untuk melanjutkan unit; sesudah itu DP hangus. Rincian dan ketentuan lengkap tersedia di checkout dan detail pesanan.</p></details>
<details><summary>Bagaimana ongkos dan serah terima ditentukan?</summary><p>Pilih diambil sendiri atau diantar penjual untuk penerimaan, serta diambil kembali penjual atau dikembalikan sendiri untuk pengembalian. Kami belum memiliki toko fisik, jadi lokasi serah terima disepakati dengan admin lewat WhatsApp setelah pesanan dikirim. Tarif universitas mengikuti pilihan saat checkout; lokasi lain memerlukan penawaran admin. Setujui ongkos di detail unit.</p></details>
<details><summary>Bagaimana jika unit dibatalkan?</summary><p>Periksa alasan dan tindak lanjut pada detail unit. Jika kesalahan penjual menyebabkan pembatalan, pengembalian pembayaran ditindaklanjuti secara manual. Untuk pembatalan karena tenggat pembayaran, pelanjutan dimungkinkan sampai H+1 pukul 12.00 WIB setelah pembayaran diverifikasi dan stok dicek; ada risiko terlambat, dan setelah batas itu DP hangus.</p></details>
<details><summary>Apakah harus punya akun untuk memesan?</summary><p>Kamu dapat melihat katalog, menambah keranjang, dan menekan Pesan langsung tanpa akun. Untuk mengirim pesanan kamu perlu masuk atau daftar sebagai pelanggan. Keranjang tersimpan di peramban yang sama dan tetap ada setelah masuk; keranjang tidak tersinkron ke perangkat lain.</p></details>
<details><summary>Bisakah beberapa papan dalam satu pesanan memiliki tanggal berbeda?</summary><p>Bisa. Setiap unit memiliki tanggal acara dan penerimaan, tanggal pengembalian, penerima, ucapan, permintaan desain, serta cara serah terima sendiri. Stok diperiksa per tanggal, termasuk irisan antarunit dalam pesanan yang sama.</p></details>
<details><summary>Bagaimana rating dan suka bekerja?</summary><p>Rating produk 1–5 dapat diberikan sekali untuk unit yang sudah dikembalikan. Rating pesanan tersedia setelah semua unit selesai atau dibatalkan dan setidaknya satu unit kembali. Tombol suka produk dapat ditekan ulang untuk membatalkan. Membagikan suka pesanan bersifat pilihan dan hanya menampilkan jumlah suka, bukan rincian pesanan.</p></details>
</section>
<section class="help-card" id="hubungi-admin"><h2>Hubungi admin</h2>
@php
    // Nomor khusus pembayaran (RentalPaymentSetting) didahulukan; bila admin
    // belum mengisinya, nomor WhatsApp usaha dipakai supaya pelanggan tetap
    // punya kanal yang benar-benar aktif — bukan jalan buntu.
    $helpWa = $settings?->whatsapp_number ?: \App\Support\Laundry::whatsapp();
@endphp
@if($helpWa)<p>Untuk pertanyaan atau metode pembayaran lain, hubungi admin melalui WhatsApp.</p><a class="help-button" href="https://wa.me/{{ $helpWa }}?text={{ rawurlencode('Halo Berkah Kreatif, saya ingin bertanya tentang penyewaan papan bunga.') }}" target="_blank" rel="noopener noreferrer">Buka WhatsApp</a>@else<p class="help-muted">Nomor WhatsApp belum diatur oleh admin.</p>@endif
@php $bkIg = \App\Support\Laundry::instagram(); $bkTt = \App\Support\Laundry::tiktok(); @endphp
@if($bkIg || $bkTt)<p>Lihat contoh papan dan kabar terbaru kami:</p><div class="row">@if($bkIg)<a class="help-button" href="{{ $bkIg }}" target="_blank" rel="noopener noreferrer">Instagram @berkahkreatif_</a>@endif @if($bkTt)<a class="help-button" href="{{ $bkTt }}" target="_blank" rel="noopener noreferrer">TikTok @berkahkreatif_</a>@endif</div>@endif
</section>
</div>
@endsection
