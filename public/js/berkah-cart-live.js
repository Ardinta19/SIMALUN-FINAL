/* Keranjang diperbarui dari respons server tanpa muat ulang otomatis. */
(function () {
    'use strict';

    var busy = false;
    var failed = false;

    function rupiah(value) {
        return 'Rp ' + Math.max(0, Math.round(Number(value) || 0)).toLocaleString('id-ID');
    }

    function write(node, text) {
        if (!node) return;
        if (typeof window.bkScramble === 'function') window.bkScramble(node, text);
        else node.textContent = text;
    }

    function rowFor(key) {
        var rows = document.querySelectorAll('[data-cart-group]');
        for (var i = 0; i < rows.length; i += 1) {
            if (rows[i].getAttribute('data-cart-group') === key) return rows[i];
        }
        return null;
    }

    function valid(payload) {
        return payload && payload.ok === true && typeof payload.target === 'string'
            && Number.isInteger(payload.count) && payload.count >= 0
            && Number.isFinite(payload.total) && payload.total >= 0
            && Array.isArray(payload.groups) && payload.groups.every(function (group) {
                return group && typeof group.key === 'string' && Number.isInteger(group.count)
                    && group.count > 0 && Number.isFinite(group.subtotal) && group.subtotal >= 0;
            });
    }

    function apply(payload) {
        if (!valid(payload)) throw new Error('Respons keranjang tidak lengkap');
        var seen = Object.create(null);
        var count = 0;
        payload.groups.forEach(function (group) {
            // Tab lain mungkin menambahkan kelompok yang belum ada di halaman.
            // Jangan tampilkan keranjang parsial seolah-olah sudah lengkap.
            if (seen[group.key] || !rowFor(group.key)) throw new Error('Keranjang berubah di tab lain');
            seen[group.key] = true;
            count += group.count;
        });
        if (count !== payload.count) throw new Error('Jumlah keranjang tidak cocok');

        write(document.querySelector('[data-cart-total]'), payload.total_label || rupiah(payload.total));
        write(document.querySelector('[data-cart-total-count]'), payload.count + ' unit');
        write(document.querySelector('[data-cart-summary-count]'), payload.count + ' unit');

        payload.groups.forEach(function (group) {
            var row = rowFor(group.key);
            if (!row) return;
            write(row.querySelector('[data-cart-count]'), String(group.count));
            write(row.querySelector('[data-cart-subtotal]'), rupiah(group.subtotal));
            var add = row.querySelector('[data-cart-add]');
            var stock = row.getAttribute('data-cart-stock');
            if (add && stock !== null) add.disabled = group.count >= Number(stock);
        });

        // Kelompok yang sudah habis tidak lagi dikirim di daftar groups,
        // termasuk bila dihapus dari tab lain sebelum respons ini diterima.
        document.querySelectorAll('[data-cart-group]').forEach(function (row) {
            if (!seen[row.getAttribute('data-cart-group')]) row.remove();
        });

        // Tautan WhatsApp memuat daftar lama; jangan kirim informasi yang basi.
        var whatsapp = document.querySelector('[data-cart-whatsapp]');
        if (whatsapp) whatsapp.hidden = true;

        if (payload.count === 0) {
            var shell = document.querySelector('.cart-shell');
            var empty = document.querySelector('[data-cart-empty]');
            if (shell) shell.hidden = true;
            if (empty) empty.hidden = false;
        }
    }

    function showFailure(message) {
        var box = document.querySelector('[data-cart-error]');
        var text = document.querySelector('[data-cart-error-message]');
        if (text) text.textContent = message || 'Perubahan keranjang belum dapat dipastikan. Segarkan keranjang sebelum mencoba lagi.';
        if (box) box.hidden = false;
    }

    function submitLive(form) {
        if (busy || failed) return;
        busy = true;
        var data = new FormData(form);
        var buttons = Array.prototype.slice.call(document.querySelectorAll('form[data-cart-live] button'));
        var previous = buttons.map(function (button) { return button.disabled; });
        buttons.forEach(function (button) { button.disabled = true; });
        form.setAttribute('aria-busy', 'true');

        window.fetch(form.action, {
            method: 'POST', body: data, credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            if (!response.ok) throw new Error('Permintaan gagal');
            return response.json();
        }).then(function (payload) {
            // Kembalikan keadaan awal sebelum menerapkan batas stok yang baru.
            buttons.forEach(function (button, i) { button.disabled = previous[i]; });
            apply(payload);
        }).catch(function () {
            // Kegagalan jaringan bisa terjadi setelah server menyimpan data.
            // Jangan kirim ulang otomatis atau menganggap status terakhir pasti.
            failed = true;
            buttons.forEach(function (button) { button.disabled = true; });
            showFailure();
        }).then(function () {
            busy = false;
            form.removeAttribute('aria-busy');
        });
    }

    document.addEventListener('submit', function (event) {
        var form = event.target.closest && event.target.closest('form[data-cart-live]');
        if (!form || !window.fetch || !window.FormData) return;
        event.preventDefault();
        submitLive(form);
    });
})();
