/* ==========================================================================
   BERKAH KREATIF — LAPISAN GERAK (berkah-motion.js)
   --------------------------------------------------------------------------
   Satu mesin gerak untuk seluruh peran (guest, auth, customer, admin).
   Pustaka lokal: GSAP 3.15 + ScrollTrigger (public/vendor/gsap) dan
   Lenis 1.3 (public/vendor/lenis). Tidak ada CDN.

   Pembagian tugas — masing-masing dipakai sesuai fungsinya:

   · Lenis   → gulir halus berbobot untuk roda mouse, trackpad, DAN sentuh
               (`syncTouch: true`). Gulir sentuh ikut dihaluskan supaya ponsel
               terasa sama nyamannya dengan desktop — sebelumnya jari memakai
               momentum bawaan peramban sehingga tidak ada animasi sama sekali.
               Dua pengaman menjaga agar ini tidak merepotkan:
                 · `prevent` mengembalikan sentuhan pada kolom isian, area
                   bertanda [data-lenis-prevent], sheet, dan dialog — kursor
                   teks serta isi sheet tetap memakai gulir asli.
                 · `syncTouchLerp` rendah (0.075) membuat gerak mengikuti jari
                   tanpa ekor panjang; hentakan mendadak tidak "menyusul" jauh.
               Otomatis berhenti saat sheet/dialog mengunci gulir (kelas
               .fc-scroll-lock atau .bk-scroll-frozen) dan saat pengguna meminta
               gerak dikurangi atau memakai mode hemat data. Halaman yang ingin
               gulir asli cukup menandai <html data-bk-no-smooth>.
   · GSAP + ScrollTrigger
             → kemunculan bertahap elemen ([data-bk-reveal],
               [data-bk-reveal-group]), parallax halus ([data-bk-parallax]),
               dan hitungan angka ([data-bk-count]).
   · Micro-interaction
             → tekanan tombol berpegas ([data-bk-press]), kemiringan kartu
               katalog ([data-bk-tilt]), serta denyut chip status aktif.

   Prinsip keselamatan:
   1. Tanpa JavaScript, tanpa GSAP, atau saat skrip gagal: tidak ada yang
      disembunyikan lewat CSS — elemen tetap terlihat sepenuhnya.
   2. prefers-reduced-motion: reduce mematikan seluruh gerak, termasuk Lenis.
   3. saveData / koneksi lambat: Lenis dan parallax dilewati.
   4. Semua transform dikembalikan ke nilai netral setelah animasi selesai.
   ========================================================================== */
