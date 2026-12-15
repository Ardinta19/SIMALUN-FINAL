/* Pemilih papan ketik untuk satu kolom yang menerima email atau nomor HP. */
(function () {
    'use strict';

    function init() {
        var input = document.getElementById('identifier');
        var group = document.querySelector('[data-identifier-modes]');
        if (!input || !group || group.dataset.keyboardReady === '1') return;
        var buttons = group.querySelectorAll('[data-identifier-mode]');
        if (buttons.length !== 2) return;
        group.dataset.keyboardReady = '1';

        function setMode(mode) {
            input.inputMode = mode;
            buttons.forEach(function (button) {
                button.setAttribute('aria-pressed', String(button.dataset.identifierMode === mode));
            });
        }

        buttons.forEach(function (button) {
            button.addEventListener('click', function (event) {
                var mode = button.dataset.identifierMode;
                if (mode !== 'email' && mode !== 'tel') return;
                setMode(mode);
                // Sentuhan/klik langsung membuka isian; navigasi keyboard dan
                // pembaca layar tetap mempertahankan fokus di tombol pilihan.
                if (event.detail > 0) input.focus();
            });
        });

        // Identifier campuran tidak bisa ditebak dari angka awal atau isi parsial.
        setMode('email');
        group.hidden = false;
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
