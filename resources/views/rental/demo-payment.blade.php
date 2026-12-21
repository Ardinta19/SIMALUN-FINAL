<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Pembayaran demo · Berkah Kreatif</title>
<meta name="description" content="Lembar pembayaran demo Berkah Kreatif: referensi pesanan dan nominal demo. Bukan pembayaran sungguhan.">
<meta name="robots" content="noindex,nofollow">
<meta name="referrer" content="no-referrer">
@include('layouts.component._page_shell')
<style>
:root{--wine:#85092d;--ink:#321d24;--line:#eadbd6;--paper:#fffaf6;--demo-qr-bg:#fff}
*{box-sizing:border-box}
body{margin:0;background:var(--theme-bg,#fbf6ef);color:var(--ink);font-family:'Plus Jakarta Sans',sans-serif}
main{max-width:560px;margin:0 auto;padding:24px 16px 80px}
.demo-card{background:var(--theme-surface,#fff);border:2px dashed var(--wine);border-radius:20px;padding:24px 20px;text-align:center;overflow-wrap:anywhere}
.demo-badge{display:inline-block;padding:3px 12px;border-radius:999px;background:var(--theme-brand,#85092d);color:#fff;font-size:.875rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase}
.demo-card h1{font-size:1.5rem;line-height:1.3;margin:16px 0 8px}
.demo-card p{line-height:1.6;margin:8px 0}
.demo-card .demo-nominal{font-size:2rem;font-weight:800;color:var(--wine);margin:16px 0 4px}
.demo-qr{background:var(--demo-qr-bg);padding:8px;max-width:252px;margin:16px auto}
.demo-qr canvas,.demo-qr img{display:block;width:min(220px,100%);height:auto;margin:8px auto}
.demo-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:20px 0;text-align:left}
.demo-choice{border:1px solid var(--line);border-radius:14px;padding:14px;background:var(--paper)}
.demo-choice.is-chosen{border:2px solid var(--wine)}
.demo-choice strong{display:block;font-size:1.125rem;margin-top:4px}
.demo-choice .demo-tag{display:inline-block;margin-top:8px;padding:2px 8px;border-radius:999px;background:var(--theme-brand,#85092d);color:#fff;font-size:.875rem;font-weight:700}
.demo-steps{text-align:left;margin:20px 0;padding-left:1.4em;line-height:1.6}
.demo-steps li+li{margin-top:8px}
.demo-form{text-align:left;margin-top:20px}
.demo-form label{display:block;font-weight:700;margin:14px 0 6px}
.demo-form input[type="file"]{width:100%;font:inherit}
.demo-submit{border:0;border-radius:12px;background:var(--theme-brand,#85092d);color:#fff;font:inherit;font-weight:800;padding:12px 20px;cursor:pointer;min-height:44px;width:100%}
.demo-back{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:10px 18px;border:1px solid var(--wine);border-radius:12px;color:var(--wine);font-weight:700;text-decoration:none}
.demo-submit:focus-visible,.demo-back:focus-visible,.demo-form input:focus-visible{outline:3px solid var(--wine);outline-offset:2px}
.demo-submit:disabled{opacity:.55;cursor:not-allowed}
.demo-card .demo-alert,.demo-card .demo-success{border:2px solid var(--wine);border-radius:14px;background:var(--paper);padding:14px 16px;margin:20px 0;text-align:left}
.demo-alert ul{margin:8px 0;padding-left:1.2em}
.demo-success{font-weight:700}
.demo-note{color:var(--theme-ink-mid,#806975);font-size:.875rem}
@media (max-width:480px){.demo-grid{grid-template-columns:1fr}.demo-card .demo-nominal{font-size:1.75rem}}
</style>
@include('layouts.component._theme_head')
</head>
<body>
@include('layouts.component._skip_link')
<main id="main-content" tabindex="-1">
<section class="demo-card" aria-label="Pembayaran demo">
<p><span class="demo-badge">Demo lokal</span></p>
<h1>QRIS Demo — Bukan pembayaran sungguhan</h1>
<p>Merchant demo: Berkah Kreatif</p>
<p>Referensi pesanan demo: <strong>{{ $reference }}</strong></p>
<div class="demo-qr" data-demo-qr aria-label="QR tautan demo yang sedang dibuka"></div>
@if($nominal !== null)
<p>Nominal demo terpilih</p>
<p class="demo-nominal">Rp {{ number_format($nominal, 0, ',', '.') }}</p>
@endif
@if($dp !== null || $sisa !== null)
<div class="demo-grid">
@if($dp !== null)
<div class="demo-choice {{ $nominal === $dp ? 'is-chosen' : '' }}"><span>DP minimum</span><strong>Rp {{ number_format($dp, 0, ',', '.') }}</strong>@if($nominal === $dp)<span class="demo-tag">Dipilih</span>@endif</div>
@endif
@if($sisa !== null)
<div class="demo-choice {{ $nominal === $sisa ? 'is-chosen' : '' }}"><span>Pelunasan sisa</span><strong>Rp {{ number_format($sisa, 0, ',', '.') }}</strong>@if($nominal === $sisa)<span class="demo-tag">Dipilih</span>@endif</div>
@endif
</div>
@endif
@if($tagihan !== null)
<p>Total tagihan demo: <strong>Rp {{ number_format($tagihan, 0, ',', '.') }}</strong></p>
<p class="demo-note">Tagihan dan sisa mengikuti data terbaru, termasuk kiriman yang masih menunggu pemeriksaan.</p>
@endif
@if($countdownVisible && $graceDeadline)
<div class="demo-alert" data-payment-countdowns data-server-time="{{ now()->getTimestamp() }}">
@if($unitStatus === 'confirmed' && $normalDeadline && now()->lessThan($normalDeadline->addSecond()))
<p>Batas pelunasan normal: <strong data-payment-countdown="{{ $normalDeadline->addSecond()->getTimestamp() }}">{{ $normalDeadline->format('d/m/Y H:i') }} WIB</strong></p>
@endif
<p>Batas akhir toleransi: <strong data-payment-countdown="{{ $graceDeadline->getTimestamp() }}">{{ $graceDeadline->format('d/m/Y H:i') }} WIB</strong></p>
<p class="demo-note">Perkiraan saja. Setelah tenggat normal, toleransi berlaku pada unit yang batal karena tenggat pembayaran. Server memeriksa status saat konfirmasi; muat ulang untuk status terbaru.</p>
</div>
@endif
<ol class="demo-steps">
<li>Nominal di atas mengikuti pilihan pada halaman unit. Untuk memilih nominal lain, kembali ke halaman unit dan buka lagi konfirmasi atau pindai QR baru.</li>
<li>Konfirmasi demo dikirim lewat formulir di halaman ini. Bukti boleh dikosongkan; unggah bila ada.</li>
<li>Konfirmasi menunggu verifikasi admin. Tagihan baru lunas bila pembayaran terverifikasi menutup seluruh tagihan.</li>
</ol>
@if(session('success'))
<p class="demo-success" role="status">{{ session('success') }}</p>
@else
@if($errors->any())
<div class="demo-alert" role="alert" id="demo-errors">
<strong>Konfirmasi demo belum terkirim.</strong>
<ul>
@foreach($errors->all() as $error)
<li>{{ $error }}</li>
@endforeach
</ul>
<p>Pilih ulang berkas bukti bila kamu mengunggahnya, lalu kirim kembali.</p>
</div>
@endif
@if(! $canConfirm)
<p class="demo-alert" role="status">{{ $unavailable }}</p>
@else
<form class="demo-form" data-demo-confirm method="post" action="{{ $formAction ?? route('rental.payment.demo.confirm', $reference) }}" enctype="multipart/form-data">
@csrf
<input type="hidden" name="amount" value="{{ $nominal }}">
<input type="hidden" name="unit" value="{{ $unitId }}">
<label for="demo-proof">Bukti pembayaran (opsional)</label>
<p class="demo-note" id="demo-proof-help">JPG, PNG, atau WebP; maksimal 5 MB. Boleh dikosongkan untuk demo ini.</p>
<input id="demo-proof" type="file" name="proof" accept="image/jpeg,image/png,image/webp" aria-describedby="demo-proof-help{{ $errors->has('proof') ? ' demo-errors' : '' }}" @error('proof') aria-invalid="true" @enderror>
<p><button type="submit" class="demo-submit">Kirim konfirmasi demo</button></p>
<p class="demo-note">Sesudah dikirim, pembayaran demo menunggu verifikasi admin — belum lunas. Jangan kirim ulang lewat formulir di laptop untuk pembayaran yang sama.</p>
</form>
@endif
@endif
<p class="demo-note">Jangan transfer uang sungguhan. Halaman ini hanya untuk uji lokal dan tidak terhubung ke bank, dompet digital, atau Xendit.</p>
<p><a class="demo-back" href="{{ $returnUrl }}">← {{ $unitId ? 'Kembali ke detail unit' : 'Kembali ke daftar pesanan' }}</a></p>
@guest<p class="demo-note">Untuk melihat pesanan, masuk sebagai pelanggan pemilik pesanan.</p>@endguest
</section>
</main>
@include('layouts.component._form_controls')
@include('layouts.component._ui_kit')
<script src="{{ asset('vendor/qrcodejs/qrcode.min.js') }}" defer></script>
<script src="{{ asset('js/berkah-payment-countdown.js') }}" defer></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-demo-confirm]');
    const button = form?.querySelector('button[type="submit"]');
    if (form && button) {
        // Cegah ketukan ganda selama permintaan berjalan. Validasi server dan
        // penguncian unit tetap menjadi penjaga alokasi pembayaran.
        form.addEventListener('submit', (event) => {
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }
            form.dataset.submitting = 'true';
            button.disabled = true;
            button.textContent = 'Mengirim konfirmasi…';
        });
        window.addEventListener('pageshow', () => {
            delete form.dataset.submitting;
            button.disabled = false;
            button.textContent = 'Kirim konfirmasi demo';
        });
    }
    const box = document.querySelector('[data-demo-qr]');
    if (box && window.QRCode) {
        new window.QRCode(box, {
            text: window.location.href,
            width: 220,
            height: 220,
            colorDark: '#2a1219',
            colorLight: '#ffffff',
            correctLevel: window.QRCode.CorrectLevel.M,
        });
    }
});
</script>
</body>
</html>
