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
    // Simpan nilai akhir dan aria-live awal agar pembaruan berturut-turut,
    // pergantian preferensi gerak, atau halaman disembunyikan bisa dipulihkan.
    var running = new Map(); // elemen → { frame, target, live }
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
        if (live && live !== 'off' && node.getAttribute('aria-live') === 'off') node.setAttribute('aria-live', live);
        node.textContent = target;
        node.classList.remove('is-scrambling');
    }

    function scramble(node, text, options) {
        if (!node) return;

        options = options || {};

        var target = text === null || text === undefined ? '' : String(text);
        var previous = running.get(node);
        var currentLive = node.getAttribute('aria-live');
        // Nilai "off" mungkin dipasang oleh animasi sebelumnya, bukan nilai
        // asli. Simpan nilai awalnya sampai pembaruan terakhir selesai.
        var live = previous && currentLive === 'off' ? previous.live : currentLive;

        if (previous && previous.frame !== null && window.cancelAnimationFrame) {
            window.cancelAnimationFrame(previous.frame);
        }

        // Angka yang tidak berubah tidak perlu berkedip: saat halaman pertama
        // digambar, semua harga dipanggil sekali dan angkanya memang sudah
        // benar — tanpa penjagaan ini seluruh daftar bergetar percuma.
        if (node.textContent === target && !options.force) {
            if (previous) settle(node, target, live);
            else node.classList.remove('is-scrambling');

            return;
        }

        // Satu digit pun tidak perlu diacak bila gerak dibatasi.
        if (reduced() || options.instant || document.hidden || !window.requestAnimationFrame) {
            settle(node, target, live === 'off' ? null : live);

            return;
        }

        var duration = Number(options.duration);
        if (!Number.isFinite(duration) || duration <= 0) duration = DURATION;
        var started = null;
        var animation = { frame: null, target: target, live: live };
        running.set(node, animation);

        if (live && live !== 'off') node.setAttribute('aria-live', 'off');
        node.classList.add('is-scrambling');

        function step(now) {
            // Callback yang sudah terjadwal tidak boleh menimpa nilai baru.
            if (running.get(node) !== animation) return;
            if (started === null) started = now;

            var progress = Math.min(1, Math.max(0, (now - started) / duration));
            var eased = 1 - Math.pow(1 - progress, 3);

            if (progress < 1) {
                paint(node, target, eased);
                animation.frame = window.requestAnimationFrame(step);

                return;
            }

            settle(node, target, live);
        }

        paint(node, target, 0);
        animation.frame = window.requestAnimationFrame(step);
    }

    function settleAll() {
        running.forEach(function (animation, node) {
            if (animation.frame !== null && window.cancelAnimationFrame) {
                window.cancelAnimationFrame(animation.frame);
            }
            settle(node, animation.target, animation.live);
        });
    }

    // Jangan tinggalkan angka acak saat halaman masuk bfcache atau saat
    // pengguna baru mengaktifkan preferensi gerak dikurangi.
    window.addEventListener('pagehide', settleAll);
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) settleAll();
    });
    if (motion && motion.addEventListener) {
        motion.addEventListener('change', function () { if (reduced()) settleAll(); });
    } else if (motion && motion.addListener) {
        motion.addListener(function () { if (reduced()) settleAll(); });
    }

    window.bkScramble = scramble;
})();
