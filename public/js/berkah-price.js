/* ══════════════════════════════════════════════════════════════════════════
   Berkah Kreatif — harga yang mengikuti jumlah unit
   ──────────────────────────────────────────────────────────────────────────
   Satu tugas: saat jumlah unit di kartu katalog (atau di halaman detail)
   berubah, angka harga ikut berubah menjadi harga × jumlah unit — dan, bila
   tanggal sudah dipilih, dikali jumlah hari sewa.

   Tanda tangan markup (dari partial catalog/_price):
     [data-bk-price]        wadah harga
       data-unit-price      harga satu unit (angka polos, rupiah)
       data-unit-label      "hari" atau "acara"
       data-unit-days       jumlah hari sewa (1 bila tanggal belum dipilih)
       [data-bk-price-total] baris angka total
       [data-bk-price-per]   keterangan "/ hari" atau "untuk 3 hari"
       [data-bk-price-calc]  keterangan "Rp 75.000 × 2 unit" (kosong bila 1)

   Tanpa JavaScript halaman tetap benar: server sudah menulis harga satuan
   (dikali jumlah hari bila tanggal dipilih). Skrip ini hanya menambah angka
   yang hidup saat pengunjung menekan − atau +.

   Angka tidak "melompat" dengan skala atau warna: yang bergerak hanya
   digitnya, diacak ± 0,4 detik lalu mendarat (berkah-scramble.js). Pembaca
   layar tetap diberi tahu sekali di akhir lewat aria-live di markup.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
    'use strict';

    var formatter = new Intl.NumberFormat('id-ID');

    function rupiah(value) {
        return 'Rp ' + formatter.format(Math.max(0, Math.round(Number(value) || 0)));
    }

    /** Wadah terdekat yang memuat harga ini bersama pengendali jumlahnya. */
    function scopeOf(price) {
        return price.closest('[data-bk-product]')
            || price.closest('.bk-product-detail')
            || price.closest('article')
            || price.parentNode;
    }

    function qtyOf(scope) {
        var input = scope
            ? (scope.querySelector('[data-bk-qty] input[type="number"]')
                || scope.querySelector('input[name="quantity"]'))
            : null;
        if (!input) return 1;

        var min = Number(input.min) || 1;
        var max = Number(input.max) || 20;
        var value = Math.round(Number(input.value));

        if (!isFinite(value)) value = min;

        return Math.min(max, Math.max(min, value));
    }

    function paint(price) {
        var total = price.querySelector('[data-bk-price-total]');
        if (!total) return;

        var unit = Number(price.getAttribute('data-unit-price')) || 0;
        var days = Math.max(1, Number(price.getAttribute('data-unit-days')) || 1);
        /*
         * Nama variabel di sini pernah bertabrakan: `label` mula-mula berisi
         * satuan ("hari"), lalu ditimpa nilai rupiah total sebelum dipakai
         * menulis keterangan di kanan harga. Akibatnya kartu menampilkan
         * "Rp 225.000 / Rp 225.000" untuk tiga unit — angka yang sama dua kali,
         * dan satu-satunya tempat yang seharusnya menyebut satuan justru hilang.
         * Sekarang keduanya bernama sendiri: `unitLabel` (satuan) dan `amount`
         * (angka rupiah).
         */
        var unitLabel = price.getAttribute('data-unit-label') || 'hari';
        var qty = qtyOf(scopeOf(price));

        var per = price.querySelector('[data-bk-price-per]');
        var calc = price.querySelector('[data-bk-price-calc]');

        // Angka mendarat lewat efek acak singkat (berkah-scramble.js). Bila
        // skrip itu belum termuat, angka tetap berganti seketika.
        var amount = rupiah(unit * qty * days);
        if (typeof window.bkScramble === 'function') {
            window.bkScramble(total, amount);
        } else {
            total.textContent = amount;
        }

        if (per) {
            // Keterangan di kanan angka: durasi bila sewa beberapa hari,
            // selain itu satuan harga ("/ hari", "/ acara") — bukan angkanya.
            per.textContent = days > 1 ? 'untuk ' + days + ' hari' : '/ ' + unitLabel;
        }

        if (calc) {
            calc.textContent = qty > 1
                ? rupiah(unit) + ' × ' + qty + ' unit' + (days > 1 ? ' · ' + days + ' hari' : '')
                : '';
        }
    }

    function paintWithin(node) {
        if (!node || !node.querySelectorAll) return;
        node.querySelectorAll('[data-bk-price]').forEach(paint);
        // Harga bisa saja elemen yang baru disentuh itu sendiri.
        if (node.hasAttribute && node.hasAttribute('data-bk-price')) paint(node);
    }

    function paintAll() {
        document.querySelectorAll('[data-bk-price]').forEach(paint);
    }

    document.addEventListener('input', function (event) {
        var wrap = event.target.closest && event.target.closest('[data-bk-qty]');
        if (!wrap) return;
        paintWithin(scopeOf(wrap));
    });

    document.addEventListener('change', function (event) {
        var wrap = event.target.closest && event.target.closest('[data-bk-qty]');
        if (!wrap) return;
        paintWithin(scopeOf(wrap));
    });

    /* Varian warna bisa mengubah batas jumlah (stok) dan menurunkan nilai
       isian; harga menyusul lewat peristiwa input yang dikirim skrip varian. */

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', paintAll);
    } else {
        paintAll();
    }

    // Halaman yang dipulihkan dari cache peramban (tombol kembali) bisa
    // membawa nilai isian lama: gambar ulang agar angkanya cocok.
    window.addEventListener('pageshow', paintAll);
})();
