/* ══════════════════════════════════════════════════════════════════════════
   Berkah Kreatif — kotak pencarian dengan saran

   Empat hal yang dikerjakan berkas ini, semuanya di atas pencarian biasa yang
   tetap bekerja tanpa JavaScript:

     1. tiga pencarian katalog terakhir (localStorage) ditampilkan saat kotak
        kosong; pencarian pesanan tidak disimpan demi privasi;
     2. saran muncul saat mengetik (jeda 220 ms, minimal dua huruf), diambil
        dari /cari/saran sesuai cakupan kotaknya;
     3. tombol panah atas/bawah + Enter untuk memilih saran tanpa melepas
        papan ketik, Escape menutup;
     4. teks "Mungkin maksudmu" dipakai bila server menemukan kata yang lebih
        dekat — salah ketik tidak langsung berakhir di halaman kosong.

   Semua teks dimasukkan lewat textContent, bukan innerHTML: isi saran berasal
   dari database, dan nama papan boleh mengandung karakter apa pun.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
    'use strict';

    var RECENT_KEY = 'bk-search-recent:';
    var MAKS_TERAKHIR = 3;
    var JEDA = 220;

    // Bersihkan jejak yang tersimpan oleh versi lama saat skrip berikutnya dimuat.
    try {
        window.localStorage.removeItem(RECENT_KEY + 'pesanan');
        window.localStorage.removeItem(RECENT_KEY + 'admin');
    } catch (error) { /* storage tidak tersedia */ }

    function bacaTerakhir(kunci) {
        try {
            var isi = JSON.parse(window.localStorage.getItem(RECENT_KEY + kunci) || '[]');
            return Array.isArray(isi) ? isi.filter(function (t) { return typeof t === 'string' && t !== ''; }).slice(0, MAKS_TERAKHIR) : [];
        } catch (error) {
            return [];
        }
    }

    function simpanTerakhir(kunci, kata) {
        var kataBersih = String(kata || '').trim();
        if (kataBersih === '') return;
        var daftar = bacaTerakhir(kunci).filter(function (t) {
            return t.toLowerCase() !== kataBersih.toLowerCase();
        });
        daftar.unshift(kataBersih);
        try {
            window.localStorage.setItem(RECENT_KEY + kunci, JSON.stringify(daftar.slice(0, MAKS_TERAKHIR)));
        } catch (error) { /* penyimpanan penuh atau mode privat: abaikan */ }
    }

    function buat(tag, kelas, teks) {
        var el = document.createElement(tag);
        if (kelas) el.className = kelas;
        if (teks != null) el.textContent = teks;
        return el;
    }

    function init(akar) {
        if (!akar || akar.getAttribute('data-bk-search-ready') === '1') return;
        akar.setAttribute('data-bk-search-ready', '1');

        var input = akar.querySelector('[data-bk-search-input]');
        var panel = akar.querySelector('[data-bk-search-panel]');
        var form = akar.closest('form');
        if (!input || !panel) return;

        var url = akar.getAttribute('data-bk-search-url') || '';
        var cakupan = akar.getAttribute('data-bk-search-scope') || 'katalog';
        var kunciSimpan = akar.getAttribute('data-bk-search-key') || cakupan;
        var simpanRiwayat = cakupan === 'katalog' && kunciSimpan === 'katalog';
        var timer = null;
        var blurTimer = null;
        var urutan = -1;
        var opsi = [];
        var permintaan = 0;

        function batalkanSaran() {
            permintaan += 1;
            if (timer) window.clearTimeout(timer);
            timer = null;
        }

        function tutup() {
            panel.hidden = true;
            panel.textContent = '';
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            urutan = -1;
            opsi = [];
        }

        function buka() {
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        function pilih(nilai) {
            batalkanSaran();
            input.value = nilai;
            tutup();
            if (form) {
                if (typeof form.requestSubmit === 'function') form.requestSubmit();
                else form.submit();
            }
        }

        function sorot(baru) {
            if (opsi.length === 0) return;
            if (urutan >= 0 && opsi[urutan]) {
                opsi[urutan].setAttribute('aria-selected', 'false');
                opsi[urutan].classList.remove('is-active');
            }
            urutan = (baru + opsi.length) % opsi.length;
            var aktif = opsi[urutan];
            aktif.setAttribute('aria-selected', 'true');
            aktif.classList.add('is-active');
            input.setAttribute('aria-activedescendant', aktif.id);
            if (aktif.scrollIntoView) aktif.scrollIntoView({ block: 'nearest' });
        }

        function judul(teks) {
            panel.appendChild(buat('p', 'bk-search__heading', teks));
        }

        function tombolTerakhir(kata) {
            var tombol = buat('button', 'bk-search__chip', kata);
            tombol.type = 'button';
            tombol.addEventListener('click', function () { pilih(kata); });
            return tombol;
        }

        function tampilkanTerakhir() {
            panel.textContent = '';
            var terakhir = simpanRiwayat ? bacaTerakhir(kunciSimpan) : [];
            opsi = [];

            /*
             * Tanpa riwayat, panel dibiarkan tertutup.
             *
             * Dulu panel dibuka hanya untuk menulis "Mulai mengetik untuk
             * melihat saran". Tampaknya membantu, tetapi pada lembar filter
             * (yang langsung memfokuskan kolom ini saat dibuka) hasilnya kotak
             * kosong selebar formulir yang menutupi label "Kategori" di
             * bawahnya. Kotak kosong bukan saran — jadi tidak ditampilkan.
             */
            if (terakhir.length === 0) {
                tutup();
                return;
            }

            judul('Pencarian terakhir');
            var baris = buat('div', 'bk-search__chips');
            terakhir.forEach(function (kata) { baris.appendChild(tombolTerakhir(kata)); });
            panel.appendChild(baris);
            buka();
        }

        function tampilkanSaran(data) {
            panel.textContent = '';
            opsi = [];

            var saran = data && Array.isArray(data.saran) ? data.saran : [];
            var koreksi = data && typeof data.koreksi === 'string' ? data.koreksi : '';

            if (koreksi) {
                var usul = buat('button', 'bk-search__item bk-search__item--koreksi');
                usul.type = 'button';
                usul.appendChild(buat('strong', null, 'Mungkin maksudmu: ' + koreksi));
                usul.appendChild(buat('span', 'bk-search__meta', 'Tekan untuk mencari kata ini'));
                usul.addEventListener('click', function () { pilih(koreksi); });
                panel.appendChild(usul);
            }

            if (saran.length === 0) {
                if (!koreksi) judul('Belum ada yang cocok. Coba kata lain atau tekan Cari untuk melihat semua.');
                buka();
                return;
            }

            judul(saran.length + ' saran');
            saran.forEach(function (item, i) {
                var tautan = buat('a', 'bk-search__item');
                tautan.href = item.url || '#';
                tautan.id = 'bk-saran-' + cakupan + '-' + i;
                tautan.setAttribute('role', 'option');
                tautan.setAttribute('aria-selected', 'false');
                tautan.appendChild(buat('strong', null, item.label || ''));
                if (item.keterangan) tautan.appendChild(buat('span', 'bk-search__meta', item.keterangan));
                tautan.addEventListener('click', function () {
                    if (simpanRiwayat) simpanTerakhir(kunciSimpan, input.value);
                });
                panel.appendChild(tautan);
                opsi.push(tautan);
            });

            buka();
        }

        function mintaSaran(kata) {
            if (!url) return;
            var nomor = ++permintaan;
            var alamat = url + (url.indexOf('?') === -1 ? '?' : '&') + 'scope=' + encodeURIComponent(cakupan) + '&q=' + encodeURIComponent(kata);

            fetch(alamat, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (respons) { return respons.ok ? respons.json() : null; })
                .then(function (data) {
                    // Jawaban lama tidak boleh menimpa ketikan yang lebih baru.
                    if (nomor !== permintaan) return;
                    tampilkanSaran(data || {});
                })
                .catch(function () { /* jaringan gagal: biarkan pencarian biasa */ });
        }

        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', panel.id);
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('role', 'combobox');

        input.addEventListener('focus', function () {
            if (blurTimer) window.clearTimeout(blurTimer);
            blurTimer = null;
            if (input.value.trim() === '') tampilkanTerakhir();
        });

        input.addEventListener('input', function () {
            var kata = input.value.trim();
            batalkanSaran();
            // Saran yang terlihat tidak lagi cocok saat teks berubah.
            tutup();

            if (kata.length < 2) {
                if (kata === '') tampilkanTerakhir();
                else tutup();
                return;
            }

            timer = window.setTimeout(function () { mintaSaran(kata); }, JEDA);
        });

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                batalkanSaran();
                if (!panel.hidden) event.preventDefault();
                tutup();
                return;
            }
            if (panel.hidden) return;

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                sorot(urutan + 1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                sorot(urutan - 1);
            } else if (event.key === 'Enter' && urutan >= 0 && opsi[urutan]) {
                event.preventDefault();
                opsi[urutan].click();
            }
        });

        input.addEventListener('blur', function () {
            // Batalkan respons/timer lama, namun beri waktu klik pada saran.
            batalkanSaran();
            blurTimer = window.setTimeout(tutup, 150);
        });

        if (form) {
            form.addEventListener('submit', function () {
                batalkanSaran();
                if (simpanRiwayat) simpanTerakhir(kunciSimpan, input.value);
            });
        }
    }

    function initAll() {
        var semua = document.querySelectorAll('[data-bk-search]');
        for (var i = 0; i < semua.length; i += 1) init(semua[i]);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
