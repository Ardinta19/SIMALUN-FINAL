/* ==========================================================================
   BERKAH KREATIF — DASBOR ADMIN (adm-dashboard.js)
   --------------------------------------------------------------------------
   Dua pekerjaan, satu berkas, dan keduanya bersifat tambahan di atas markup
   server:

   1. PULAU REACT — grafik arus kas.
      Markup Blade merender grafik tujuh hari yang sudah bisa dibaca. Ketika
      React + ReactDOM + htm berhasil dimuat dari `public/vendor`, komponen di
      bawah menggantinya dengan versi interaktif: sakelar 7/14/30 hari,
      sorotan per batang, dan keterangan angkanya. Tanpa salah satu pustaka
      itu, fungsi ini berhenti lebih awal dan grafik server tetap tampil.

      Ditulis tanpa JSX dan tanpa langkah build: `htm` mengubah template
      literal menjadi pemanggilan `React.createElement`. Tidak ada CDN, tidak
      ada `unsafe-eval`.

   2. HUD PANTAU — ringkasan yang menempel.
      Begitu petak metrik lewat di bawah topbar, satu strip ramping muncul
      menempel di bawah topbar berisi masuk, keluar, jumlah tugas, serah
      terima, dan pengembalian hari ini. Strip itu dilepas lagi ketika dasar
      dasbor tercapai. Tanpa IntersectionObserver atau tanpa JavaScript, strip
      tidak pernah tampil dan halaman tetap utuh.

   3. ANTREAN TUGAS — saring dan sorot.
      Daftar "Perlu tindakanmu" bisa disaring dari bilah komposisi di bawahnya:
      menyorot segmen menandai barisnya, menekan segmen menyembunyikan baris
      lain, menekan sekali lagi (atau Escape) mengembalikan semuanya. Semua
      tombol asli, jadi pengguna papan ketik mendapat perilaku yang sama.

   4. KOREOGRAFI GSAP — busur jam, batang, dan angka berjalan.
      Memakai GSAP + ScrollTrigger + SplitText yang sudah ada di
      `public/vendor/gsap` dan dimuat global lewat partial `_form_controls`.
      Begitu GSAP tersedia, `body.adm-gsap` menyala dan keyframe CSS untuk
      batang/jam dimatikan supaya tidak ada dua mesin yang berebut properti
      yang sama.

   Semua gerak berhenti bila `prefers-reduced-motion: reduce`. Tidak ada teks
   yang disembunyikan lewat CSS, jadi kegagalan skrip tidak pernah membuat
   halaman kehilangan isi.
   ========================================================================== */
