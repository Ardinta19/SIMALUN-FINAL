/*
 * QR pembayaran demo lokal yang mengikuti nominal.
 *
 * QR statis bawaan tidak pernah berubah, padahal pelanggan memilih nominal
 * (DP minimum, pelunasan penuh, atau nominal lain) pada formulir di bawah
 * lembar ini. Skrip ini menggambar ulang QR demo setiap kali nominal berubah
 * sehingga isi QR selalu menyebut referensi pesanan + nominal yang sedang
 * dipilih. Isinya tetap teks petunjuk demo: tidak ada pembayaran sungguhan,
 * tidak ada verifikasi otomatis, dan uang hanya "lunas" sesudah admin
 * memverifikasi bukti pada formulir Kirim bukti.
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
        'Kode ini hanya menampilkan petunjuk demo. Pembayaran demo dicatat lewat formulir Kirim bukti pada halaman unit dan diverifikasi admin. Jangan transfer uang sungguhan.',
    ].join('\n');

    const api = { buildText, formatRupiah, parseAmount };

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
        const amountInput = document.getElementById('payment-amount');
        const reference = root.dataset.demoReference || '';
        const remaining = parseAmount(root.dataset.demoRemaining)
            || parseAmount(root.dataset.demoPayable)
            || 0;
        let current = remaining;
        let renderedFor = null;

        if (!qrBox) {
            return;
        }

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

            if (typeof window.QRCode === 'undefined' || renderedFor === amount) {
                return;
            }
            renderedFor = amount;
            qrBox.innerHTML = '';
            new window.QRCode(qrBox, {
                text: buildText({ reference, amount }),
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

        render();
    });
})();
