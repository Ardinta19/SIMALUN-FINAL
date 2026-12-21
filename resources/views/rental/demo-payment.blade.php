<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Pembayaran demo · Berkah Kreatif</title>
<meta name="description" content="Lembar pembayaran demo Berkah Kreatif: referensi pesanan dan nominal demo. Bukan pembayaran sungguhan.">
<meta name="robots" content="noindex">
<style>
:root{--wine:#85092d;--ink:#321d24;--line:#eadbd6;--paper:#fffaf6}
*{box-sizing:border-box}
body{margin:0;background:#fbf6ef;color:var(--ink);font-family:'Plus Jakarta Sans',sans-serif}
main{max-width:560px;margin:0 auto;padding:24px 16px 48px}
.demo-card{background:#fff;border:2px dashed var(--wine);border-radius:20px;padding:24px 20px;text-align:center}
.demo-badge{display:inline-block;padding:3px 12px;border-radius:999px;background:var(--wine);color:#fff;font-size:.875rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase}
.demo-card h1{font-size:1.5rem;line-height:1.3;margin:16px 0 8px}
.demo-card p{line-height:1.6;margin:8px 0}
.demo-nominal{font-size:2rem;font-weight:800;color:var(--wine);margin:16px 0 4px}
.demo-qr{background:#fff;padding:8px}
.demo-qr canvas,.demo-qr img{display:block;width:min(220px,100%);height:auto;margin:8px auto}
.demo-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:20px 0;text-align:left}
.demo-choice{border:1px solid var(--line);border-radius:14px;padding:14px;background:var(--paper)}
.demo-choice.is-chosen{border:2px solid var(--wine)}
.demo-choice strong{display:block;font-size:1.125rem;margin-top:4px}
.demo-choice .demo-tag{display:inline-block;margin-top:8px;padding:2px 8px;border-radius:999px;background:var(--wine);color:#fff;font-size:.875rem;font-weight:700}
.demo-steps{text-align:left;margin:20px 0;padding-left:1.4em;line-height:1.6}
.demo-steps li+li{margin-top:8px}
.demo-copy{border:0;border-radius:12px;background:var(--wine);color:#fff;font:inherit;font-weight:800;padding:12px 20px;cursor:pointer;min-height:44px}
.demo-copy:focus-visible{outline:3px solid #bc5b75;outline-offset:2px}
.demo-note{color:#806975;font-size:.875rem}
@media (max-width:480px){.demo-grid{grid-template-columns:1fr}.demo-nominal{font-size:1.75rem}}
</style>
</head>
<body>
<main>
<section class="demo-card" aria-label="Pembayaran demo">
<p><span class="demo-badge">Demo lokal</span></p>
<h1>QRIS Demo — Bukan pembayaran sungguhan</h1>
<p>Merchant demo: Berkah Kreatif</p>
<p>Referensi pesanan demo: <strong>{{ $reference }}</strong></p>
<div class="demo-qr" data-demo-qr></div>
@if($nominal !== null)
<p>Nominal demo pada QR</p>
<p class="demo-nominal">Rp {{ number_format($nominal, 0, ',', '.') }}</p>
@endif
@if($dp !== null || $sisa !== null)
<div class="demo-grid">
@if($dp !== null)
<div class="demo-choice {{ $nominal === $dp ? 'is-chosen' : '' }}"><span>DP minimum</span><strong>Rp {{ number_format($dp, 0, ',', '.') }}</strong>@if($nominal === $dp)<span class="demo-tag">Dipilih dari QR</span>@endif</div>
@endif
@if($sisa !== null)
<div class="demo-choice {{ $nominal === $sisa ? 'is-chosen' : '' }}"><span>Pelunasan sisa</span><strong>Rp {{ number_format($sisa, 0, ',', '.') }}</strong>@if($nominal === $sisa)<span class="demo-tag">Dipilih dari QR</span>@endif</div>
@endif
</div>
@endif
@if($tagihan !== null)
<p>Total tagihan demo: <strong>Rp {{ number_format($tagihan, 0, ',', '.') }}</strong></p>
@endif
<ol class="demo-steps">
<li>Nominal di atas adalah nominal demo yang terpilih saat QR dipindai. Samakan dengan nominal pada formulir Kirim bukti di halaman unit.</li>
<li>Pembayaran demo dicatat lewat formulir tersebut, lalu admin memeriksa buktinya.</li>
<li>Pembayaran baru dinyatakan lunas setelah admin memverifikasi bukti.</li>
</ol>
@if($nominal !== null)
<p><button type="button" class="demo-copy" data-demo-copy="{{ $nominal }}">Salin nominal demo</button></p>
@endif
<p class="demo-note">Jangan transfer uang sungguhan. Halaman ini hanya tampilan demo dan tidak terhubung ke bank, dompet digital, atau Xendit.</p>
</section>
</main>
<script src="{{ asset('vendor/qrcodejs/qrcode.min.js') }}" defer></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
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
    document.querySelectorAll('[data-demo-copy]').forEach((button) => {
        button.addEventListener('click', async () => {
            const nominal = button.dataset.demoCopy;
            try {
                await navigator.clipboard.writeText(nominal);
                button.textContent = 'Nominal tersalin';
            } catch (error) {
                button.textContent = 'Nominal: ' + nominal;
            }
        });
    });
});
</script>
</body>
</html>
