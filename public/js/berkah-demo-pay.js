/*
 * QR pembayaran demo lokal yang mengikuti nominal.
 *
 * QR statis bawaan tidak pernah berubah, padahal pelanggan memilih nominal
 * (DP minimum, pelunasan penuh, atau nominal lain) pada formulir di bawah
 * lembar ini. Skrip ini menggambar ulang QR demo setiap kali nominal berubah
 * sehingga isi QR selalu menyebut referensi pesanan + nominal yang sedang
 * dipilih. Isinya tetap bukan pembayaran sungguhan: tidak ada verifikasi
 * otomatis, dan uang hanya "lunas" sesudah admin memverifikasi konfirmasi
 * dari halaman demo atau bukti pada formulir Kirim bukti.
 */
(() => {
    const formatRupiah = (value) => {
        const amount = Math.max(0, Math.trunc(Number(value) || 0));
        return String(amount).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    };

    const parseAmount = (value) => {
        const amount = Math.trunc(Number(value));

        return Number.isFinite(amount) && amount > 0 ? amount : null;
    };

    const buildText = ({ reference, amount }) => [
        'SIBERKAH DEMO - BUKAN PEMBAYARAN SUNGGUHAN',
        'Merchant demo: Berkah Kreatif',
        `Referensi pesanan demo: ${reference || '-'}`,
        `Nominal demo: Rp ${formatRupiah(amount)}`,
        'Kode ini hanya menampilkan petunjuk demo. Pembayaran demo dicatat lewat konfirmasi pada halaman demo atau formulir Kirim bukti pada halaman unit, lalu diverifikasi admin. Jangan transfer uang sungguhan.',
    ].join('\n');

    /*
     * Isi QR sekarang tautan, bukan teks: kamera HP menawarkan membuka
     * tautan itu sebagai halaman berpenampilan penuh (bukan blok teks).
     * Tautannya menunjuk alamat situs yang sedang aktif (`APP_URL` server),
     * jadi agar bisa dibuka dari jaringan mana pun alamat itu harus alamat
     * publik/tunnel yang sedang berjalan — bukan localhost. Halaman tujuan
     * menampilkan referensi dan nominal tanpa login, lalu pelanggan dapat
     * mengirim konfirmasi demo dari sana; hasilnya tetap menunggu
     * verifikasi admin. Parameter unit membawa unit yang dimaksud agar
     * konfirmasi dari HP tercatat ke unit yang benar.
     */
    const buildUrl = ({ base, reference, unit, amount, payable, dp, remaining }) => {
        const root = String(base || '').replace(/\/+$/, '');
        const params = new URLSearchParams();
        if (parseAmount(amount)) params.set('nominal', String(parseAmount(amount)));
        if (parseAmount(payable)) params.set('tagihan', String(parseAmount(payable)));
        if (parseAmount(dp)) params.set('dp', String(parseAmount(dp)));
        if (parseAmount(remaining)) params.set('sisa', String(parseAmount(remaining)));
        if (parseAmount(unit)) params.set('unit', String(parseAmount(unit)));

        return `${root}/pembayaran-demo/${encodeURIComponent(reference || '-')}${params.toString() ? `?${params}` : ''}`;
    };

    const api = { buildText, buildUrl, formatRupiah, parseAmount };

    if (typeof window !== 'undefined') {
        window.BerkahDemoPay = api;
    }
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }

    if (typeof document === 'undefined') {
        return;
    }

    document.querySelectorAll('[data-demo-pay]').forEach((root) => {
        const qrBox = root.querySelector('[data-demo-qr]');
        const label = root.querySelector('[data-demo-amount-label]');
        const direct = root.querySelector('[data-demo-direct]');
        const amountInput = document.getElementById('payment-amount');
        const reference = root.dataset.demoReference || '';
        const remaining = parseAmount(root.dataset.demoRemaining)
            || parseAmount(root.dataset.demoPayable)
            || 0;
        let current = parseAmount(amountInput && amountInput.value) || remaining;
        let renderedFor = null;

        const render = () => {
            const amount = parseAmount(current) || remaining;
            if (label) {
                label.textContent = `Rp ${formatRupiah(amount)}`;
            }
            root.querySelectorAll('[data-demo-amount]').forEach((button) => {
                const active = parseAmount(button.dataset.demoAmount) === amount;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            // Tautan langsung dan QR memakai payload yang sama. Perbarui
            // tautan lebih dulu agar tetap bekerja bila pustaka QR gagal.
            const url = root.dataset.demoBase ? buildUrl({
                base: root.dataset.demoBase,
                reference,
                unit: parseAmount(root.dataset.demoUnit),
                amount,
                payable: parseAmount(root.dataset.demoPayable),
                dp: parseAmount(root.dataset.demoDp),
                remaining: parseAmount(root.dataset.demoRemaining),
            }) : null;
            if (direct && url) direct.href = url;

            if (!qrBox || typeof window.QRCode === 'undefined' || renderedFor === amount) {
                return;
            }
            renderedFor = amount;
            qrBox.innerHTML = '';
            new window.QRCode(qrBox, {
                text: url || buildText({ reference, amount }),
                width: 256,
                height: 256,
                colorDark: '#2a1219',
                colorLight: '#ffffff',
                correctLevel: window.QRCode.CorrectLevel.M,
            });
        };

        root.querySelectorAll('[data-demo-amount]').forEach((button) => {
            button.addEventListener('click', () => {
                const amount = parseAmount(button.dataset.demoAmount);
                if (amount === null) {
                    return;
                }
                current = amount;
                if (amountInput) {
                    amountInput.value = String(amount);
                    amountInput.dispatchEvent(new Event('input', { bubbles: true }));
                }
                render();
            });
        });

        if (amountInput) {
            amountInput.addEventListener('input', () => {
                const amount = parseAmount(amountInput.value);
                if (amount !== null) {
                    current = amount;
                    render();
                }
            });
        }

        window.addEventListener('pageshow', () => {
            const restored = parseAmount(amountInput && amountInput.value);
            if (restored !== null) current = restored;
            render();
        });
        render();
    });
})();
