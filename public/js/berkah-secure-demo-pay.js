/* UI prototipe: server adalah satu-satunya sumber izin dan nominal. */
(() => {
    document.querySelectorAll('[data-secure-demo]').forEach((root) => {
        const form = root.querySelector('[data-secure-demo-form]');
        const amount = root.querySelector('[data-secure-demo-amount]');
        const submit = root.querySelector('[data-secure-demo-submit]');
        const status = root.querySelector('[data-secure-demo-status]');
        const result = root.querySelector('[data-secure-demo-result]');
        const link = root.querySelector('[data-secure-demo-link]');
        const qr = root.querySelector('[data-secure-demo-qr]');
        const label = root.querySelector('[data-secure-demo-label]');
        if (!form || !amount || !submit || !status || !result || !link || !qr || !label) return;
        let version = 0;
        let busy = false;
        let expiryTimer = null;

        const clearResult = () => {
            if (expiryTimer !== null) window.clearTimeout(expiryTimer);
            expiryTimer = null;
            result.hidden = true;
            link.removeAttribute('href');
            qr.replaceChildren();
            label.textContent = '';
        };
        const changed = () => {
            version += 1;
            clearResult();
            status.textContent = 'Nominal berubah. Buat tautan baru; tautan lama mungkin masih berlaku sampai kedaluwarsa atau diganti.';
        };
        amount.addEventListener('input', changed);
        root.querySelectorAll('[data-secure-demo-choice]').forEach((button) => {
            button.addEventListener('click', () => {
                amount.value = button.dataset.secureDemoChoice;
                amount.dispatchEvent(new Event('input', { bubbles: true }));
            });
        });
        window.addEventListener('pageshow', (event) => {
            if (event.persisted) {
                version += 1;
                clearResult();
                status.textContent = 'Untuk memastikan status terbaru, buat tautan demo baru.';
            }
        });
        form.addEventListener('submit', async (event) => {
            // Jika fetch tidak tersedia, form POST biasa membuka halaman QR.
            if (typeof window.fetch !== 'function' || typeof window.FormData !== 'function') return;
            event.preventDefault();
            if (busy || !form.reportValidity()) return;
            let action;
            try { action = new URL(form.action, window.location.href); } catch { return; }
            if (action.origin !== window.location.origin) {
                clearResult();
                status.textContent = 'Alamat permintaan tidak sesuai. Muat ulang halaman.';
                return;
            }
            busy = true;
            submit.disabled = true;
            clearResult();
            const issuedFor = version;
            const submittedAmount = amount.value;
            status.textContent = 'Membuat tautan demo…';
            try {
                const response = await window.fetch(action.href, {
                    method: 'POST', body: new window.FormData(form), credentials: 'same-origin',
                    headers: { Accept: 'application/json' }, referrerPolicy: 'no-referrer',
                });
                if (!response.ok || response.redirected) throw new Error('request failed');
                const data = await response.json();
                if (issuedFor !== version) {
                    status.textContent = 'Nominal berubah saat tautan dibuat. Buat ulang untuk pilihan terbaru.';
                    return;
                }
                if (typeof data.url !== 'string' || !/^\/demo-aman\/[0-9a-f]{64}$/.test(data.url)
                    || data.expires_in !== 600) throw new Error('invalid response');
                const target = new URL(data.url, window.location.origin);
                if (target.origin !== window.location.origin) throw new Error('invalid origin');
                link.href = target.href;
                label.textContent = `Rp ${Number(submittedAmount).toLocaleString('id-ID')}`;
                result.hidden = false;
                try {
                    if (typeof window.QRCode !== 'function') throw new Error('QR unavailable');
                    new window.QRCode(qr, { text: target.href, width: 256, height: 256,
                        colorDark: '#2a1219', colorLight: '#ffffff', correctLevel: window.QRCode.CorrectLevel.M });
                } catch {
                    qr.textContent = 'QR tidak tersedia. Gunakan tombol untuk membuka tautan pada perangkat ini.';
                }
                status.textContent = 'Tautan demo siap. Konfirmasi tetap menunggu pemeriksaan admin.';
                expiryTimer = window.setTimeout(() => {
                    clearResult();
                    status.textContent = 'Tautan mungkin telah kedaluwarsa. Buat tautan baru.';
                }, 600000);
            } catch {
                clearResult();
                status.textContent = 'Tautan belum dapat dibuat. Periksa sesi, status pesanan, dan nominal, lalu coba lagi.';
            } finally {
                busy = false;
                submit.disabled = false;
            }
        });
    });
})();
