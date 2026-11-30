/* ══════════════════════════════════════════════════════════════════════════
   Berkah Kreatif — angka yang "diacak" sebentar lalu mendarat
   ──────────────────────────────────────────────────────────────────────────
   Satu tugas: saat sebuah angka berubah (jumlah unit, subtotal, total
   keranjang), angkanya tidak berganti kaku — digitnya diacak ± 0,4 detik lalu
   mendarat ke nilai sebenarnya. Efeknya kecil, terasa hidup, dan tidak
   menggeser tata letak karena hanya digit yang berubah (titik, "Rp", dan
   spasi tetap) dan angkanya memakai `font-variant-numeric: tabular-nums`.

   Dua hal yang dijaga:
   1. **Pembaca layar.** Selama digit diacak, `aria-live` elemen dimatikan
      sementara supaya tidak ada puluhan pengumuman sampah. Sesudah selesai,
      `aria-live` dikembalikan LEBIH DULU, baru teks final ditulis — satu
      perubahan, satu pengumuman.
   2. **Gerak yang dikurangi.** `prefers-reduced-motion: reduce` → angka
      langsung ditulis tanpa animasi.

   Pemakaian:
     window.bkScramble(elemen, 'Rp 150.000')      // efek acak
     window.bkScramble(elemen, 'Rp 150.000', { instant: true })
   Skrip ini tidak bergantung pada pustaka apa pun dan berhenti sendiri bila
   elemen yang dicari tidak ada.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
    'use strict';

    var GLYPH = '0123456789';
    var DURATION = 420;
    var running = new WeakMap(); // elemen → id requestAnimationFrame
    var motion = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;

    function reduced() {
        return !!(motion && motion.matches);
    }

    /** Angka acak selama belum "terkunci"; karakter lain tetap apa adanya. */
    function paint(node, target, progress) {
        var locked = Math.floor(target.length * progress);
        var out = '';

        for (var i = 0; i < target.length; i += 1) {
            var char = target.charAt(i);
            if (i < locked || GLYPH.indexOf(char) === -1) {
                out += char;
            } else {
                out += GLYPH.charAt(Math.floor(Math.random() * GLYPH.length));
            }
        }

        node.textContent = out;
    }

    function settle(node, target, live) {
        running.delete(node);

        // Urutan penting: hidupkan pengumuman dulu, tulis angka sesudahnya.
        if (live && live !== 'off') node.setAttribute('aria-live', live);
        node.textContent = target;
        node.classList.remove('is-scrambling');
    }

    function scramble(node, text, options) {
        if (!node) return;

        options = options || {};

        var target = text === null || text === undefined ? '' : String(text);
        var live = node.getAttribute('aria-live');
        var frame = running.get(node);

        if (frame) window.cancelAnimationFrame(frame);

        // Angka yang tidak berubah tidak perlu berkedip: saat halaman pertama
        // digambar, semua harga dipanggil sekali dan angkanya memang sudah
        // benar — tanpa penjagaan ini seluruh daftar bergetar percuma.
        if (node.textContent === target && !options.force) {
            running.delete(node);
            node.classList.remove('is-scrambling');

            return;
        }

        // Satu digit pun tidak perlu diacak bila gerak dibatasi.
        if (reduced() || options.instant || !window.requestAnimationFrame) {
            settle(node, target, live === 'off' ? null : live);

            return;
        }

        var duration = Number(options.duration) || DURATION;
        var started = 0;

        if (live && live !== 'off') node.setAttribute('aria-live', 'off');
        node.classList.add('is-scrambling');

        function step(now) {
            if (!started) started = now;

            var progress = Math.min(1, (now - started) / duration);
            var eased = 1 - Math.pow(1 - progress, 3);

            if (progress < 1) {
                paint(node, target, eased);
                running.set(node, window.requestAnimationFrame(step));

                return;
            }

            settle(node, target, live);
        }

        paint(node, target, 0);
        running.set(node, window.requestAnimationFrame(step));
    }

    window.bkScramble = scramble;
})();
