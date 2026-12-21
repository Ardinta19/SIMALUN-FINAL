{{-- Hanya untuk local/testing dan flag prototipe. Ini bukan pembayaran sungguhan. --}}
<div class="bk-demo-pay" data-secure-demo>
<p><span class="bk-demo-pay__badge">Demo lokal</span> <strong>QRIS Demo — Bukan pembayaran sungguhan</strong></p>
<p>Merchant demo: Berkah Kreatif · Pesanan {{ $order->reference }}</p>
<p>Pilih nominal, lalu buat tautan sementara. Nominal tidak dapat diubah pada halaman konfirmasi.</p>
<form method="post" action="{{ route('rental.demo.secure.issue', $unit, false) }}" data-secure-demo-form>
@csrf
<label for="secure-demo-amount-{{ $unit->id }}">Nominal demo (Rp)</label>
<input id="secure-demo-amount-{{ $unit->id }}" type="number" name="amount" value="{{ $qrisSisa }}" min="1" max="{{ min(100000000, $qrisSisa) }}" step="1" inputmode="numeric" required data-secure-demo-amount>
<p class="bk-demo-pay__actions">
@if($qrisDpMinimum <= $qrisSisa)<button type="button" class="btn secondary" data-secure-demo-choice="{{ $qrisDpMinimum }}">DP minimum · Rp {{ number_format($qrisDpMinimum, 0, ',', '.') }}</button>@endif
<button type="button" class="btn secondary" data-secure-demo-choice="{{ $qrisSisa }}">Pelunasan sisa · Rp {{ number_format($qrisSisa, 0, ',', '.') }}</button>
</p>
<button type="submit" class="btn" data-secure-demo-submit>Buat tautan dan QR demo</button>
</form>
<p data-secure-demo-status role="status" aria-live="polite"></p>
<div data-secure-demo-result hidden>
<p>Nominal tautan: <strong data-secure-demo-label></strong></p>
<p><a class="btn" data-secure-demo-link>Buka konfirmasi demo di perangkat ini</a></p>
<div class="bk-demo-pay__qr" data-secure-demo-qr></div>
</div>
<noscript><p class="notice">Tanpa JavaScript, tombol membuka halaman konfirmasi di perangkat ini; QR memerlukan JavaScript. Untuk membukanya di HP, gunakan alamat tunnel dan salin tautan secara pribadi ke HP. Jangan membagikannya kepada orang lain.</p></noscript>
<p class="muted">Tautan berlaku 10 menit dan dapat digunakan oleh siapa pun yang memegangnya. Jangan bagikan di luar demo. Membuat tautan baru membatalkan tautan lama yang belum dipakai.</p>
@if(in_array($appHost, ['127.0.0.1', 'localhost', '::1'], true))<p class="notice">Alamat komputer ini tidak dapat dibuka dari HP. Untuk memindai dengan HP, buka unit dari alamat tunnel yang aktif.</p>@endif
<p class="muted">Bukti opsional; konfirmasi menunggu verifikasi admin dan bukan pembayaran sungguhan.</p>
</div>
<script src="{{ asset('js/berkah-secure-demo-pay.js') }}" defer></script>
