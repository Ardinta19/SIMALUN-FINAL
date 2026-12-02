/* ══════════════════════════════════════════════════════════════════════════
   Berkah Kreatif — varian warna, galeri foto, dan batas jumlah unit
   ──────────────────────────────────────────────────────────────────────────
   Satu tugas: pemilih warna ([data-bk-variants]).

   1. Klik satu swatch → cincin aktif, nilai `input[name="variant_id"]` di
      formulir keranjang, label "Warna: …", foto besar, deretan foto, dan
      batas jumlah unit ikut berganti.
   2. Di peramban bermouse (hover + pointer presisi), menahan kursor atau
      memfokuskan swatch menampilkan pratinjau foto warna itu tanpa mengubah
      pilihan; saat kursor pergi, foto kembali ke warna yang benar-benar
      dipilih. Di layar sentuh tidak ada pratinjau: ketukan langsung memilih.

   Foto ditentukan server lewat atribut, bukan disusun ulang di sini:
   `data-variant-cover` = foto utama warna itu (galeri → foto varian lama →
   foto papan), `data-bk-photo` = deretan foto pada galeri halaman detail,
   `data-photo-variant` = warna pemilik foto (`''` berarti berlaku untuk semua
   warna). Tanpa JavaScript semuanya sudah diisi server, jadi formulir tetap
   bisa dikirim.

   Harga TIDAK berubah antarvarians (keputusan pemilik usaha): varian hanya
   menentukan warna, stok, dan foto.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
    'use strict';

    /** Wadah yang memuat satu pemilih warna beserta formulir & pratinjaunya. */
    function scopeOf(picker) {
        return picker.closest('[data-bk-product]')
            || picker.closest('.bk-product-detail')
            || picker.closest('form')
            || picker.parentNode;
    }

    function qtyInput(scope) {
        var wrap = scope.querySelector('[data-bk-qty]');

        return wrap ? wrap.querySelector('input[type="number"]') : null;
    }

    function setStockLimit(scope, stock) {
        var input = qtyInput(scope);
        if (!input) return;

        var limit = Math.max(1, Math.min(20, Number(stock) || 0));
        input.setAttribute('max', String(limit));
        if (Number(input.value) > limit) input.value = String(limit);
        // Beri tahu pengendali jumlah di UI kit supaya tombol +/− ikut
        // menonaktifkan diri pada batas yang baru.
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    /** Peramban ini punya kursor yang bisa berhenti di atas swatch? */
    function bisaPratinjau() {
        return !!(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches);
    }

    function initPicker(picker) {
        if (picker.getAttribute('data-bk-ready') === '1') return;
        picker.setAttribute('data-bk-ready', '1');

        var scope = scopeOf(picker);
        // Di kartu maupun detail ada formulir lain (suka, periksa tanggal).
        // Jangan sampai pilihan warna ditulis ke formulir yang salah.
        var form = scope.querySelector('form[data-bk-cart-form]');
        var hidden = form ? form.querySelector('input[name="variant_id"]') : null;
        var label = scope.querySelector('[data-bk-variant-label]');
        var image = scope.querySelector('[data-bk-preview-img]');
        var placeholder = scope.querySelector('[data-bk-preview-placeholder]');
        var buttons = Array.prototype.slice.call(picker.querySelectorAll('[data-variant-id]'));
        // Deretan foto galeri (halaman detail). Di kartu katalog daftar ini
        // kosong dan semuanya berjalan lewat `data-variant-cover`.
        var photos = Array.prototype.slice.call(scope.querySelectorAll('[data-bk-photo]'));
        // Foto papan dipakai lagi saat warna tanpa foto dipilih.
        var defaultPhoto = image ? image.getAttribute('src') : '';
        var defaultAlt = image ? image.getAttribute('alt') : '';
        var hover = bisaPratinjau();
        var aktif = null;

        if (!buttons.length) return;

        /** Foto galeri milik satu warna (null bila tidak ada). */
        function fotoKhusus(id) {
            for (var i = 0; i < photos.length; i++) {
                if ((photos[i].getAttribute('data-photo-variant') || '') === String(id)) return photos[i];
            }

            return null;
        }

        /** Foto umum: berlaku untuk semua warna. */
        function fotoUmum() {
            for (var i = 0; i < photos.length; i++) {
                if ((photos[i].getAttribute('data-photo-variant') || '') === '') return photos[i];
            }

            return null;
        }

        /** Tandai satu foto kecil sebagai foto yang sedang tampil. */
        function tandaiFoto(photo) {
            photos.forEach(function (other) {
                var pilih = other === photo;
                other.classList.toggle('is-active', pilih);
                other.setAttribute('aria-current', pilih ? 'true' : 'false');
            });
        }

        /** Sembunyikan foto milik warna lain; foto umum selalu tampil. */
        function saringFoto(id) {
            if (!photos.length) return;
            photos.forEach(function (photo) {
                var pemilik = photo.getAttribute('data-photo-variant') || '';
                photo.hidden = !(pemilik === '' || pemilik === String(id));
            });
        }

        /**
         * Foto besar untuk satu warna.
         *
         * Sumbernya `data-variant-cover` — server yang sudah memutuskan
         * urutannya (foto khusus warna → foto varian lama → foto umum → foto
         * papan). Foto kecil yang sedang tampil hanya ditandai bila alamatnya
         * memang sama dengan pilihan server, jadi tanda `aria-current` tidak
         * pernah menunjuk foto yang berbeda dari yang terlihat.
         */
        function terapkan(button, id) {
            var cover = button ? (button.getAttribute('data-variant-cover') || button.getAttribute('data-variant-image') || '') : '';
            var photo = fotoKhusus(id) || fotoUmum();
            if (!cover && photo) cover = photo.getAttribute('data-photo-src') || '';
            if (!cover) cover = defaultPhoto;

            if (image && cover) image.src = cover;

            var altFoto = photo && photo.getAttribute('data-photo-src') === cover ? photo.getAttribute('data-photo-alt') : '';
            var altWarna = button ? button.getAttribute('data-variant-alt') : '';
            if (image) image.alt = altFoto || altWarna || defaultAlt;

            tandaiFoto(photo && photo.getAttribute('data-photo-src') === cover ? photo : null);
        }

        function select(button) {
            if (!button || button.disabled) return;

            buttons.forEach(function (other) {
                var pilih = other === button;
                other.classList.toggle('is-active', pilih);
                other.setAttribute('aria-pressed', pilih ? 'true' : 'false');
            });

            var id = button.getAttribute('data-variant-id') || '';
            var name = button.getAttribute('data-variant-name') || '';
            var color = button.getAttribute('data-variant-color') || '';
            var stock = button.getAttribute('data-variant-stock') || '0';

            aktif = button;
            if (hidden) hidden.value = id;
            if (label) label.textContent = 'Warna: ' + name;
            if (placeholder) placeholder.style.setProperty('--bk-swatch', color);

            saringFoto(id);
            terapkan(button, id);
            setStockLimit(scope, stock);
        }

        /**
         * Pratinjau saat kursor berhenti atau swatch difokuskan: hanya foto
         * besar yang berganti, pilihan (`variant_id`, harga, batas stok) tidak.
         */
        function pratinjau(button) {
            if (!image || !button || button.disabled) return;
            if (aktif === button) return;

            var src = button.getAttribute('data-variant-cover') || button.getAttribute('data-variant-image') || '';
            if (!src) return;

            image.src = src;
            var alt = button.getAttribute('data-variant-alt');
            if (alt) image.alt = alt;
        }

        /** Kembali ke foto warna yang benar-benar dipilih. */
        function pulihkan() {
            if (aktif) {
                terapkan(aktif, aktif.getAttribute('data-variant-id') || '');
            } else if (image && defaultPhoto) {
                image.src = defaultPhoto;
                if (defaultAlt) image.alt = defaultAlt;
            }
        }

        picker.addEventListener('click', function (event) {
            var button = event.target.closest && event.target.closest('[data-variant-id]');
            if (button && picker.contains(button)) select(button);
        });

        if (hover) {
            picker.addEventListener('mouseover', function (event) {
                var button = event.target.closest && event.target.closest('[data-variant-id]');
                if (button && picker.contains(button)) pratinjau(button);
            });
            picker.addEventListener('mouseleave', pulihkan);
            picker.addEventListener('focusin', function (event) {
                var button = event.target.closest && event.target.closest('[data-variant-id]');
                if (button && picker.contains(button)) pratinjau(button);
            });
            picker.addEventListener('focusout', function (event) {
                if (!picker.contains(event.relatedTarget)) pulihkan();
            });
        }

        // Deretan foto: klik satu foto kecil mengganti foto besar.
        photos.forEach(function (photo) {
            photo.addEventListener('click', function () {
                if (!image) return;
                var src = photo.getAttribute('data-photo-src');
                if (src) image.src = src;
                var alt = photo.getAttribute('data-photo-alt');
                if (alt) image.alt = alt;
                tandaiFoto(photo);
            });
        });

        // Tombol panah kiri/kanan berpindah antars watch; ini pola pemilih
        // warna yang lazim dan jauh lebih cepat daripada Tab satu per satu.
        picker.addEventListener('keydown', function (event) {
            if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
            var current = document.activeElement;
            var index = buttons.indexOf(current);
            if (index < 0) return;
            event.preventDefault();
            var direction = event.key === 'ArrowRight' ? 1 : -1;
            for (var step = 1; step <= buttons.length; step++) {
                var next = buttons[(index + direction * step + buttons.length * step) % buttons.length];
                if (!next.disabled) { next.focus(); select(next); break; }
            }
        });

        var active = picker.querySelector('[aria-pressed="true"]:not([disabled])')
            || buttons.filter(function (button) { return !button.disabled; })[0];
        if (active) select(active);
    }

    function initAll() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-bk-variants]'), initPicker);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }

    // Kartu pratinjau beranda disisipkan setelah DOMContentLoaded.
    document.addEventListener('bk:content-updated', initAll);
    window.BkVariants = { refresh: initAll };
})();