(function () {
    'use strict';

    var root = document.documentElement;
    var reduceQuery = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
    var finePointer = window.matchMedia ? window.matchMedia('(pointer: fine)') : null;
    var connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection || null;
    var saveData = !!(connection && (connection.saveData || /2g/.test(connection.effectiveType || '')));

    var state = {
        lenis: null,
        triggers: [],
        ticker: null,
        cleanupLenis: null,
        pressInitialized: false,
        contentListenerBound: false,
        pageEntered: false,
        started: false
    };

    /* ── Utilitas ─────────────────────────────────────────────────────────── */

    function prefersReduced() {
        return !!(reduceQuery && reduceQuery.matches);
    }

    /* Jalan keluar darurat tanpa mengubah kode: buka halaman dengan
       `?gerak=mati` (pilihan diingat) atau `?gerak=hidup` untuk menyalakannya
       lagi. Berguna bila satu perangkat punya masalah gulir yang tidak bisa
       direproduksi di tempat lain. */
    function readMotionOverride() {
        try {
            var params = new URLSearchParams(window.location.search);
            var choice = params.get('gerak');

            if (choice === 'mati') window.localStorage.setItem('bk-motion', 'off');
            if (choice === 'hidup') window.localStorage.removeItem('bk-motion');

            return window.localStorage.getItem('bk-motion') === 'off';
        } catch (error) {
            return false;
        }
    }

    var motionForcedOff = readMotionOverride();

    function motionOn() {
        return !prefersReduced() && !motionForcedOff;
    }

    function hasGsap() {
        return !!(window.gsap && window.ScrollTrigger);
    }

    function each(list, fn) {
        if (!list) return;
        for (var i = 0; i < list.length; i += 1) fn(list[i], i);
    }

    function once(el, key) {
        if (el.dataset[key]) return false;
        el.dataset[key] = '1';
        return true;
    }

    /* ── 1. Lenis: gulir halus ────────────────────────────────────────────────
       Roda mouse, trackpad dan sentuhan memakai konfigurasi di bawah.
       Elemen bertanda [data-lenis-prevent] (sheet, tabel bergulir, sidebar,
       strip mendatar) tetap memakai gulir aslinya sendiri. */

    function scrollLocked() {
        return document.documentElement.classList.contains('fc-scroll-lock')
            || document.body.classList.contains('fc-scroll-lock')
            /* Busur menu radial mengunci gulir lewat lenis.stop(); penanda
               kelas ini dipakai bersama agar pengamat kelas di bawah tidak
               menyalakan Lenis kembali selagi busur masih terbuka. */
            || document.documentElement.classList.contains('bk-scroll-frozen');
    }

    /* Wadah bergulir sendiri (sidebar admin, tabel lebar, badan dialog) harus
       memakai gulir asli. Lenis berhenti mengintersep roda mouse di elemen
       bertanda data-lenis-prevent, jadi tanda itu dipasang sekali di sini. */
    var SCROLL_REGIONS = [
        '.adm-sidebar', '.adm-drawer', '.adm-scroll-x', '.adm-sheet__body',
        '.bk-dialog', '.bk-theme-dialog', '.bk-filter-sheet', '.fc-sheet', '.fc-list', '.fc-cal',
        '.bk-table-wrap', '.table-scroll',
        /* Panel admin: sidebar tetap (overflow-y: auto) dan isi drawer HP. */
        '.adm-sidebar', '.adm-drawer__body',
        /* Strip langkah dan deret chip kategori bergulir mendatar. Tanpa
           penanda ini, roda/trackpad Lenis menahan gulir mendatarnya. */
        '.bk-how', '.bk-category-strip', '.bk-jump div'
    ].join(',');

    function markScrollRegions() {
        each(document.querySelectorAll(SCROLL_REGIONS), function (el) {
            el.setAttribute('data-lenis-prevent', '');
        });
    }

    function destroyLenis() {
        if (state.cleanupLenis) state.cleanupLenis();
        state.cleanupLenis = null;
        if (state.ticker && window.gsap) window.gsap.ticker.remove(state.ticker);
        state.ticker = null;
        var lenis = state.lenis;
        state.lenis = null;
        if (lenis) {
            try { lenis.destroy(); } catch (error) { /* jangan blokir navigasi */ }
        }
        root.classList.remove('bk-lenis');
    }

    function initLenis() {
        if (state.lenis || !window.Lenis || !motionOn() || saveData) return;
        if (document.documentElement.hasAttribute('data-bk-no-smooth')) return;

        try {
            var lenis = new window.Lenis({
                /* `lerp` (bukan `duration`) adalah kunci rasa "halus" di sini.
                   Dengan durasi tetap 1,05 dtk, setiap roda gigi memulai tween
                   baru yang panjang: halaman selalu tertinggal dari jari, dan
                   saat digulir cepat berulang terasa seperti menunggu tween
                   selesai. Lerp mengikuti target secara proporsional — respons
                   pertama langsung terasa, sisa jarak dikejar makin cepat
                   seiring besarnya selisih, jadi tidak ada antrean tween. */
                lerp: 0.1,
                smoothWheel: true,
                wheelMultiplier: 1,
                /* Sentuh ikut dihaluskan: di ponsel, gulir tanpa animasi
                   terasa kaku dan membuat halaman bergerak seolah "melompat".
                   Lerp rendah menjaga respons tetap menempel pada jari, dan
                   `prevent` di bawah menyerahkan kembali sentuhan pada kolom
                   isian serta daerah yang punya gulir sendiri (sheet, tabel,
                   sidebar) supaya tidak ada yang terasa tertahan. */
                syncTouch: true,
                syncTouchLerp: 0.075,
                touchInertiaMultiplier: 22,
                prevent: function (node) {
                    if (!node || !node.closest) return false;
                    return !!node.closest('[data-lenis-prevent], input, textarea, select, [contenteditable="true"], .fc-sheet, .bk-dialog, .bk-theme-dialog, .adm-sheet, .adm-sidebar, .adm-drawer__body');
                },
                autoRaf: false
            });
            state.lenis = lenis;
            // Juga aman bila inisialisasi berhenti sebelum semua listener ada.
            state.cleanupLenis = function () {
                if (watcher) watcher.disconnect();
                if (reviveIfStuck) {
                    document.removeEventListener('pointerdown', reviveIfStuck);
                    document.removeEventListener('touchstart', reviveIfStuck);
                    document.removeEventListener('visibilitychange', reviveIfStuck);
                }
                if (onAnchorClick) document.removeEventListener('click', onAnchorClick);
            };
            root.classList.add('bk-lenis');
            markScrollRegions();

            /* Lenis default menggulir jendela (bukan wrapper sendiri), jadi
               ScrollTrigger membaca scrollTop yang sama. Cukup beri tahu
               ScrollTrigger setiap kali Lenis memperbarui posisi — tanpa
               scrollerProxy, yang justru bisa salah hitung pada elemen fixed. */
            if (window.gsap && window.ScrollTrigger) {
                lenis.on('scroll', window.ScrollTrigger.update);
                state.ticker = function (time) {
                    lenis.raf(time * 1000);
                };
                window.gsap.ticker.add(state.ticker);
                /* Biarkan GSAP membatasi delta setelah frame tersendat
                   (500 ms → 33 ms). Tanpa batas, satu frame panjang membuat
                   Lenis menerima delta besar dan posisi gulir melompat. */
                window.gsap.ticker.lagSmoothing(500, 33);
            } else {
                var raf = function (time) {
                    if (state.lenis !== lenis) return;
                    lenis.raf(time);
                    window.requestAnimationFrame(raf);
                };
                window.requestAnimationFrame(raf);
            }

            /* Kunci/buka gulir mengikuti sheet milik form-controls. */
            var syncLock = function () {
                if (scrollLocked()) lenis.stop();
                else lenis.start();
            };
            var watcher = new MutationObserver(syncLock);
            watcher.observe(root, { attributes: true, attributeFilter: ['class'] });
            watcher.observe(document.body, { attributes: true, attributeFilter: ['class'] });
            syncLock();

            /* Jaring pengaman. Bila Lenis pernah dihentikan (sheet, busur
               menu, dialog) lalu tidak pernah dinyalakan kembali, semua gulir
               ikut mati karena `.lenis-stopped` memasang `overflow: clip` di
               <html>. Alih-alih membiarkan halaman membeku sampai muat ulang,
               sentuhan atau klik berikutnya memeriksa keadaan itu sekali. */
            var reviveIfStuck = function () {
                if (state.lenis !== lenis) return;
                if (scrollLocked()) return;
                try {
                    if (lenis.isStopped) lenis.start();
                } catch (error) {
                    /* Versi Lenis lain: biarkan apa adanya. */
                }
            };
            document.addEventListener('pointerdown', reviveIfStuck, { passive: true });
            document.addEventListener('touchstart', reviveIfStuck, { passive: true });
            document.addEventListener('visibilitychange', reviveIfStuck);

            /* Tautan jangkar di dalam halaman memakai gulir halus yang sama.
               Tautan "lompat ke isi" tidak disentuh: fokus keyboard harus
               tetap berpindah seperti perilaku asli peramban. */
            var onAnchorClick = function (event) {
                if (state.lenis !== lenis) return;
                /* Ctrl/Cmd/Shift/Alt + klik berarti "buka di tab/jendela
                   baru"; klik tengah bukan urusan kita; dan bila skrip lain
                   sudah menangani klik ini, jangan diambil alih. */
                if (event.defaultPrevented || event.button !== 0) return;
                if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                var link = event.target.closest ? event.target.closest('a[href^="#"]') : null;
                if (!link) return;
                if (link.classList.contains('adm-skip') || link.classList.contains('skip-link') || link.classList.contains('bk-skip-link')) return;
                if (link.hasAttribute('download')) return;
                if (link.target && link.target !== '_self') return;
                var hash = link.getAttribute('href');
                if (!hash || hash === '#') return;
                var target = null;
                try {
                    target = document.getElementById(decodeURIComponent(hash.slice(1)));
                } catch (error) {
                    target = null;
                }
                if (!target) return;
                event.preventDefault();
                lenis.scrollTo(target, { offset: -84 });
                if (history.replaceState) history.replaceState(null, '', hash);
            };
            document.addEventListener('click', onAnchorClick);
        } catch (error) {
            /* Lepas juga inisialisasi parsial agar gulir asli tetap berfungsi. */
            destroyLenis();
        }
    }

    /* ── 2. Kemunculan elemen ─────────────────────────────────────────────────
       [data-bk-reveal="up|fade|scale"]  → satu elemen
       [data-bk-reveal-group="list"]     → anak-anaknya berurutan
       Elemen di atas lipatan dianimasikan segera; sisanya menunggu masuk
       layar satu kali saja (once) supaya gulir balik tidak berkedip. */

    function revealTargets() {
        var singles = document.querySelectorAll('[data-bk-reveal]:not([data-bk-done])');
        each(singles, function (el) {
            if (!once(el, 'bkDone')) return;
            var kind = el.getAttribute('data-bk-reveal') || 'up';
            runReveal(el, kind, 0);
        });

        var groups = document.querySelectorAll('[data-bk-reveal-group]');
        each(groups, function (group) {
            if (!once(group, 'bkGroupDone')) return;
            var children = Array.prototype.slice.call(group.children);
            var step = parseFloat(group.getAttribute('data-bk-reveal-stagger')) || 0.07;
            children.forEach(function (child, index) {
                runReveal(child, 'up', Math.min(index * step, 0.42));
            });
        });
    }

    function runReveal(el, kind, delay) {
        var gsap = window.gsap;
        if (!gsap) {
            el.classList.add('is-in');
            return;
        }
        var map = {
            up: { y: 18, opacity: 0 },
            fade: { opacity: 0 },
            scale: { y: 12, scale: 0.985, opacity: 0 },
            hero: { y: 24, opacity: 0 }
        };
        var from = map[kind] || map.up;
        var tween = Object.assign({}, from, {
            duration: kind === 'hero' ? 0.72 : 0.55,
            delay: delay,
            ease: 'power3.out',
            clearProps: 'opacity',
            onStart: function () { el.classList.add('is-in'); },
            scrollTrigger: {
                trigger: el,
                start: 'top 92%',
                once: true
            }
        });
        gsap.from(el, tween);
    }

    /* ── 2b. Masuk halaman ──────────────────────────────────────────────────
       Halaman yang belum punya koreografi sendiri mendapat satu tarikan
       napas: blok-blok utama isi halaman naik 12 px sambil memudar masuk,
       berurutan 60 ms. Tanpa ini, halaman terasa "berkedip" muncul begitu
       saja — terutama di ponsel, tempat tidak ada efek kursor yang menutupi.

       Batasnya sengaja ketat supaya tidak ada halaman yang jadi rusak:
         · hanya empat anak pertama <main> (bukan seluruh pohon),
         · elemen berposisi fixed/sticky dilewati (transform pada induknya
           bisa mengubah titik acuan),
         · blok yang sudah punya [data-bk-reveal] (atau memuatnya) dilewati —
           jangan dua koreografi pada satu elemen,
         · transform dibersihkan setelah selesai (clearProps), jadi tidak
           ada sisa containing block,
         · <html data-bk-no-page-enter> mematikannya, dan gerak dikurangi /
           mode hemat data mematikannya lebih dulu. */

    function initPageEnter() {
        if (!motionOn() || saveData || !window.gsap || state.pageEntered) return;
        if (root.hasAttribute('data-bk-no-page-enter')) return;

        var page = document.getElementById('page') || document.querySelector('main');
        if (!page) return;

        /* Panel admin punya koreografi sendiri (IntersectionObserver di
           berkah-admin.js); halaman masuk punya animasi splash. Jangan
           ditimpa animasi kedua. */
        if (page.querySelector('[data-adm-reveal]')) return;
        if (document.getElementById('bk-splash')) return;

        var blocks = Array.prototype.filter.call(page.children, function (el) {
            if (!el || el.nodeType !== 1) return false;
            if (el.hasAttribute('data-bk-no-enter')) return false;

            /* Blok yang sudah punya koreografi sendiri (atau memuatnya) tidak
               disentuh — supaya elemen yang sama tidak dianimasikan dua kali
               dan tidak ada yang tertinggal dalam keadaan transparan. */
            if (el.hasAttribute('data-bk-reveal') || el.hasAttribute('data-bk-reveal-group')) return false;
            if (el.querySelector && el.querySelector('[data-bk-reveal], [data-bk-reveal-group]')) return false;

            var style = window.getComputedStyle ? window.getComputedStyle(el) : null;
            if (!style) return true;
            return style.position !== 'fixed' && style.position !== 'sticky';
        }).slice(0, 4);

        if (!blocks.length) return;
        state.pageEntered = true;

        window.gsap.from(blocks, {
            opacity: 0,
            y: 12,
            duration: 0.5,
            stagger: 0.06,
            ease: 'power2.out',
            clearProps: 'opacity,transform'
        });
    }

    /* ── 3. Parallax halus ───────────────────────────────────────────────────
       [data-bk-parallax="0.12"] → bergeser maksimal 12% tinggi elemen. */

    function initParallax() {
        if (!motionOn() || saveData) return;
        each(document.querySelectorAll('[data-bk-parallax]'), function (el) {
            /* refresh() dipanggil setiap konten baru masuk (katalog dinamis,
               pratinjau dashboard). Tanpa penanda ini, tiap panggilan membuat
               satu ScrollTrigger tambahan untuk elemen yang sama. */
            /* Kunci penanda WAJIB berbeda dari atribut pemicunya: `once()`
               menulis dataset dengan nama yang sama, dan `data-bk-parallax`
               sudah berisi kedalaman (mis. "0.08") — memakainya sebagai kunci
               membuat parallax tidak pernah berjalan sama sekali. */
            if (!once(el, 'bkParallaxReady')) return;
            var depth = parseFloat(el.getAttribute('data-bk-parallax')) || 0.1;
            var distance = Math.max(-40, Math.min(40, depth * 160));
            window.gsap.to(el, {
                y: distance,
                ease: 'none',
                scrollTrigger: {
                    trigger: el,
                    start: 'top bottom',
                    end: 'bottom top',
                    scrub: 0.6
                }
            });
        });
    }

    /* ── 4. Micro-interaction: tekanan berpegas ──────────────────────────────
       [data-bk-press] → tombol terasa "masuk" saat ditekan dan memantul
       kembali. Hanya transform, tanpa menggeser tata letak. */

    function initPress() {
        if (!motionOn() || state.pressInitialized) return;
        var gsap = window.gsap;
        if (!gsap) return;
        state.pressInitialized = true;
        var pressed = new Map();

        document.addEventListener('pointerdown', function (event) {
            if (!motionOn()) return;
            var el = event.target.closest ? event.target.closest('[data-bk-press]') : null;
            if (!el) return;
            pressed.set(event.pointerId, el);
            gsap.to(el, { scale: 0.965, duration: 0.12, ease: 'power2.out', overwrite: true });
        }, { passive: true });

        var release = function (event) {
            // Pointer dapat dilepas di luar tombol; gunakan elemen awal.
            var el = pressed.get(event.pointerId);
            if (!el) return;
            pressed.delete(event.pointerId);
            if (!motionOn()) gsap.set(el, { scale: 1, overwrite: true });
            else gsap.to(el, { scale: 1, duration: 0.34, ease: 'elastic.out(1, 0.55)', overwrite: true });
        };
        var releaseAll = function () {
            pressed.forEach(function (el) { gsap.set(el, { scale: 1, overwrite: true }); });
            pressed.clear();
        };
        document.addEventListener('pointerup', release, { passive: true });
        document.addEventListener('pointercancel', release, { passive: true });
        window.addEventListener('blur', releaseAll);
        window.addEventListener('pagehide', releaseAll);
    }

    /* ── 5. Micro-interaction: kartu katalog sedikit mengikuti kursor ───────
       [data-bk-tilt] → miring maksimal 3°, hanya di penunjuk presisi.
       Sengaja kecil: kartu berisi foto produk, bukan mainan 3D. */

    function initTilt() {
        if (!motionOn() || saveData || !finePointer || !finePointer.matches) return;
        var gsap = window.gsap;
        if (!gsap) return;

        each(document.querySelectorAll('[data-bk-tilt]'), function (card) {
            /* Sama seperti parallax: tanpa penanda, cepat atau lambat satu
               kartu punya beberapa pasang listener pointer dan setiap gerak
               kursor menjalankan beberapa tween sekaligus. */
            if (!once(card, 'bkTiltReady')) return;
            var rotX = gsap.quickTo(card, 'rotationX', { duration: 0.4, ease: 'power2.out' });
            var rotY = gsap.quickTo(card, 'rotationY', { duration: 0.4, ease: 'power2.out' });
            gsap.set(card, { transformStyle: 'preserve-3d' });

            /* Perspektif dipasang saat kursor benar-benar masuk: animasi
               kemunculan kartu menimpa transform lebih dulu. */
            card.addEventListener('pointerenter', function () {
                gsap.set(card, { transformPerspective: 900 });
            });

            card.addEventListener('pointermove', function (event) {
                var box = card.getBoundingClientRect();
                var x = (event.clientX - box.left) / box.width - 0.5;
                var y = (event.clientY - box.top) / box.height - 0.5;
                rotY(x * 5);
                rotX(y * -5);
            });
            card.addEventListener('pointerleave', function () {
                rotY(0);
                rotX(0);
            });
        });
    }

    /* ── 6. Hitungan angka ───────────────────────────────────────────────────
       [data-bk-count="1240"] → angka naik dari 0 saat masuk layar. */

    function initCounters() {
        if (!motionOn()) return;
        each(document.querySelectorAll('[data-bk-count]'), function (el) {
            if (!once(el, 'bkCountDone')) return;
            var target = parseFloat(el.getAttribute('data-bk-count'));
            if (isNaN(target)) return;
            var prefix = el.getAttribute('data-bk-count-prefix') || '';
            var suffix = el.getAttribute('data-bk-count-suffix') || '';
            var value = { n: 0 };
            window.gsap.to(value, {
                n: target,
                duration: 0.9,
                ease: 'power2.out',
                snap: { n: 1 },
                onUpdate: function () {
                    el.textContent = prefix + Math.round(value.n).toLocaleString('id-ID') + suffix;
                },
                scrollTrigger: { trigger: el, start: 'top 94%', once: true }
            });
        });
    }

    /* ── 7. Siklus hidup ─────────────────────────────────────────────────────
       Halaman yang menambah konten baru (katalog dinamis, lembar filter)
       dapat memanggil window.BkMotion.refresh(). */

    function start() {
        if (state.started) {
            refresh();
            return;
        }
        state.started = true;
        root.classList.add('bk-motion');

        if (!motionOn()) {
            /* Semua elemen yang mungkin dianimasikan tetap utuh. */
            each(document.querySelectorAll('[data-bk-reveal], [data-bk-reveal-group] > *'), function (el) {
                el.classList.add('is-in');
            });
            return;
        }

        if (hasGsap()) {
            window.gsap.registerPlugin(window.ScrollTrigger);
            window.gsap.defaults({ ease: 'power3.out' });
            initLenis();
            revealTargets();
            initPageEnter();
            initParallax();
            initTilt();
            initCounters();
            initPress();
        } else {
            /* GSAP gagal dimuat: tampilkan semuanya tanpa gerak. */
            each(document.querySelectorAll('[data-bk-reveal], [data-bk-reveal-group] > *'), function (el) {
                el.classList.add('is-in');
            });
            initLenis();
        }

        if (!state.contentListenerBound) {
            document.addEventListener('bk:content-updated', refresh);
            state.contentListenerBound = true;
        }
    }

    function refresh() {
        if (!motionOn() || !hasGsap()) return;
        if (state.lenis) markScrollRegions();
        revealTargets();
        initParallax();
        initTilt();
        initCounters();
        if (window.ScrollTrigger) window.ScrollTrigger.refresh();
    }

    /* Kembali dari cache peramban (bfcache): mesin gerak dinyalakan ulang. */
    window.addEventListener('pageshow', function (event) {
        if (event.persisted && !state.started) start();
    });

    /* Lenis dilepas saat halaman ditinggalkan agar tidak menahan memori. */
    window.addEventListener('pagehide', function () {
        destroyLenis();
        state.started = false;
    });

    if (reduceQuery && reduceQuery.addEventListener) {
        reduceQuery.addEventListener('change', function () {
            if (!prefersReduced() || !state.lenis) return;
            /* Lepas ticker, pengamat dan listener sebelum instance dihancurkan. */
            destroyLenis();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }

    window.BkMotion = {
        refresh: refresh,
        get lenis() { return state.lenis; }
    };
})();
