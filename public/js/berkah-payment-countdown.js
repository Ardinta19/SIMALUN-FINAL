/* Tampilan perkiraan saja; server tetap menentukan penerimaan bukti. */
(() => {
    const format = (seconds) => {
        const total = Math.max(0, Math.ceil(seconds));
        if (total === 0) return 'Waktu batas tiba — muat ulang untuk memeriksa status';
        const days = Math.floor(total / 86400);
        const hours = Math.floor((total % 86400) / 3600);
        const minutes = Math.floor((total % 3600) / 60);
        const remaining = total % 60;
        return `${days} hari ${hours} jam ${minutes} menit ${remaining} detik`;
    };

    document.querySelectorAll('[data-payment-countdowns]').forEach((root) => {
        const server = Number(root.dataset.serverTime);
        const clock = window.performance;
        if (!Number.isFinite(server) || server <= 0 || !clock || typeof clock.now !== 'function') return;
        const started = clock.now();
        const entries = Array.from(root.querySelectorAll('[data-payment-countdown]'))
            .map((element) => ({ element, deadline: Number(element.dataset.paymentCountdown) }))
            .filter(({ deadline }) => Number.isFinite(deadline) && deadline > 0);
        if (!entries.length) return;
        let timer = null;
        const update = () => {
            const estimate = server + Math.max(0, clock.now() - started) / 1000;
            let future = false;
            entries.forEach(({ element, deadline }) => {
                const left = deadline - estimate;
                element.textContent = format(left);
                if (left > 0) future = true;
            });
            if (!future && timer !== null) {
                window.clearInterval(timer);
                timer = null;
            }
        };
        update();
        if (entries.some(({ deadline }) => deadline > server)) timer = window.setInterval(update, 1000);
        // Perbarui sesudah tab kembali terlihat atau dipulihkan dari riwayat.
        document.addEventListener('visibilitychange', () => { if (!document.hidden) update(); });
        window.addEventListener('pageshow', update);
    });
})();
