/*!
 * Berkah Kreatif — perilaku isian layar auth (auth-forms.js)
 * --------------------------------------------------------------------------
 * Satu berkas untuk empat layar: lupa kata sandi, atur ulang kata sandi,
 * konfirmasi kata sandi, dan verifikasi email. Semuanya bekerja tanpa
 * JavaScript, karena elemen yang diaktifkan di sini (tombol tampilkan sandi)
 * memang disembunyikan lewat atribut `hidden` sampai skrip ini siap.
 *
 *   1. Tampilkan / sembunyikan kata sandi  → [data-auth-toggle]
 *   2. Peringatan Caps Lock menyala        → input[type=password]
 *   3. Cek kesamaan dua kata sandi         → [data-auth-match]
 *   4. Keadaan memuat saat formulir dikirim → form[data-auth-form]
 * --------------------------------------------------------------------------
 */
(function () {
    'use strict';

    var GLYPH_ON = 'eye';
    var GLYPH_OFF = 'eye-off';

    /* ── 1. Tampilkan kata sandi ─────────────────────────────────────────── */

    function pasangToggle() {
        var tombol = document.querySelectorAll('[data-auth-toggle]');

        Array.prototype.forEach.call(tombol, function (btn) {
            var input = document.getElementById(btn.getAttribute('data-auth-toggle'));
            if (!input) return;

            btn.hidden = false;

            btn.addEventListener('click', function () {
                var tampil = input.type === 'password';
                input.type = tampil ? 'text' : 'password';

                var mata = btn.querySelector('[data-glyph="' + GLYPH_ON + '"]');
                var mataCoret = btn.querySelector('[data-glyph="' + GLYPH_OFF + '"]');
                if (mata) mata.hidden = tampil;
                if (mataCoret) mataCoret.hidden = !tampil;

                btn.setAttribute('aria-pressed', String(tampil));
                var label = tampil ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi';
                btn.setAttribute('aria-label', label);
                btn.title = label;
            });
        });
    }

    /* ── 2. Caps Lock ────────────────────────────────────────────────────── */
    /* Pengguna ponsel tidak punya Caps Lock, jadi pemeriksaan ini hanya
       menghasilkan sesuatu di papan ketik fisik. Peringatannya teks, bukan
       galat: isian tetap boleh dikirim. */

    function pasangCaps() {
        var isian = document.querySelectorAll('input[type="password"]');

        Array.prototype.forEach.call(isian, function (input) {
            var grup = input.closest('.form-group');
            var hint = grup ? grup.querySelector('[data-caps-hint]') : null;
            if (!hint) return;

            function cek(event) {
                var nyala = false;
                try {
                    nyala = typeof event.getModifierState === 'function' && event.getModifierState('CapsLock');
                } catch (error) {
                    nyala = false;
                }
                hint.hidden = !nyala;
            }

            input.addEventListener('keydown', cek);
            input.addEventListener('keyup', cek);
            input.addEventListener('blur', function () { hint.hidden = true; });
        });
    }

    /* ── 3. Dua kata sandi sama? ─────────────────────────────────────────── */

    function pasangCocok() {
        var wadah = document.querySelectorAll('[data-auth-match]');

        Array.prototype.forEach.call(wadah, function (kotak) {
            var sumber = document.getElementById(kotak.getAttribute('data-auth-match'));
            var ulangi = kotak.querySelector('input');
            var pesan = kotak.querySelector('[data-match-msg]');
            if (!sumber || !ulangi || !pesan) return;

            function cek() {
                if (!ulangi.value) {
                    pesan.hidden = true;
                    pesan.textContent = '';
                    ulangi.removeAttribute('aria-invalid');
                    return;
                }

                var sama = ulangi.value === sumber.value;
                pesan.hidden = sama;
                pesan.textContent = sama ? '' : 'Kata sandi belum sama.';
                if (sama) ulangi.removeAttribute('aria-invalid');
                else ulangi.setAttribute('aria-invalid', 'true');
            }

            ulangi.addEventListener('input', cek);
            sumber.addEventListener('input', cek);
        });
    }

    /* ── 4. Keadaan memuat ───────────────────────────────────────────────── */
    /* Tombol dinonaktifkan hanya bila formulir lolos validasi bawaan, supaya
       pengguna tidak terjebak dengan tombol mati saat ada isian yang kurang. */

    function pasangMuat() {
        var form = document.querySelectorAll('form[data-auth-form]');

        Array.prototype.forEach.call(form, function (satu) {
            satu.addEventListener('submit', function () {
                if (typeof satu.checkValidity === 'function' && !satu.checkValidity()) return;

                var btn = satu.querySelector('.auth-submit');
                if (!btn) return;

                btn.classList.add('is-loading');
                btn.disabled = true;
                btn.setAttribute('aria-busy', 'true');
            });
        });

        // Kembali dari cache riwayat (tombol Back): tombol tidak boleh tetap mati.
        window.addEventListener('pageshow', function () {
            Array.prototype.forEach.call(document.querySelectorAll('.auth-submit.is-loading'), function (btn) {
                btn.classList.remove('is-loading');
                btn.disabled = false;
                btn.removeAttribute('aria-busy');
            });
        });
    }

    function mulai() {
        pasangToggle();
        pasangCaps();
        pasangCocok();
        pasangMuat();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mulai, { once: true });
    } else {
        mulai();
    }
})();