(function () {
    'use strict';

    var reduceQuery = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;

    function reduced() {
        return !!(reduceQuery && reduceQuery.matches);
    }

    var pemformat;
    try {
        pemformat = new Intl.NumberFormat('id-ID');
    } catch (e) {
        pemformat = { format: function (n) { return String(n); } };
    }

    function rupiah(n) {
        return 'Rp ' + pemformat.format(Math.round(Number(n) || 0));
    }

    /* ── 1. Pulau React: grafik arus kas ─────────────────────────────────── */

    function pasangGrafik() {
        var host = document.querySelector('[data-adm-chart]');
        if (!host) return;

        var React = window.React;
        var ReactDOM = window.ReactDOM;
        var htm = window.htm;

        // Cadangan (markup Blade) dibiarkan apa adanya bila satu saja hilang.
        if (!React || !ReactDOM || !htm || !ReactDOM.createRoot) return;

        var hari;
        try {
            hari = JSON.parse(host.getAttribute('data-adm-days') || '[]');
        } catch (err) {
            return;
        }
        if (!hari || !hari.length) return;

        var html = htm.bind(React.createElement);
        var useState = React.useState;
        var useEffect = React.useEffect;
        var useMemo = React.useMemo;
        var useRef = React.useRef;

        var RENTANG = [7, 14, 30];

        function Grafik() {
            var rentangState = useState(7);
            var rentang = rentangState[0];
            var setRentang = rentangState[1];

            var aktifState = useState(-1);
            var aktif = aktifState[0];
            var setAktif = aktifState[1];

            var wadah = useRef(null);

            var baris = useMemo(function () {
                return hari.slice(Math.max(0, hari.length - rentang));
            }, [rentang]);

            var ringkas = useMemo(function () {
                var masuk = 0;
                var keluar = 0;
                var puncak = 1;
                baris.forEach(function (d) {
                    masuk += Number(d.masuk) || 0;
                    keluar += Number(d.keluar) || 0;
                    puncak = Math.max(puncak, Number(d.masuk) || 0, Number(d.keluar) || 0);
                });
                return { masuk: masuk, keluar: keluar, puncak: puncak };
            }, [baris]);

            function tinggi(nilai) {
                var angka = Number(nilai) || 0;
                if (angka <= 0) return '0%';
                return Math.max(3, Math.round((angka / ringkas.puncak) * 100)) + '%';
            }

            // GSAP menggerakkan batang setiap kali rentang berganti; tanpa GSAP
            // (atau saat gerak dikurangi) batang langsung tampil di tinggi akhir.
            useEffect(function () {
                var node = wadah.current;
                if (!node) return;
                if (window.gsap && !reduced()) {
                    window.gsap.fromTo(
                        node.querySelectorAll('.adm-bars__fill'),
                        { scaleY: 0 },
                        {
                            scaleY: 1,
                            duration: 0.5,
                            ease: 'power2.out',
                            transformOrigin: '50% 100%',
                            stagger: { each: 0.028, from: 'start' },
                            overwrite: true,
                            clearProps: 'transform'
                        }
                    );
                }
                // ScrollTrigger perlu tahu tinggi halaman yang berubah.
                if (window.BkMotion && window.BkMotion.refresh) window.BkMotion.refresh();
            }, [rentang]);

            var simpul = baris.map(function (d, i) {
                var label = d.label;
                if (rentang > 7) {
                    var langkah = Math.ceil(rentang / 7);
                    label = i % langkah === 0 ? d.label : '\u00a0';
                }

                return html`<div className="adm-bars__day" key=${d.iso || i}>
                    <button
                        type="button"
                        className="adm-bars__hit"
                        data-aktif=${aktif === i ? 'true' : 'false'}
                        aria-label=${d.tanggal + ': masuk ' + rupiah(d.masuk) + ', keluar ' + rupiah(d.keluar)}
                        onMouseEnter=${function () { setAktif(i); }}
                        onMouseLeave=${function () { setAktif(-1); }}
                        onFocus=${function () { setAktif(i); }}
                        onBlur=${function () { setAktif(-1); }}
                    >
                        <span className="adm-bars__pair">
                            <span className="adm-bars__fill adm-bars__fill--in" style=${{ height: tinggi(d.masuk) }}></span>
                            <span className="adm-bars__fill adm-bars__fill--out" style=${{ height: tinggi(d.keluar) }}></span>
                        </span>
                        <span className="adm-bars__label" aria-hidden="true">${label}</span>
                    </button>
                </div>`;
            });

            var sorot = aktif >= 0 ? baris[aktif] : null;
            var keterangan = sorot
                ? sorot.tanggal + ' · masuk ' + rupiah(sorot.masuk) + ' · keluar ' + rupiah(sorot.keluar)
                : 'Sorot atau fokuskan satu batang untuk melihat angkanya.';

            return html`<div className="adm-chart__inner">
                <div className="adm-chart__bar">
                    <div className="adm-chart__seg" role="group" aria-label="Rentang grafik">
                        ${RENTANG.map(function (jumlah) {
                            return html`<button
                                key=${jumlah}
                                type="button"
                                className="adm-chart__segbtn"
                                aria-pressed=${rentang === jumlah ? 'true' : 'false'}
                                onClick=${function () { setRentang(jumlah); setAktif(-1); }}
                            >${jumlah} hari</button>`;
                        })}
                    </div>
                    <p className="adm-chart__sum">${rentang} hari · masuk ${rupiah(ringkas.masuk)} · keluar ${rupiah(ringkas.keluar)}</p>
                </div>

                <div className="adm-bars adm-bars--live" role="group"
                    aria-label=${'Grafik arus kas ' + rentang + ' hari, ' + baris.length + ' batang'}
                    data-sorot=${aktif >= 0 ? 'true' : 'false'} ref=${wadah}>
                    ${simpul}
                </div>

                <p className="adm-chart__tip" role="status" aria-live="polite">${keterangan}</p>
            </div>`;
        }

        ReactDOM.createRoot(host).render(html`<${Grafik} />`);
    }

    /* ── 2. HUD pantau: menempel selama halaman digulir ──────────────────── */

    function pasangHud() {
        var hud = document.querySelector('[data-dash-hud]');
        var petak = document.querySelector('.dash-kpis');
        var dasar = document.querySelector('.dash-side') || document.querySelector('.dash-board');
        if (!hud || !petak || !dasar || !('IntersectionObserver' in window)) return;

        var topbar = document.querySelector('.adm-topbar');

        // Tinggi topbar bisa berubah (judul, zoom, rotasi layar), jadi jarak
        // tempel diukur ulang, bukan dipatok di CSS.
        function ukur() {
            var bawah = topbar ? Math.max(0, Math.round(topbar.getBoundingClientRect().bottom)) : 0;
            hud.style.setProperty('--dash-hud-top', bawah + 'px');
        }

        ukur();
        hud.setAttribute('data-siap', 'true');

        var lewatPetak = false;
        var adaDasar = true;

        function atur() {
            hud.setAttribute('data-on', lewatPetak && adaDasar ? 'true' : 'false');
        }

        // Dua pengamat, dua keadaan: petak metrik sudah lewat ke atas, dan dasar
        // dasbor belum lewat. HUD hidup hanya ketika keduanya benar.
        new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                lewatPetak = !entry.isIntersecting && entry.boundingClientRect.top < 0;
            });
            atur();
        }, { threshold: 0 }).observe(petak);

        new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                adaDasar = entry.isIntersecting;
            });
            atur();
        }, { threshold: 0 }).observe(dasar);

        ['resize', 'orientationchange'].forEach(function (nama) {
            window.addEventListener(nama, ukur, { passive: true });
        });
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(ukur);
    }

    /* ── 2. Antrean tugas: saring + sorot ────────────────────────────────── */

    function pasangAntrean() {
        var wadah = document.querySelector('[data-dash-queue]');
        if (!wadah) return;

        var baris = Array.prototype.slice.call(wadah.querySelectorAll('[data-dash-row]'));
        var chip = Array.prototype.slice.call(wadah.querySelectorAll('[data-dash-chip]'));
        var bagian = Array.prototype.slice.call(wadah.querySelectorAll('[data-dash-part]'));
        var status = wadah.querySelector('[data-dash-status]');
        if (!baris.length || !chip.length) return;

        var aktif = -1;

        function sorot(mana) {
            baris.forEach(function (li, i) {
                li.classList.toggle('is-sorot', mana >= 0 && i === mana);
            });
            bagian.forEach(function (seg, i) {
                seg.classList.toggle('is-sorot', mana >= 0 && i === mana);
            });
            chip.forEach(function (tombol, i) {
                tombol.classList.toggle('is-sorot', mana >= 0 && i === mana);
            });
        }

        function label(nomor) {
            var tombol = chip[nomor];
            return tombol ? (tombol.getAttribute('title') || '').replace(/^Saring:\s*/, '') : '';
        }

        function teruskan() {
            baris.forEach(function (li, i) {
                li.hidden = aktif >= 0 && i !== aktif;
            });
            chip.forEach(function (tombol, i) {
                tombol.setAttribute('aria-pressed', i === aktif ? 'true' : 'false');
            });
            if (status) {
                status.textContent = aktif < 0
                    ? 'Semua ' + baris.length + ' jenis tugas ditampilkan.'
                    : 'Menyaring antrean: ' + label(aktif) + '. Tekan chip yang sama untuk menampilkan semuanya.';
            }
        }

        chip.forEach(function (tombol, i) {
            ['pointerenter', 'focus'].forEach(function (nama) {
                tombol.addEventListener(nama, function () { sorot(i); });
            });
            ['pointerleave', 'blur'].forEach(function (nama) {
                tombol.addEventListener(nama, function () { if (aktif < 0) sorot(-1); });
            });
            tombol.addEventListener('click', function () {
                aktif = aktif === i ? -1 : i;
                sorot(aktif < 0 ? -1 : i);
                teruskan();
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && aktif >= 0) {
                aktif = -1;
                sorot(-1);
                teruskan();
            }
        });

        teruskan();
    }

    /* ── 3b. Cahaya petak mengikuti kursor ───────────────────────────────── */

    function pasangCahaya() {
        if (reduced()) return;
        if (!window.matchMedia || !window.matchMedia('(hover: hover)').matches) return;

        var kartu = document.querySelectorAll('.dash-kpi');
        Array.prototype.forEach.call(kartu, function (el) {
            var menunggu = 0;

            el.addEventListener('pointermove', function (event) {
                // Satu pembaruan per bingkai: pointermove bisa datang puluhan
                // kali per detik, dan menulis dua properti CSS tiap kali
                // memaksa tata letak ulang di tengah gulir.
                if (menunggu) return;
                menunggu = window.requestAnimationFrame(function () {
                    menunggu = 0;
                    var kotak = el.getBoundingClientRect();
                    el.style.setProperty('--mx', Math.round(event.clientX - kotak.left) + 'px');
                    el.style.setProperty('--my', Math.round(event.clientY - kotak.top) + 'px');
                });
            });
        });
    }

    /* ── 4. Koreografi GSAP ──────────────────────────────────────────────── */

    function pemicu(el) {
        if (!window.ScrollTrigger || !el) return undefined;
        return { trigger: el, start: 'top 88%', once: true };
    }

    function angkaBerjalan(el, nilai, akhiran, opsi) {
        var gsap = window.gsap;
        var tujuan = Number(nilai);
        if (!gsap || !el || !isFinite(tujuan)) return;

        if (tujuan <= 0) {
            el.textContent = pemformat.format(0) + akhiran;
            return;
        }

        var wadah = { v: 0 };
        el.textContent = pemformat.format(0) + akhiran;

        gsap.to(wadah, {
            v: tujuan,
            duration: 1.1,
            ease: 'power2.out',
            scrollTrigger: pemicu(opsi && opsi.el ? opsi.el : el),
            onUpdate: function () {
                el.textContent = pemformat.format(Math.round(wadah.v)) + akhiran;
            },
            onComplete: function () {
                el.textContent = pemformat.format(tujuan) + akhiran;
            }
        });
    }

    function judulDipecah(gsap) {
        var h1 = document.querySelector('.adm-page-head h1');
        if (!h1 || !window.SplitText) return;

        try {
            if (gsap.registerPlugin) gsap.registerPlugin(window.SplitText);
            var pecah = window.SplitText.create(h1, { type: 'words', aria: 'auto', mask: 'words' });
            gsap.from(pecah.words, {
                yPercent: 110,
                opacity: 0,
                duration: 0.65,
                ease: 'power3.out',
                stagger: 0.05
            });
        } catch (err) {
            /* Gagal memecah judul bukan masalah: teksnya tetap utuh. */
        }
    }

    function gerak() {
        var gsap = window.gsap;
        if (!gsap || reduced()) return;

        document.body.classList.add('adm-gsap');
        if (window.ScrollTrigger) gsap.registerPlugin(window.ScrollTrigger);

        // Busur jam: dari kosong ke persentase pemakaian, sekali per halaman.
        Array.prototype.forEach.call(document.querySelectorAll('.adm-gauge'), function (kartu) {
            var busur = kartu.querySelector('.adm-gauge__value');
            if (busur) {
                var akhir = parseFloat(window.getComputedStyle(busur).strokeDashoffset);
                if (isFinite(akhir)) {
                    gsap.fromTo(busur, { strokeDashoffset: 264 }, {
                        strokeDashoffset: akhir,
                        duration: 1.15,
                        ease: 'power2.out',
                        scrollTrigger: pemicu(kartu)
                    });
                }
            }

            var persen = kartu.querySelector('[data-adm-persen]');
            if (persen) {
                angkaBerjalan(persen, persen.getAttribute('data-adm-persen'), '%', { el: kartu });
            }
        });

        // Batang cadangan (React tidak berjalan): tumbuh berurutan dari bawah.
        var cadangan = document.querySelectorAll('.adm-bars:not(.adm-bars--live) .adm-bars__fill');
        if (cadangan.length) {
            gsap.from(cadangan, {
                scaleY: 0,
                transformOrigin: '50% 100%',
                duration: 0.55,
                ease: 'power2.out',
                stagger: 0.05,
                scrollTrigger: pemicu(cadangan[0])
            });
        }

        // Angka utama: setiap petak metrik berjalan dari nol, sekali saat masuk layar.
        Array.prototype.forEach.call(document.querySelectorAll('[data-adm-nilai]'), function (angka) {
            angkaBerjalan(angka, angka.getAttribute('data-adm-nilai'), '', { el: angka.closest('.dash-kpi') });
        });

        judulDipecah(gsap);
    }

    /* ── 5. Mulai ────────────────────────────────────────────────────────── */

    function mulai() {
        pasangGrafik();
        pasangHud();
        pasangAntrean();
        pasangCahaya();
        gerak();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mulai, { once: true });
    } else {
        mulai();
    }
})();
