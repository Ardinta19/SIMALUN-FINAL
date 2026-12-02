/* ==========================================================================
   BERKAH KREATIF — ADMIN INTERACTION & MOTION (berkah-admin.js)
   --------------------------------------------------------------------------
   Satu skrip untuk seluruh halaman admin:

     1. Reveal bertahap (IntersectionObserver, aman tanpa GSAP)
     2. Hitung angka naik (GSAP bila tersedia, fallback tanpa animasi)
     3. Bar kemajuan (lebar mengikuti data-adm-progress)
     4. Drawer & sidebar mobile (fokus terkurung, Esc, klik latar)
     5. Toast flash (tutup otomatis, jeda saat hover/fokus)
     6. Status topbar saat digulir + pintasan "/" ke kotak pencarian
     7. Filter langsung berlaku (select, bulan, tanggal)
     8. Keadaan memuat tombol kirim (anti klik ganda)
     9. Saran pencarian admin + tiga pencarian terakhir

   Semua efek dihentikan saat prefers-reduced-motion: reduce.
   Tidak ada navigasi yang dicegat dan tidak ada form yang diubah namanya.
   ========================================================================== */
(function () {
    'use strict';

    var root = document.documentElement;
    var reduce = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
    var reduced = !!(reduce && reduce.matches);
    var gsap = typeof window.gsap !== 'undefined' ? window.gsap : null;

    if (reduced) root.classList.add('adm-reduced');

    function on(el, type, fn, opts) {
        if (el) el.addEventListener(type, fn, opts || false);
    }

    function each(selector, scope, fn) {
        var list = (scope || document).querySelectorAll(selector);
        Array.prototype.forEach.call(list, fn);
    }

    /* Rupiah tanpa `toLocaleString`: hasilnya sama di setiap peramban,
       termasuk yang tidak punya data locale Indonesia. Nol menjadi "Gratis"
       karena di halaman tarif angka 0 berarti tidak ada ongkos, bukan
       "Rp 0" yang terbaca seperti biaya. */
    function rupiah(angka) {
        var nilai = parseInt(angka, 10);
        if (!nilai || nilai <= 0) return 'Gratis';

        return 'Rp ' + String(nilai).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    /* ---------------------------------------------------------------------
       1. Reveal bertahap
       ------------------------------------------------------------------ */
    /* Jeda antar kartu dibatasi delapan kartu (8 x 65 ms = 520 ms).
       Sebelumnya batasnya 12, jadi kartu terakhir baru mulai muncul 780 ms
       setelah kartu pertama — dan pada daftar 20 pesanan itu berarti kartu di
       bawah terasa "menyusul" jauh setelah halaman selesai digambar. Kartu
       kesembilan dan seterusnya muncul tanpa jeda tambahan: saat itulah
       pengguna sudah menggulir, dan menunggu hanya terasa seperti halaman
       yang belum selesai dimuat. */
    function markStagger(scope) {
        var groups = {};
        each('[data-adm-reveal]', scope, function (el) {
            var key = el.getAttribute('data-adm-reveal') || 'default';
            var index = groups[key] || 0;
            if (index < 8) {
                el.style.setProperty('--adm-i', index);
                el.removeAttribute('data-adm-reveal-fast');
            } else {
                el.style.setProperty('--adm-i', 0);
                el.setAttribute('data-adm-reveal-fast', '');
            }
            groups[key] = index + 1;
        });
    }

    function reveal(scope) {
        var targets = (scope || document).querySelectorAll('[data-adm-reveal]:not(.is-in)');
        if (!targets.length) return;

        if (reduced || !('IntersectionObserver' in window)) {
            Array.prototype.forEach.call(targets, function (el) { el.classList.add('is-in'); });
            return;
        }

        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                entry.target.classList.add('is-in');
                observer.unobserve(entry.target);
            });
        }, { rootMargin: '0px 0px -6% 0px', threshold: 0.06 });

        Array.prototype.forEach.call(targets, function (el) { observer.observe(el); });
    }

    /* ---------------------------------------------------------------------
       2. Hitung angka naik
       ------------------------------------------------------------------ */
    function format(value, decimals) {
        var fmt = new Intl.NumberFormat('id-ID', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals
        });
        return fmt.format(value);
    }

    function countUp(scope) {
        each('[data-adm-count]', scope, function (el) {
            if (el.dataset.admCounted === '1') return;
            el.dataset.admCounted = '1';

            var to = parseFloat(el.getAttribute('data-to') || el.getAttribute('data-adm-count') || el.textContent.replace(/[^\d.,-]/g, '').replace(/\./g, '').replace(',', '.'));
            if (!isFinite(to)) return;

            var from = parseFloat(el.getAttribute('data-from') || '0');
            var decimals = parseInt(el.getAttribute('data-decimals') || '0', 10);
            var prefix = el.getAttribute('data-prefix') || '';
            var suffix = el.getAttribute('data-suffix') || '';

            // Nilai negatif (mis. selisih kas yang defisit) ditulis
            // "−Rp 150.000", bukan "Rp -150.000": tandanya pindah ke depan
            // awalan rupiah, dan yang dihitung naik adalah nilai mutlaknya —
            // tanpa ini angka sempat tampil "Rp -0" saat animasi dimulai.
            var prefixNegative = el.getAttribute('data-prefix-negative');
            if (prefixNegative !== null && to < 0) {
                prefix = prefixNegative;
                to = Math.abs(to);
            }
            var duration = parseFloat(el.getAttribute('data-duration') || '1.1');

            var write = function (value) {
                el.textContent = prefix + format(value, decimals) + suffix;
            };

            if (reduced || !gsap) {
                write(to);
                return;
            }

            var state = { value: from };
            gsap.to(state, {
                value: to,
                duration: duration,
                ease: 'power3.out',
                onUpdate: function () { write(state.value); },
                onComplete: function () { write(to); }
            });
        });
    }

    /* ---------------------------------------------------------------------
       3. Bar kemajuan
       ------------------------------------------------------------------ */
    function bars(scope) {
        each('[data-adm-progress]', scope, function (bar) {
            var raw = parseFloat(bar.getAttribute('data-adm-progress'));
            if (!isFinite(raw)) return;
            var value = Math.max(0, Math.min(100, raw));
            var fill = bar.querySelector('.adm-bar__fill') || bar;
            fill.style.width = '0%';
            window.requestAnimationFrame(function () {
                window.requestAnimationFrame(function () {
                    fill.style.width = value + '%';
                    if (value >= 100) fill.classList.add('is-full');
                });
            });
        });
    }

    /* ---------------------------------------------------------------------
       4. Drawer, sidebar mobile, fokus terkurung
       ------------------------------------------------------------------ */
    var lastFocus = null;

    function focusables(container) {
        return container.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
    }

    function openLayer(layer, backdrop, opener) {
        if (!layer) return;
        /* Sidebar dan drawer berbagi satu backdrop. Bila lapisan lain masih
           terbuka (mis. drawer dibuka dari dalam sidebar di ponsel), tutup
           dulu tanpa memulihkan fokus — kalau tidak, dua lapisan bertumpuk
           dan backdrop bisa hilang saat lapisan atas ditutup. */
        each('.adm-drawer[data-open="true"], .adm-sidebar[data-open="true"]', document, function (other) {
            if (other === layer) return;
            other.setAttribute('data-open', 'false');
            other.setAttribute('aria-hidden', 'true');
        });
        /* Pemulihan fokus menuju pembuka. Bila fokus sedang berada di <body>
           atau di dalam lapisan yang baru saja ditutup, simpan pembuka yang
           diklik agar fokus tidak mendarat di konten tersembunyi. */
        var active = document.activeElement;
        var lost = !active || active === document.body || (active.closest && active.closest('.adm-drawer, .adm-sidebar'));
        lastFocus = lost && opener ? opener : active;
        layer.setAttribute('data-open', 'true');
        layer.removeAttribute('aria-hidden');
        if (backdrop) backdrop.setAttribute('data-open', 'true');
        document.body.classList.add('adm-layer-open');
        var list = focusables(layer);
        if (list.length) list[0].focus({ preventScroll: true });
    }

    function closeLayer(layer, backdrop) {
        if (!layer || layer.getAttribute('data-open') !== 'true') return;
        layer.setAttribute('data-open', 'false');
        layer.setAttribute('aria-hidden', 'true');
        if (backdrop) backdrop.setAttribute('data-open', 'false');
        document.body.classList.remove('adm-layer-open');
        /* Fokus hanya dikembalikan bila tidak ada lapisan lain yang masih
           terbuka; memfokuskannya lebih awal akan menarik keluar dari lapisan
           yang masih tampil. */
        var stillOpen = document.querySelector('.adm-drawer[data-open="true"], .adm-sidebar[data-open="true"]');
        if (!stillOpen && lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus({ preventScroll: true });
    }

    function layers() {
        var backdrop = document.querySelector('.adm-backdrop');

        // Sidebar mobile
        var sidebar = document.querySelector('.adm-sidebar');

        var syncSidebar = function () {
            if (!sidebar) return;
            var isOpen = sidebar.getAttribute('data-open') === 'true';
            var mobile = window.innerWidth <= 700;
            if (!mobile) {
                sidebar.removeAttribute('aria-hidden');
            } else if (!isOpen) {
                sidebar.setAttribute('aria-hidden', 'true');
            } else {
                sidebar.removeAttribute('aria-hidden');
            }
            /* Satu tombol pembuka: topbar (data-adm-nav-toggle). */
            each('[data-adm-nav-toggle]', document, function (btn) {
                btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
        };

        each('[data-adm-nav-toggle]', document, function (btn) {
            on(btn, 'click', function () {
                if (sidebar.getAttribute('data-open') === 'true') closeLayer(sidebar, backdrop);
                else openLayer(sidebar, backdrop, btn);
                syncSidebar();
            });
        });

        // Drawer umum
        each('[data-adm-open]', document, function (btn) {
            on(btn, 'click', function (event) {
                event.preventDefault();
                var id = btn.getAttribute('data-adm-open');
                openLayer(document.getElementById(id), backdrop, btn);
                syncSidebar();
            });
        });

        each('[data-adm-close]', document, function (btn) {
            on(btn, 'click', function (event) {
                event.preventDefault();
                closeLayer(btn.closest('.adm-drawer, .adm-sidebar'), backdrop);
            });
        });

        on(backdrop, 'click', function () {
            closeLayer(document.querySelector('.adm-drawer[data-open="true"]'), backdrop);
            closeLayer(sidebar, backdrop);
            syncSidebar();
        });

        /* Geser untuk menutup sidebar di ponsel.

           Menu ini dibuka dari kiri, jadi gerakan yang wajar untuk menutupnya
           adalah menggeser ke kiri — sama seperti lembar filter pelanggan.
           Hanya gerakan mendatar yang diambil: syarat |dx| > |dy| * 1.2
           membuat gulir vertikal di dalam menu (daftar panjang) tetap
           berjalan. Panel mengikuti jari, lalu kembali ke tempatnya bila
           lepasnya belum cukup jauh. */
        if (sidebar && window.PointerEvent) {
            var geser = null;

            var akhiriGeser = function () {
                if (!geser) return;

                var dx = geser.dx;
                var cepat = (Date.now() - geser.mulai) < 260 && dx < -60;
                var lebar = sidebar.getBoundingClientRect().width || 260;
                var menutup = geser.aktif && (dx < -lebar * 0.35 || cepat);

                sidebar.style.transition = '';
                sidebar.style.transform = '';
                geser = null;

                if (menutup) {
                    closeLayer(sidebar, backdrop);
                    syncSidebar();
                }
            };

            on(sidebar, 'pointerdown', function (event) {
                if (window.innerWidth > 700) return;
                if (event.pointerType === 'mouse') return;
                if (sidebar.getAttribute('data-open') !== 'true') return;

                geser = { x: event.clientX, y: event.clientY, dx: 0, mulai: Date.now(), aktif: false, id: event.pointerId };
            });

            on(sidebar, 'pointermove', function (event) {
                if (!geser || event.pointerId !== geser.id) return;

                var dx = event.clientX - geser.x;
                var dy = event.clientY - geser.y;

                if (!geser.aktif) {
                    // Belum jelas arahnya: tunggu sampai 12 px.
                    if (Math.abs(dx) < 12) return;
                    if (Math.abs(dx) < Math.abs(dy) * 1.2) return;
                    // Geser ke kanan bukan gerakan menutup; biarkan sentuhan
                    // diteruskan ke tautan di dalam menu.
                    if (dx > 0) { geser = null; return; }

                    geser.aktif = true;
                    if (sidebar.setPointerCapture) {
                        try { sidebar.setPointerCapture(geser.id); } catch (e) {}
                    }
                    sidebar.style.transition = 'none';
                }

                geser.dx = Math.min(0, dx);

                if (!reduced) {
                    sidebar.style.transform = 'translateX(' + geser.dx + 'px)';
                }
            });

            on(sidebar, 'pointerup', akhiriGeser);
            on(sidebar, 'pointercancel', akhiriGeser);
            on(sidebar, 'lostpointercapture', akhiriGeser);
        }

        // Tutup sidebar setelah memilih menu di layar kecil.
        each('.adm-sidebar a', document, function (link) {
            on(link, 'click', function () {
                if (window.innerWidth <= 700) {
                    closeLayer(sidebar, backdrop);
                    syncSidebar();
                }
            });
        });

        on(document, 'keydown', function (event) {
            if (event.key !== 'Escape') return;
            var openDrawer = document.querySelector('.adm-drawer[data-open="true"]');
            if (openDrawer) return closeLayer(openDrawer, backdrop);
            if (sidebar && sidebar.getAttribute('data-open') === 'true') {
                closeLayer(sidebar, backdrop);
                syncSidebar();
            }
        });

        // Kurung fokus di dalam lapisan yang terbuka.
        on(document, 'keydown', function (event) {
            if (event.key !== 'Tab') return;
            var layer = document.querySelector('.adm-drawer[data-open="true"]')
                || (sidebar && sidebar.getAttribute('data-open') === 'true' ? sidebar : null);
            if (!layer) return;
            var list = Array.prototype.filter.call(focusables(layer), function (el) { return el.offsetParent !== null; });
            if (!list.length) return;
            var first = list[0];
            var last = list[list.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault(); last.focus({ preventScroll: true });
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault(); first.focus({ preventScroll: true });
            }
        });

        /* Dulu ada `sheet` (panel bawah) di sini, tetapi panelnya sudah tidak
           pernah dibuat — variabelnya pun tidak dideklarasikan. Setiap resize,
           tombol Escape, dan Tab di dalam lapisan melempar ReferenceError
           sehingga penutupan drawer dan sinkronisasi sidebar ikut berhenti.
           Sekarang hanya drawer dan sidebar yang dikenal. */
        var onResize = function () {
            if (window.innerWidth > 700 && sidebar) closeLayer(sidebar, backdrop);
            syncSidebar();
        };
        on(window, 'resize', onResize, { passive: true });
        syncSidebar();
    }

    /* ---------------------------------------------------------------------
       5. Toast
       ------------------------------------------------------------------ */
    function dismiss(toast) {
        if (!toast || toast.classList.contains('is-leaving')) return;
        toast.classList.add('is-leaving');
        window.setTimeout(function () {
            if (toast.parentNode) toast.parentNode.removeChild(toast);
        }, 280);
    }

    function toasts(scope) {
        each('[data-adm-toast]', scope, function (toast) {
            var life = parseInt(toast.getAttribute('data-adm-life') || '6000', 10);
            toast.style.setProperty('--adm-toast-life', life + 'ms');

            var timer = null;
            var start = function () {
                if (reduced) return;
                timer = window.setTimeout(function () { dismiss(toast); }, life);
            };
            var pause = function () {
                if (timer) { window.clearTimeout(timer); timer = null; }
            };

            start();
            on(toast, 'mouseenter', pause);
            on(toast, 'mouseleave', start);
            on(toast, 'focusin', pause);
            on(toast, 'focusout', start);
            each('[data-adm-toast-close]', toast, function (btn) {
                on(btn, 'click', function (event) {
                    event.preventDefault(); pause(); dismiss(toast);
                });
            });
        });
    }

    /* ---------------------------------------------------------------------
       6. Topbar + pintasan pencarian
       ------------------------------------------------------------------ */
    function chrome() {
        var topbar = document.querySelector('.adm-topbar');
        if (topbar) {
            var apply = function () {
                if (window.scrollY > 4) topbar.classList.add('is-scrolled');
                else topbar.classList.remove('is-scrolled');
            };
            apply();
            on(window, 'scroll', apply, { passive: true });
        }

        on(document, 'keydown', function (event) {
            if (event.key !== '/' || event.metaKey || event.ctrlKey || event.altKey) return;
            var tag = (document.activeElement && document.activeElement.tagName) || '';
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (document.activeElement && document.activeElement.isContentEditable)) return;
            var input = document.querySelector('.adm-app [data-adm-search], .adm-app input[type="search"], .adm-app input[name="q"]');
            if (!input) return;
            event.preventDefault();
            input.focus();
            if (typeof input.select === 'function') input.select();
        });
    }

    /* ---------------------------------------------------------------------
       7. Filter langsung berlaku

       Dulu pengguna harus menekan "Tampilkan" setelah mengubah kolom Bulan atau
       Status. Kalau lupa, daftar tetap memuat filter lama sementara kolomnya
       sudah menunjukkan pilihan baru — sumber kebingungan yang paling sering
       dilaporkan. Sekarang setiap select / bulan / tanggal di dalam
       `.adm-toolbar` mengirim form begitu nilainya berubah. Tombol "Tampilkan"
       tetap ada untuk pengguna tanpa JavaScript.
       ------------------------------------------------------------------ */
    function serialize(form) {
        try {
            return new URLSearchParams(new FormData(form)).toString();
        } catch (error) {
            return null;
        }
    }

    each('.adm-toolbar', document, function (form) {
        if (form.getAttribute('data-adm-autofilter') === 'off') return;
        form.setAttribute('data-adm-autofilter', 'on');

        // Nilai awal dicatat supaya kendali kustom yang memicu `change` saat
        // disiapkan (mis. pemilih tanggal yang menyelaraskan nilainya) tidak
        // membuat halaman memuat ulang sendiri tanpa ada perubahan nyata.
        var awal = serialize(form);

        on(form, 'change', function (event) {
            var field = event.target;
            if (!field || !field.name) return;

            var isSelect = field.tagName === 'SELECT';
            var isDateish = field.tagName === 'INPUT' && (field.type === 'month' || field.type === 'date');
            if (!isSelect && !isDateish) return;

            var sekarang = serialize(form);
            if (awal !== null && sekarang === awal) return;
            awal = sekarang;

            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else form.submit();
        });
    });

    /* ---------------------------------------------------------------------
       8. Keadaan memuat formulir
       ------------------------------------------------------------------ */
    function forms() {
        each('.adm-app form', document, function (form) {
            var method = (form.getAttribute('method') || 'get').toLowerCase();
            if (method !== 'post' || form.hasAttribute('data-adm-no-loading')) return;

            on(form, 'submit', function (event) {
                // Klik kedua saat pengiriman pertama berjalan: batalkan,
                // supaya data tidak terkirim dua kali.
                if (form.dataset.admSubmitting === '1') {
                    event.preventDefault();
                    return;
                }

                var submitter = form.querySelector('button[type="submit"]:not(.adm-btn--quiet), button:not([type]):not(.adm-btn--quiet)');
                if (!submitter) return;
                form.dataset.admSubmitting = '1';
                submitter.classList.add('is-loading');
                submitter.setAttribute('aria-busy', 'true');
                // Jangan biarkan tombol macet bila unggahan ditolak peramban.
                window.setTimeout(function () {
                    if (form.dataset.admSubmitting === '1' && document.body.contains(form) && !form.checkValidity()) {
                        form.dataset.admSubmitting = '0';
                        submitter.classList.remove('is-loading');
                        submitter.removeAttribute('aria-busy');
                    }
                }, 12000);
            });

            // Kembalikan keadaan bila halaman dipulihkan dari cache riwayat.
            on(window, 'pageshow', function () {
                form.dataset.admSubmitting = '0';
                each('.is-loading', form, function (btn) {
                    btn.classList.remove('is-loading');
                    btn.removeAttribute('aria-busy');
                });
            });
        });
    }

    /* ---------------------------------------------------------------------
       9. Saran pencarian admin

       Kotak pencarian admin dulu hanya kotak biasa: admin harus menebak kolom
       mana yang dicocokkan dan menekan Tampilkan tanpa tahu apa yang akan
       muncul. Sekarang isinya disarankan saat mengetik, tiga pencarian terakhir
       diingat di perangkat, dan cakupannya ditulis di bawah kolom.

       Saran hanya berisi pesanan; papan tidak dimasukkan karena admin mencari
       pesanan jauh lebih sering daripada katalog.
       ------------------------------------------------------------------ */
    var SARAN_KUNCI = 'bk-search-recent:';
    var SARAN_MAKS = 3;
    var SARAN_JEDA = 220;

    function bacaTerakhir(kunci) {
        try {
            var isi = JSON.parse(window.localStorage.getItem(SARAN_KUNCI + kunci) || '[]');
            return Array.isArray(isi)
                ? isi.filter(function (t) { return typeof t === 'string' && t !== ''; }).slice(0, SARAN_MAKS)
                : [];
        } catch (error) {
            return [];
        }
    }

    function simpanTerakhir(kunci, kata) {
        var bersih = String(kata || '').trim();
        if (bersih === '') return;
        var daftar = bacaTerakhir(kunci).filter(function (t) {
            return t.toLowerCase() !== bersih.toLowerCase();
        });
        daftar.unshift(bersih);
        try {
            window.localStorage.setItem(SARAN_KUNCI + kunci, JSON.stringify(daftar.slice(0, SARAN_MAKS)));
        } catch (error) { /* mode privat: abaikan */ }
    }

    function buat(tag, kelas, teks) {
        var el = document.createElement(tag);
        if (kelas) el.className = kelas;
        if (teks != null) el.textContent = teks;
        return el;
    }

    function saranPencarian(akar) {
        if (akar.getAttribute('data-adm-suggest-ready') === '1') return;
        akar.setAttribute('data-adm-suggest-ready', '1');

        var input = akar.querySelector('[data-adm-suggest-input]');
        var panel = akar.querySelector('[data-adm-suggest-panel]');
        if (!input || !panel) return;

        var form = input.form || akar.closest('form');
        var url = akar.getAttribute('data-adm-suggest-url') || '';
        var kunciSimpan = akar.getAttribute('data-adm-suggest-key') || 'admin';
        var timer = null;
        var permintaan = 0;
        var urutan = -1;
        var opsi = [];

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

        function kirim(nilai) {
            input.value = nilai;
            tutup();
            simpanTerakhir(kunciSimpan, nilai);
            if (form) {
                if (typeof form.requestSubmit === 'function') form.requestSubmit();
                else form.submit();
            }
        }

        function judul(teks) {
            panel.appendChild(buat('p', 'adm-suggest__heading', teks));
        }

        function tampilkanTerakhir() {
            panel.textContent = '';
            opsi = [];
            urutan = -1;
            var terakhir = bacaTerakhir(kunciSimpan);

            // Tanpa riwayat, panel tetap tertutup: kotak kosong bukan saran.
            if (terakhir.length === 0) {
                tutup();
                return;
            }

            judul('Pencarian terakhir');
            var baris = buat('div', 'adm-suggest__chips');
            terakhir.forEach(function (kata) {
                var tombol = buat('button', 'adm-suggest__chip', kata);
                tombol.type = 'button';
                tombol.addEventListener('click', function () { kirim(kata); });
                baris.appendChild(tombol);
            });
            panel.appendChild(baris);
            buka();
        }

        function tampilkanSaran(data) {
            panel.textContent = '';
            opsi = [];
            urutan = -1;

            var daftar = data && Array.isArray(data.saran) ? data.saran : [];
            if (daftar.length === 0) {
                judul('Belum ada yang cocok. Tekan Cari untuk melihat semua pesanan.');
                buka();
                return;
            }

            judul(daftar.length + ' saran');
            daftar.forEach(function (item, i) {
                var tautan = buat('a', 'adm-suggest__item');
                tautan.href = item.url || '#';
                tautan.id = 'adm-saran-' + kunciSimpan + '-' + i;
                tautan.setAttribute('role', 'option');
                tautan.setAttribute('aria-selected', 'false');
                tautan.appendChild(buat('strong', null, item.label || ''));
                if (item.keterangan) tautan.appendChild(buat('span', 'adm-suggest__meta', item.keterangan));
                tautan.addEventListener('click', function () { simpanTerakhir(kunciSimpan, input.value); });
                panel.appendChild(tautan);
                opsi.push(tautan);
            });

            buka();
        }

        function mintaSaran(kata) {
            if (!url) return;
            var nomor = ++permintaan;
            var alamat = url + (url.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(kata);

            fetch(alamat, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (respons) { return respons.ok ? respons.json() : null; })
                .then(function (data) {
                    if (nomor !== permintaan) return;
                    tampilkanSaran(data || {});
                })
                .catch(function () { /* jaringan gagal: pencarian biasa tetap jalan */ });
        }

        input.setAttribute('aria-expanded', 'false');

        on(input, 'focus', function () {
            if (input.value.trim() === '') tampilkanTerakhir();
        });

        on(input, 'input', function () {
            var kata = input.value.trim();
            if (timer) window.clearTimeout(timer);

            if (kata.length < 2) {
                if (kata === '') tampilkanTerakhir();
                else tutup();
                return;
            }

            timer = window.setTimeout(function () { mintaSaran(kata); }, SARAN_JEDA);
        });

        on(input, 'keydown', function (event) {
            if (panel.hidden) return;

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                if (opsi.length === 0) return;
                event.preventDefault();
                if (urutan >= 0 && opsi[urutan]) {
                    opsi[urutan].setAttribute('aria-selected', 'false');
                    opsi[urutan].classList.remove('is-active');
                }
                urutan = (urutan + (event.key === 'ArrowDown' ? 1 : -1) + opsi.length) % opsi.length;
                opsi[urutan].setAttribute('aria-selected', 'true');
                opsi[urutan].classList.add('is-active');
                input.setAttribute('aria-activedescendant', opsi[urutan].id);
                if (opsi[urutan].scrollIntoView) opsi[urutan].scrollIntoView({ block: 'nearest' });
            } else if (event.key === 'Enter' && urutan >= 0 && opsi[urutan]) {
                event.preventDefault();
                opsi[urutan].click();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                tutup();
            }
        });

        on(input, 'blur', function () {
            window.setTimeout(tutup, 150);
        });

        if (form) {
            on(form, 'submit', function () { simpanTerakhir(kunciSimpan, input.value); });
        }
    }

    function suggest() {
        each('[data-adm-suggest]', document, saranPencarian);
    }

    /* ---------------------------------------------------------------------
       10. Lompat ke bagian: buka bagian yang dituju
       ---------------------------------------------------------------------
       Chip tugas di daftar pesanan menunjuk `#pembayaran-12`, `#ongkos-12`,
       `#desain-12`, `#riwayat-12`, dan `#unit-12` — keempat yang pertama
       adalah <details> TERTUTUP. Tanpa bagian ini peramban menggulir ke judul
       yang terlipat, jadi admin mendarat di kartu yang tampak kosong dan
       mengira tautannya rusak. */
    function hashTarget() {
        var id;
        try { id = decodeURIComponent(String(window.location.hash || '').slice(1)); } catch (error) { return; }

        if (!id) return;

        var target = document.getElementById(id);
        if (!target) return;

        if (target.tagName === 'DETAILS') target.open = true;

        var induk = target.parentElement;
        while (induk) {
            if (induk.tagName === 'DETAILS') induk.open = true;
            induk = induk.parentElement;
        }

        // Tinggi bagian baru berubah setelah `open` dipasang; peramban sudah
        // menggulir sebelum itu, jadi posisinya dirapikan sekali lagi — hanya
        // untuk lompatan nyata, bukan saat halaman pertama dibuka tanpa hash.
        if (!window.location.hash || typeof target.scrollIntoView !== 'function') return;

        var rapikan = function () {
            target.scrollIntoView({ block: 'start', behavior: reduced ? 'auto' : 'smooth' });
        };

        if (typeof window.requestAnimationFrame === 'function') window.requestAnimationFrame(rapikan);
        else rapikan();
    }

    /* ---------------------------------------------------------------------
       11. Buku kas: nominal terbaca + sakelar yang relevan
       ------------------------------------------------------------------
       Dua hal kecil yang mencegah salah catat sebelum disimpan:

       a) Kolom nominal memantulkan "Rp 150.000" di bawahnya. Angka panjang
          paling sering salah pada jumlah nolnya, dan kolom `type=number`
          menampilkannya tanpa pemisah ribuan.
       b) Sakelar "bukan pembayaran sewa" hanya bermakna untuk pemasukan;
          menyembunyikannya saat jenisnya pengeluaran menghilangkan satu
          pertanyaan yang jawabannya tidak dipakai. Tanpa JavaScript sakelar
          tetap tampil dan validasi server yang menjaga. */
    function cash(scope) {
        var area = scope || document;
        var fmt = new Intl.NumberFormat('id-ID');

        each('[data-adm-money]', area, function (input) {
            var field = input.closest ? input.closest('.adm-field') : null;
            var wadah = field ? field.querySelector('.adm-money-echo') : null;
            var out = field ? field.querySelector('[data-adm-money-out]') : null;
            if (!wadah || !out) return;

            var tulis = function () {
                var angka = parseInt(String(input.value || '').replace(/[^0-9]/g, ''), 10);
                if (!isFinite(angka) || angka <= 0) {
                    wadah.hidden = true;
                    out.textContent = '';
                    return;
                }
                wadah.hidden = false;
                out.textContent = 'Rp ' + fmt.format(angka);
            };

            on(input, 'input', tulis);
            on(input, 'change', tulis);
            tulis();
        });

        each('[data-adm-needs-income]', area, function (wadah) {
            var form = wadah.closest ? wadah.closest('form') : null;
            var select = form ? form.querySelector('select[name="entry_type"]') : null;
            if (!select) return;

            var sinkron = function () {
                wadah.hidden = select.value !== 'income';
            };

            on(select, 'change', sinkron);
            sinkron();
        });
    }

    /* ---------------------------------------------------------------------
       12. Daftar centang pengembalian berkelompok

       Panel pengembalian di halaman jadwal bisa berisi belasan papan, semuanya
       tercentang sejak awal. Dua hal yang hilang tanpa JavaScript:

       a) Jumlah yang akan dikirim. Admin harus menghitung sendiri kotak yang
          masih tercentang setelah beberapa dilepas.
       b) Jalan kembali. Setelah melepas beberapa centang, tidak ada cara
          cepat untuk mencentang semuanya lagi selain satu per satu.

       Server sudah mencetak angka awal yang benar, jadi tanpa JavaScript
       panelnya tetap jujur — hanya tidak hidup. */
    function pickLists(scope) {
        each('form[data-adm-pick]', scope || document, function (form) {
            /* Kotak centang dipilih dari jenisnya, bukan dari `name`: panel
               pengembalian memakai `units[]`, panel bukti bayar memakai
               `payments[]`. Kotak yang dinonaktifkan server (mis. nominal
               melebihi sisa tagihan) tidak ikut dihitung. */
            var kotak = form.querySelectorAll('input[type="checkbox"]:not([disabled])');
            if (!kotak.length) return;

            // Satuan pilihan berasal dari penanda form supaya kalimatnya benar:
            // "3 papan dipilih" di lembar pengembalian, "3 bukti dipilih" di
            // daftar bukti bayar.
            var satuan = form.getAttribute('data-adm-pick-noun') || 'papan';

            var jumlah = form.querySelector('[data-adm-pick-count]');
            var kirim = form.querySelector('[data-adm-pick-submit]');
            var toggle = form.querySelector('[data-adm-pick-toggle]');

            var hitung = function () {
                var dipilih = 0;
                Array.prototype.forEach.call(kotak, function (k) {
                    if (k.checked) dipilih += 1;
                });

                if (jumlah) jumlah.textContent = dipilih + ' ' + satuan + ' dipilih';
                if (kirim) kirim.disabled = dipilih === 0;

                if (toggle) {
                    toggle.hidden = false;
                    toggle.textContent = dipilih === kotak.length ? 'Lepas semua' : 'Pilih semua';
                }

                return dipilih;
            };

            Array.prototype.forEach.call(kotak, function (k) { on(k, 'change', hitung); });

            on(toggle, 'click', function () {
                var semuaTercentang = hitung() === kotak.length;
                Array.prototype.forEach.call(kotak, function (k) { k.checked = !semuaTercentang; });
                hitung();
            });

            hitung();
        });
    }

    /* ---------------------------------------------------------------------
       13. Voucher sewa

       Empat hal kecil yang membuat halaman voucher bisa dipakai:

       a) Penyaring cepat. Daftar tidak berhalaman, dan tiap voucher tampil
          sebagai kartu — mencari satu kode di antara dua puluh kartu berarti
          menggulir sambil membaca. Penyaring bekerja di peramban, tanpa
          memuat ulang halaman.
       b) Salin kode. Kode voucher dikirim ke pelanggan lewat pesan; menyalin
          dari teks yang bisa diblok memang bisa, tetapi tombol satu ketukan
          menghilangkan salah ketik. Tombol hanya muncul bila peramban memang
          bisa menyalin (HTTPS + Clipboard API).
       c) Jenis potongan menentukan isi kolom nilai. Saat jenisnya persen,
          batas atasnya 100; saat nominal tetap, `max_discount` tidak dipakai
          sehingga lipatannya ditutup. Tanpa JavaScript kolom tetap tampil dan
          server yang menjaga.
       d) Contoh potongan langsung di bawah kolom nilai, dihitung dari minimum
          belanja (atau Rp 100.000) dengan batas potongan yang sama seperti
          `Voucher::calculateDiscount`. Angkanya berubah saat mengetik — tanpa
          animasi angka, karena yang perlu terbaca adalah hasil akhirnya. */
    function voucherFilter(scope) {
        var area = scope || document;
        var input = area.querySelector('[data-adm-voucher-filter]');
        if (!input) return;

        var kartu = area.querySelectorAll('[data-adm-voucher]');
        var hitung = area.querySelector('[data-adm-voucher-count]');
        var kosong = area.querySelector('[data-adm-voucher-none]');

        var saring = function () {
            var kunci = String(input.value || '').trim().toLowerCase();
            var tampil = 0;

            Array.prototype.forEach.call(kartu, function (kartuIni) {
                var cari = kartuIni.getAttribute('data-adm-cari') || '';
                var cocok = kunci === '' || cari.indexOf(kunci) !== -1;
                kartuIni.hidden = !cocok;
                if (cocok) tampil += 1;
            });

            if (hitung) hitung.textContent = tampil + ' voucher ditampilkan';
            if (kosong) kosong.hidden = tampil !== 0;
        };

        on(input, 'input', saring);
        on(input, 'search', saring);
        saring();
    }

    function copyCodes(scope) {
        if (!navigator.clipboard || typeof navigator.clipboard.writeText !== 'function' || !window.isSecureContext) return;

        each('[data-adm-copy]', scope || document, function (btn) {
            var target = document.getElementById(btn.getAttribute('data-adm-copy') || '');
            if (!target) return;

            btn.hidden = false;

            on(btn, 'click', function () {
                var teks = String(target.textContent || '').trim();
                var labelAsli = btn.textContent;

                var tandai = function (label) {
                    btn.textContent = label;
                    btn.classList.add('is-done');
                    window.setTimeout(function () {
                        btn.textContent = labelAsli;
                        btn.classList.remove('is-done');
                    }, 2000);
                };

                navigator.clipboard.writeText(teks).then(function () {
                    tandai('Tersalin');
                }).catch(function () {
                    tandai('Gagal menyalin');
                });
            });
        });
    }

    function voucherForm(scope) {
        each('[data-adm-voucher-type]', scope || document, function (select) {
            var form = select.closest ? select.closest('form') : null;
            if (!form) return;

            var nilai = form.querySelector('[data-adm-voucher-value]');
            var petunjuk = form.querySelector('[data-adm-voucher-value-hint]');
            var khususPersen = form.querySelectorAll('[data-adm-percent-only]');
            var minimum = form.querySelector('[name="min_order"]');
            var batas = form.querySelector('[name="max_discount"]');
            var contoh = form.querySelector('[data-adm-voucher-estimate]');

            /* Contoh potongan memakai minimum belanja sebagai dasar bila
               diisi — itulah tagihan terkecil yang boleh memakai kode ini,
               jadi paling mewakili. Bila kosong, dipakai Rp 100.000 sebagai
               gambaran yang mudah dibaca. */
            var perkiraan = function () {
                if (!contoh) return;

                var nilaiAngka = parseInt(nilai && nilai.value, 10);
                if (!nilaiAngka || nilaiAngka < 1) {
                    contoh.textContent = 'Isi nilai untuk melihat contoh potongan.';
                    return;
                }

                var dasar = parseInt(minimum && minimum.value, 10) || 100000;
                var potong;

                if (select.value === 'percent') {
                    potong = Math.floor(dasar * nilaiAngka / 100);
                    var batasAngka = parseInt(batas && batas.value, 10);
                    if (batasAngka && potong > batasAngka) potong = batasAngka;
                } else {
                    potong = nilaiAngka;
                }

                // Potongan tidak pernah melebihi tagihan (sama seperti
                // Voucher::calculateDiscount).
                if (potong > dasar) potong = dasar;

                contoh.textContent = 'Contoh: belanja ' + rupiah(dasar) + ' → potongan ' + rupiah(potong) + '.';
            };

            var atur = function () {
                var persen = select.value === 'percent';

                if (nilai) {
                    nilai.max = persen ? '100' : '100000000';
                    nilai.placeholder = persen ? 'Contoh: 10' : 'Contoh: 25000';
                }
                if (petunjuk) {
                    petunjuk.textContent = persen
                        ? 'Persen 1–100, mis. 10 berarti potongan 10%.'
                        : 'Rupiah, mis. 25000 berarti potongan Rp 25.000.';
                }

                Array.prototype.forEach.call(khususPersen, function (wadah) {
                    wadah.hidden = !persen;
                });

                perkiraan();
            };

            on(select, 'change', atur);
            if (nilai) on(nilai, 'input', perkiraan);
            if (minimum) on(minimum, 'input', perkiraan);
            if (batas) on(batas, 'input', perkiraan);
            atur();
        });
    }

    function voucherCode(scope) {
        each('[data-adm-code]', scope || document, function (input) {
            if (input.tagName !== 'INPUT') return;

            on(input, 'input', function () {
                var kursor = input.selectionStart;
                var besar = String(input.value || '').toUpperCase();
                if (besar === input.value) return;

                input.value = besar;
                // Kembalikan posisi kursor: tanpa ini, kursor melompat ke
                // ujung setiap kali satu huruf diketik di tengah kode.
                try {
                    if (typeof kursor === 'number') input.setSelectionRange(kursor, kursor);
                } catch (error) {
                    // Kolom non-teks tidak mendukung setSelectionRange.
                }
            });
        });
    }

    /* ---------------------------------------------------------------------
       14. Universitas dan tarif

       Tiga pekerjaan, semuanya sebelum tombol simpan ditekan:

       a) Penyaring + pengurutan daftar kampus. Yang dicari admin biasanya
          "kampus mana yang tarifnya paling mahal" atau satu nama tertentu,
          dan daftar ini tidak berhalaman.
       b) Angka rupiah terbaca saat mengetik. Kolomnya `type=number`, jadi
          "15000" tidak punya titik ribuan; petunjuk di bawahnya menuliskan
          "Rp 15.000 per unit" supaya nol yang kelebihan langsung kelihatan.
       c) Perbandingan sebelum → sesudah di formulir ubah. Tarif yang sudah
          dipakai pesanan tidak boleh berubah tanpa admin sadar bahwa ia
          menaikkannya dari Rp 15.000 ke Rp 150.000. */
    function uniList(scope) {
        var area = scope || document;
        var list = area.querySelector('[data-adm-uni-list]');
        if (!list) return;

        var cari = area.querySelector('[data-adm-uni-filter]');
        var urut = area.querySelector('[data-adm-uni-sort]');
        var hitung = area.querySelector('[data-adm-uni-count]');
        var kosong = area.querySelector('[data-adm-uni-none]');
        var kartu = Array.prototype.slice.call(list.querySelectorAll('[data-adm-uni]'));
        if (!kartu.length) return;

        var nama = function (kartuIni) {
            return kartuIni.getAttribute('data-adm-nama') || '';
        };
        var angka = function (kartuIni, kunci) {
            return parseInt(kartuIni.getAttribute('data-adm-' + kunci), 10) || 0;
        };

        var saring = function () {
            var kunci = cari ? String(cari.value || '').trim().toLowerCase() : '';
            var tampil = 0;

            kartu.forEach(function (kartuIni) {
                var cocok = kunci === '' || (kartuIni.getAttribute('data-adm-cari') || '').indexOf(kunci) !== -1;
                kartuIni.hidden = !cocok;
                if (cocok) tampil += 1;
            });

            if (hitung) hitung.textContent = tampil + ' universitas ditampilkan';
            if (kosong) kosong.hidden = tampil !== 0;
        };

        var urutkan = function () {
            var mode = urut ? urut.value : 'nama';
            var salinan = kartu.slice();

            salinan.sort(function (a, b) {
                if (mode !== 'nama') {
                    var beda = angka(b, mode) - angka(a, mode);
                    if (beda !== 0) return beda;
                }

                // Nama dibandingkan dengan aturan bahasa Indonesia; kalau
                // peramban belum mendukungnya, hasilnya tetap urut abjad.
                return nama(a).localeCompare(nama(b), 'id');
            });

            // Simpul yang sudah ada dipindahkan, bukan dibuat ulang: isian
            // formulir yang sedang diketik admin tetap utuh setelah diurutkan.
            salinan.forEach(function (kartuIni) {
                list.appendChild(kartuIni);
            });
        };

        on(cari, 'input', saring);
        on(cari, 'search', saring);
        on(urut, 'change', urutkan);

        urutkan();
        saring();
    }

    function rupiahPreview(scope) {
        each('[data-adm-rupiah-input]', scope || document, function (input) {
            var field = input.closest ? input.closest('.adm-field') : null;
            var target = field ? field.querySelector('[data-adm-rupiah]') : null;
            if (!target) return;

            var tulis = function () {
                var teks = String(input.value || '').trim();
                if (teks === '') {
                    target.textContent = 'Belum diisi.';
                    return;
                }

                var nilai = parseInt(teks, 10);
                if (isNaN(nilai) || nilai < 0) {
                    target.textContent = 'Isi angka rupiah, tanpa titik.';
                    return;
                }

                target.textContent = nilai === 0 ? 'Gratis — tanpa ongkos.' : rupiah(nilai) + ' per unit.';
            };

            on(input, 'input', tulis);
            tulis();
        });
    }

    function uniDiff(scope) {
        each('[data-adm-uni-form]', scope || document, function (form) {
            var antar = form.querySelector('[name="delivery_fee"]');
            var jemput = form.querySelector('[name="collection_fee"]');
            var catatan = form.querySelector('[data-adm-uni-diff]');
            if (!antar || !jemput || !catatan) return;

            var awalAntar = parseInt(form.getAttribute('data-adm-awal-antar'), 10) || 0;
            var awalJemput = parseInt(form.getAttribute('data-adm-awal-jemput'), 10) || 0;

            var angka = function (input) {
                var nilai = parseInt(input.value, 10);

                return isNaN(nilai) || nilai < 0 ? 0 : nilai;
            };

            var potongan = function (label, lama, baru) {
                var bungkus = document.createElement('span');
                bungkus.className = 'adm-diff__tetap';
                bungkus.textContent = label + ' ';

                var teksLama = document.createElement('span');
                teksLama.className = 'adm-diff__lama';
                teksLama.textContent = rupiah(lama);

                var panah = document.createElement('span');
                panah.setAttribute('aria-hidden', 'true');
                panah.textContent = '→';

                // Panah hanya bermakna bagi yang melihat; pembaca layar
                // mendengar kata "menjadi" supaya arah perubahannya jelas.
                var menjadi = document.createElement('span');
                menjadi.className = 'bk-sr-only';
                menjadi.textContent = 'menjadi ';

                var teksBaru = document.createElement('span');
                teksBaru.className = 'adm-diff__baru';
                teksBaru.textContent = rupiah(baru);

                var fragmen = document.createDocumentFragment();
                fragmen.appendChild(bungkus);
                fragmen.appendChild(teksLama);
                fragmen.appendChild(document.createTextNode(' '));
                fragmen.appendChild(panah);
                fragmen.appendChild(document.createTextNode(' '));
                fragmen.appendChild(menjadi);
                fragmen.appendChild(teksBaru);

                return fragmen;
            };

            var periksa = function () {
                var baruAntar = angka(antar);
                var baruJemput = angka(jemput);
                var berubah = [];

                if (baruAntar !== awalAntar) berubah.push(['Antar', awalAntar, baruAntar]);
                if (baruJemput !== awalJemput) berubah.push(['Jemput', awalJemput, baruJemput]);

                catatan.textContent = '';

                if (!berubah.length) {
                    var tetap = document.createElement('span');
                    tetap.className = 'adm-diff__tetap';
                    tetap.textContent = 'Tidak ada perubahan.';
                    catatan.appendChild(tetap);
                    return;
                }

                berubah.forEach(function (baris, index) {
                    if (index > 0) catatan.appendChild(document.createTextNode('  '));
                    catatan.appendChild(potongan(baris[0], baris[1], baris[2]));
                });
            };

            on(antar, 'input', periksa);
            on(jemput, 'input', periksa);

            // Tombol "Kembalikan isian" mengembalikan nilai awal; acara reset
            // berjalan SEBELUM nilainya dipulihkan, jadi pemeriksaan diulang
            // setelah peramban selesai.
            on(form, 'reset', function () {
                window.setTimeout(periksa, 0);
            });

            periksa();
        });
    }

    /* ---------------------------------------------------------------------
       15. Katalog papan

       Formulir katalog paling sering salah isi karena angkanya tidak terbaca
       ulang dan fotonya tidak terlihat sebelum diunggah:

       a) Harga dasar ditulis ulang lengkap dengan satuannya ("Rp 450.000 per
          hari") mengikuti pilihan Perhitungan.
       b) Harga paket dibanding durasinya ("Rp 450.000 ÷ 3 hari = Rp 150.000
          per hari") — angka inilah yang dipakai memutuskan paket masih masuk
          akal atau tidak.
       c) Foto yang baru dipilih dipratinjau sebelum diunggah.
       d) Warna tetap terlihat sebagai bulatan saat pemilih warna digeser.
       e) Tautan `#papan-12` dari halaman lain membuka lipatan papan itu. */
    function productHarga(scope) {
        each('[data-adm-harga-input]', scope || document, function (input) {
            var form = input.closest ? input.closest('form') : null;
            var field = input.closest ? input.closest('.adm-field') : null;
            var target = field ? field.querySelector('[data-adm-harga-preview]') : null;
            var satuan = form ? form.querySelector('[data-adm-harga-satuan]') : null;
            if (!target) return;

            var tulis = function () {
                var teks = String(input.value || '').trim();
                if (teks === '') {
                    target.textContent = 'Belum diisi.';
                    return;
                }

                var nilai = parseInt(teks, 10);
                if (isNaN(nilai) || nilai < 0) {
                    target.textContent = 'Isi angka rupiah, tanpa titik.';
                    return;
                }

                var akhiran = satuan && satuan.value === 'event' ? 'per acara.' : 'per hari.';
                target.textContent = nilai === 0 ? 'Gratis.' : rupiah(nilai) + ' ' + akhiran;
            };

            on(input, 'input', tulis);
            on(satuan, 'change', tulis);
            tulis();
        });
    }

    function paketPerHari(scope) {
        each('[data-adm-per-hari]', scope || document, function (target) {
            var form = target.closest ? target.closest('form') : null;
            if (!form) return;

            var harga = form.querySelector('[name="price"]');
            var hari = form.querySelector('[name="days"]');
            if (!harga || !hari) return;

            var tulis = function () {
                var nilaiHarga = parseInt(harga.value, 10);
                var nilaiHari = parseInt(hari.value, 10);

                if (isNaN(nilaiHarga) || isNaN(nilaiHari) || nilaiHari < 1) {
                    target.textContent = 'Isi harga dan durasi untuk melihat harga per hari.';
                    return;
                }

                var perHari = Math.round(nilaiHarga / nilaiHari);
                target.textContent = perHari === 0
                    ? 'Gratis — tanpa biaya paket.'
                    : rupiah(perHari) + ' per hari (paket ' + rupiah(nilaiHarga) + ' ÷ ' + nilaiHari + ' hari).';
            };

            on(harga, 'input', tulis);
            on(hari, 'input', tulis);
            tulis();
        });
    }

    function productPhoto(scope) {
        if (!window.URL || typeof window.URL.createObjectURL !== 'function') return;

        // Satu daftar untuk seluruh halaman: objek URL yang tidak dicabut
        // menahan berkas di memori selama halaman dibuka. Daftar dipakai ulang
        // saat halaman ditinggalkan, bukan satu pendengar per kolom berkas.
        var tautan = [];

        var lepasSemua = function () {
            while (tautan.length) window.URL.revokeObjectURL(tautan.pop());
        };

        each('[data-adm-photo-input]', scope || document, function (input) {
            var field = input.closest ? input.closest('.adm-field') : null;
            var preview = field ? field.querySelector('[data-adm-photo-preview]') : null;
            if (!preview) return;

            on(input, 'change', function () {
                var berkas = input.files && input.files[0];

                if (preview.src && preview.src.indexOf('blob:') === 0) {
                    var lama = tautan.indexOf(preview.src);
                    if (lama !== -1) tautan.splice(lama, 1);
                    window.URL.revokeObjectURL(preview.src);
                }

                if (!berkas || (berkas.type && berkas.type.indexOf('image/') !== 0)) {
                    preview.removeAttribute('src');
                    preview.hidden = true;
                    return;
                }

                var alamat = window.URL.createObjectURL(berkas);
                tautan.push(alamat);
                preview.src = alamat;
                preview.hidden = false;
            });
        });

        on(window, 'pagehide', lepasSemua);
        on(window, 'beforeunload', lepasSemua);
    }

    function variantSwatch(scope) {
        each('[data-adm-swatch-input]', scope || document, function (input) {
            var field = input.closest ? input.closest('.adm-field') : null;
            var swatch = field ? field.querySelector('[data-adm-swatch]') : null;
            if (!swatch) return;

            var tulis = function () {
                if (input.value) swatch.style.setProperty('--bk-swatch', input.value);
            };

            on(input, 'input', tulis);
            tulis();
        });
    }

    /* ---------------------------------------------------------------------
       16. Jejak audit

       Satu halaman bisa berisi tiga puluh catatan, masing-masing dengan
       rincian kolom. Membuka satu per satu untuk mencari satu perubahan
       melelahkan, jadi dua tombol di kepala daftar bisa membuka atau menutup
       semuanya sekaligus. Keadaan tombol ikut menyesuaikan saat baris dibuka
       manual — bukan hanya saat tombolnya ditekan. */
    function auditRows(scope) {
        var area = scope || document;
        var baris = area.querySelectorAll('[data-adm-audit]');
        if (!baris.length) return;

        var tombol = area.querySelectorAll('[data-adm-audit-open]');

        var tandai = function (terbuka) {
            [].forEach.call(tombol, function (btn) {
                var milik = btn.getAttribute('data-adm-audit-open');
                var aktif = milik === 'all' ? terbuka === baris.length : terbuka === 0;
                btn.setAttribute('aria-pressed', aktif ? 'true' : 'false');
            });
        };

        var hitung = function () {
            var terbuka = 0;
            [].forEach.call(baris, function (item) { if (item.open) terbuka += 1; });

            return terbuka;
        };

        [].forEach.call(tombol, function (btn) {
            on(btn, 'click', function () {
                var buka = btn.getAttribute('data-adm-audit-open') === 'all';

                [].forEach.call(baris, function (item) { item.open = buka; });
                tandai(buka ? baris.length : 0);
            });
        });

        [].forEach.call(baris, function (item) {
            on(item, 'toggle', function () { tandai(hitung()); });
        });

        tandai(hitung());
    }

    /* ---------------------------------------------------------------------
       Inisialisasi
       ------------------------------------------------------------------ */
    /* ── Pemulihan gulir ────────────────────────────────────────────────────
       Panel admin mengunci gulir saat drawer/sidebar ponsel terbuka
       (`body.adm-layer-open`) dan lapisan kontrol `_form_controls` mengunci
       lewat `body.fc-scroll-lock` + `position: fixed`. Bila satu langkah
       pembersihan terlewat — halaman dipulihkan dari cache peramban, tab
       ditinggal saat sheet terbuka, atau navigasi terjadi di tengah animasi —
       kunci itu tertinggal dan halaman tidak bisa digulir maupun diklik.

       Fungsi ini membersihkan sisa kunci tersebut hanya ketika memang tidak
       ada lapisan yang terbuka. Aman dipanggil berkali-kali. */
    function pulihkanGulir() {
        var body = document.body;
        var root = document.documentElement;
        var lapisanTerbuka = document.querySelector(
            '.adm-drawer[data-open="true"], .adm-sidebar[data-open="true"], .fc-layer, .bk-dialog[open], .adm-sheet[data-open="true"]'
        );

        if (lapisanTerbuka) return;

        body.classList.remove('adm-layer-open');

        var terkunci = body.classList.contains('fc-scroll-lock') || root.classList.contains('fc-scroll-lock');
        if (!terkunci) return;

        var tersimpan = 0;
        if (body.style.position === 'fixed') {
            tersimpan = Math.abs(parseInt(body.style.top || '0', 10)) || 0;
        }

        body.classList.remove('fc-scroll-lock');
        root.classList.remove('fc-scroll-lock');
        body.style.position = '';
        body.style.top = '';
        body.style.left = '';
        body.style.right = '';
        body.style.width = '';
        body.style.overflow = '';

        if (tersimpan > 0) window.scrollTo(0, tersimpan);
    }

    function init(scope) {
        var area = scope || document;
        try {
            markStagger(area);
            reveal(area);
            countUp(area);
            bars(area);
            cash(area);
            pickLists(area);
            voucherFilter(area);
            copyCodes(area);
            voucherForm(area);
            voucherCode(area);
            uniList(area);
            rupiahPreview(area);
            uniDiff(area);
            productHarga(area);
            paketPerHari(area);
            productPhoto(area);
            variantSwatch(area);
            auditRows(area);
            toasts(area);
        } catch (error) {
            // Jangan pernah membiarkan konten tersembunyi karena satu galat.
            each('[data-adm-reveal]', area, function (el) { el.classList.add('is-in'); });
            if (window.console && console.warn) console.warn('[adm] animasi dilewati:', error);
        }
    }

    function ready(fn) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
        else fn();
    }

    ready(function () {
        init(document);
        layers();
        chrome();
        forms();
        suggest();
        hashTarget();

        on(window, 'hashchange', hashTarget);

        /* Sisa kunci dari kunjungan sebelumnya. `pageshow` menangkap pemulihan
           dari cache peramban (bfcache); `visibilitychange` menangkap tab yang
           ditinggal saat sheet masih terbuka. */
        on(window, 'pageshow', pulihkanGulir);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) pulihkanGulir();
        });
        // Mengetuk tautan yang sama saat hash-nya sudah sama tidak memicu
        // hashchange; tanpa ini bagian yang ditutup manual tidak terbuka lagi.
        document.addEventListener('click', function (event) {
            var link = event.target && event.target.closest ? event.target.closest('a[href^="#"]') : null;
            if (link && link.hash === window.location.hash) hashTarget();
        });

        // Jaring aman: bila observer/GSAP gagal, semua tetap terlihat.
        window.setTimeout(function () {
            each('[data-adm-reveal]:not(.is-in)', document, function (el) { el.classList.add('is-in'); });
        }, 1600);

        if (reduce && typeof reduce.addEventListener === 'function') {
            reduce.addEventListener('change', function (event) {
                reduced = event.matches;
                root.classList.toggle('adm-reduced', reduced);
                if (reduced) {
                    each('[data-adm-reveal]', document, function (el) { el.classList.add('is-in'); });
                }
            });
        }
    });

    window.BKAdmin = {
        init: init,
        /* Ikon toast memakai geometri Lucide yang sama dengan partial Blade.
           Disimpan sebagai string kecil di sini supaya toast yang dibuat saat
           runtime tidak perlu memuat ulang berkas ikon. */
        toastGlyph: function (variant) {
            var paths = {
                ok: '<polyline points="20 6 9 17 4 12"/>',
                danger: '<path d="M12 9v4"/><path d="M12 17h.01"/><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/>',
                warn: '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>'
            };
            return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" '
                + 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                + (paths[variant] || paths.ok) + '</svg>';
        },
        toast: function (message, options) {
            var host = document.querySelector('.adm-toasts');
            if (!host) return null;
            var opts = options || {};
            var variant = opts.variant || 'ok';
            var node = document.createElement('div');
            node.className = 'adm-toast adm-toast--' + variant;
            node.setAttribute('data-adm-toast', '');
            node.setAttribute('role', 'status');
            // Kerangka dari markup tetap; pesan dan judul masuk sebagai teks
            // supaya nama produk atau nama pengguna tidak pernah ditafsirkan
            // sebagai HTML.
            node.innerHTML = '<span class="adm-toast__icon" aria-hidden="true">' + window.BKAdmin.toastGlyph(variant) + '</span>'
                + '<div class="adm-toast__body"></div>'
                + '<button type="button" class="adm-toast__close" data-adm-toast-close aria-label="Tutup pemberitahuan">&times;</button>'
                + '<span class="adm-toast__bar" aria-hidden="true"></span>';
            var body = node.querySelector('.adm-toast__body');
            if (opts.title) {
                var title = document.createElement('strong');
                title.className = 'adm-toast__title';
                title.textContent = String(opts.title);
                body.appendChild(title);
            }
            body.appendChild(document.createTextNode(String(message || '')));
            host.appendChild(node);
            toasts(host);
            return node;
        }
    };
})();
