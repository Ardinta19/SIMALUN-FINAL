/*
 * Pembaruan tanpa muat ulang halaman (putaran 57).
 *
 * Kenapa penjajakan berkala, bukan WebSocket/SSE: hosting produksi hanya PHP
 * biasa — tanpa proses pekerja tetap, tanpa Redis. Setiap mekanisme yang butuh
 * koneksi menganggur akan mati di sana. Penjajakan dua puluh detik dengan
 * respons JSON kecil (satu kueri notifikasi) jauh lebih ringan daripada
 * mewajibkan server tambahan, dan tetap memberi kabar dalam hitungan detik.
 *
 * Aturan yang dipegang skrip ini:
 *
 *  1. Tidak berkedip. Yang diganti hanya potongan HTML yang sidik jarinya
 *     berubah, dengan transisi lembut; tidak ada muat ulang halaman paksa.
 *  2. Tidak merusak isian. Bila ada formulir yang sedang difokus atau sudah
 *     diisi di dalam potongan yang akan diganti, penggantian ditunda dan
 *     pengguna diberi tahu lewat pita kecil, bukan form yang hilang.
 *  3. Hemat. Berhenti saat tab disembunyikan, menyapa lagi begitu tab aktif
 *     atau jendela difokus, dan memakai satu permintaan sekaligus.
 *  4. Tenang bagi pembaca layar. Kabar masuk lewat live region `polite`;
 *     penggantian HTML tidak mengumumkan apa pun kecuali tahapnya berubah.
 */
(function () {
    'use strict';

    var configNode = document.getElementById('bk-realtime-config');
    if (!configNode) return;

    var config;
    try {
        config = JSON.parse(configNode.textContent || '{}');
    } catch (e) {
        return;
    }
    if (!config || !config.notifUrl) return;

    var reduceMotion = false;
    try {
        reduceMotion = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    } catch (e) {}

    var interval = Math.max(8000, parseInt(config.interval, 10) || 20000);
    var isAdmin = config.variant === 'admin';

    var lastNotificationId = null;   // id kabar terbaru yang sudah ditampilkan
    var lastUnread = null;           // angka belum dibaca yang sedang tampil
    var unitVersions = {};           // id unit -> sidik jari yang sedang tampil
    var unitKeys = {};               // id unit -> kata kunci tahap yang tampil
    var unitChecking = {};           // id unit -> sedang menjajaki
    var units = Array.isArray(config.units) ? config.units : [];

    // Tahap yang sedang tampil di layar dibaca dari DOM, bukan ditebak: tanpa
    // titik awal ini, perubahan pertama setelah halaman dibuka akan dianggap
    // "belum ada pembanding" dan pitanya tidak muncul.
    (function () {
        var kotak = document.querySelectorAll('[data-live-unit][data-live-key]');
        for (var i = 0; i < kotak.length; i++) {
            unitKeys[kotak[i].getAttribute('data-live-unit')] = kotak[i].getAttribute('data-live-key');
        }
    }());
    var notifTimer = null;
    var unitTimer = null;

    /* ------------------------------------------------------------------ */
    /* Pita kabar (toast)                                                  */
    /* ------------------------------------------------------------------ */
    var toastHost = null;

    function host() {
        if (toastHost) return toastHost;
        toastHost = document.createElement('div');
        toastHost.className = 'bk-live-toasts';
        toastHost.setAttribute('role', 'status');
        toastHost.setAttribute('aria-live', 'polite');
        toastHost.setAttribute('aria-atomic', 'false');
        document.body.appendChild(toastHost);
        return toastHost;
    }

    function toast(title, message, url, tone) {
        var node = document.createElement('div');
        node.className = 'bk-live-toast' + (tone ? ' bk-live-toast--' + tone : '');

        var body = document.createElement('div');
        body.className = 'bk-live-toast__body';

        var strong = document.createElement('strong');
        strong.className = 'bk-live-toast__title';
        strong.textContent = title;
        body.appendChild(strong);

        if (message) {
            var p = document.createElement('span');
            p.className = 'bk-live-toast__msg';
            p.textContent = message;
            body.appendChild(p);
        }

        if (url) {
            var a = document.createElement('a');
            a.className = 'bk-live-toast__link';
            a.href = url;
            a.textContent = isAdmin ? 'Buka' : 'Lihat';
            body.appendChild(a);
        }

        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'bk-live-toast__close';
        close.setAttribute('aria-label', 'Tutup pemberitahuan');
        close.innerHTML = '&times;';

        node.appendChild(body);
        node.appendChild(close);
        host().appendChild(node);

        if (!reduceMotion) {
            requestAnimationFrame(function () { node.classList.add('is-in'); });
        } else {
            node.classList.add('is-in');
        }

        var timer = null;
        function dismiss() {
            if (timer) clearTimeout(timer);
            node.classList.remove('is-in');
            setTimeout(function () {
                if (node.parentNode) node.parentNode.removeChild(node);
            }, reduceMotion ? 0 : 220);
        }
        close.addEventListener('click', dismiss);
        node.addEventListener('mouseenter', function () { if (timer) clearTimeout(timer); });
        node.addEventListener('mouseleave', function () { timer = setTimeout(dismiss, 3000); });
        timer = setTimeout(dismiss, url ? 9000 : 7000);
    }

    /* ------------------------------------------------------------------ */
    /* Strip "ada pembaruan lain"                                          */
    /* ------------------------------------------------------------------ */
    function strip(scope) {
        if (!scope || scope.querySelector('.bk-live-strip')) return;

        // Satu simpul per kartu unit: menutup pita di satu unit tidak boleh
        // ikut menghapus pita di unit lain.
        var kotak = document.createElement('div');
        kotak.className = 'bk-live-strip';
        kotak.setAttribute('role', 'status');

        var text = document.createElement('span');
        text.textContent = 'Ada pembaruan lain di halaman ini.';
        kotak.appendChild(text);

        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'bk-live-strip__btn';
        button.textContent = 'Segarkan tampilan';
        button.addEventListener('click', function () {
            window.location.reload();
        });
        kotak.appendChild(button);

        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'bk-live-strip__close';
        close.setAttribute('aria-label', 'Tutup pemberitahuan');
        close.innerHTML = '&times;';
        close.addEventListener('click', function () {
            if (kotak.parentNode) kotak.parentNode.removeChild(kotak);
        });
        kotak.appendChild(close);

        // Ditempel langsung di kartu unit yang berubah, bukan melayang di atas
        // layar: letaknya menjelaskan bagian mana yang perlu disegarkan, dan
        // tidak menutupi tombol navigasi di ponsel.
        scope.insertBefore(kotak, scope.firstChild);
    }

    /* ------------------------------------------------------------------ */
    /* Lencana angka belum dibaca                                          */
    /* ------------------------------------------------------------------ */
    function applyBadges(count) {
        var nodes = document.querySelectorAll('[data-live-notif-count]');
        for (var i = 0; i < nodes.length; i++) {
            var node = nodes[i];
            node.textContent = count > 99 ? '99+' : String(count);
            if (count > 0) {
                node.removeAttribute('hidden');
            } else {
                node.setAttribute('hidden', 'hidden');
            }
            node.setAttribute('data-value', String(count));
        }

        // Judul/label ikut diperbarui supaya pembaca layar menyebut angka baru.
        var labels = document.querySelectorAll('[data-live-notif-label]');
        for (var j = 0; j < labels.length; j++) {
            var target = labels[j];
            var text = target.getAttribute('data-live-notif-label') || '';
            target.setAttribute('aria-label', text + (count ? ', ' + count + ' belum dibaca' : ''));
        }
    }

    /* ------------------------------------------------------------------ */
    /* Daftar notifikasi: sisipkan kabar baru di puncak daftar             */
    /* ------------------------------------------------------------------ */
    function itemNode(item) {
        if (document.querySelector('[data-notif-id="' + item.id + '"]')) return null;
        if (!item.html) return null;

        // Markup datang dari server (satu sumber dengan halaman daftar), jadi
        // tidak ada salinan kelas di JavaScript yang bisa menyimpang.
        var shell = document.createElement('div');
        shell.innerHTML = item.html;
        var node = shell.firstElementChild;
        if (!node) return null;
        node.setAttribute('data-notif-id', item.id);
        node.classList.add('bk-live-item');
        return node;
    }

    function prependItems(items) {
        var list = document.querySelector('[data-live-notif-list]');
        if (!list) return 0;

        var added = 0;
        for (var i = items.length - 1; i >= 0; i--) {
            var node = itemNode(items[i]);
            if (!node) continue;
            list.insertBefore(node, list.firstChild);
            added++;
        }

        if (added && !reduceMotion) {
            var first = list.firstElementChild;
            if (first && first.classList.contains('bk-live-item')) {
                first.classList.add('is-fresh');
            }
        }

        return added;
    }

    /* ------------------------------------------------------------------ */
    /* Unit: ganti potongan HTML yang berubah                              */
    /* ------------------------------------------------------------------ */
    function formBusy(container) {
        if (!container) return false;
        if (container.querySelector('[data-live-freeze]')) return true;
        if (container.matches(':focus-within')) return true;

        var fields = container.querySelectorAll('input, textarea, select');
        for (var i = 0; i < fields.length; i++) {
            var field = fields[i];
            if (field.type === 'hidden' || field.type === 'submit' || field.type === 'button') continue;
            if (field.type === 'checkbox' || field.type === 'radio') {
                if (field.checked !== field.defaultChecked) return true;
            } else if ((field.value || '') !== (field.defaultValue || '')) {
                return true;
            }
        }

        return false;
    }

    function swap(container, html) {
        if (!container || typeof html !== 'string' || html === '') return false;
        container.innerHTML = html;

        // Panel admin memakai animasi reveal: elemen `[data-adm-reveal]` baru
        // mulai dari opacity 0 dan hanya terlihat setelah kelas `is-in`.
        // Tanpa baris ini, isi yang baru diganti akan tidak terlihat sama
        // sekali sampai halaman dimuat ulang.
        var reveal = container.querySelectorAll('[data-adm-reveal]');
        for (var r = 0; r < reveal.length; r++) {
            reveal[r].classList.add('is-in');
        }
        if (container.hasAttribute('data-adm-reveal')) {
            container.classList.add('is-in');
        }

        if (!reduceMotion) {
            container.classList.remove('is-updated');
            // Membaca satu properti memaksa peramban menutup animasi lama,
            // sehingga animasi berikutnya dimulai dari awal (bukan diam karena
            // kelas yang sama baru saja dipasang).
            void container.offsetWidth;
            container.classList.add('is-updated');
        }
        return true;
    }

    function applyUnit(id, data) {
        if (!data || typeof data.version !== 'string') return;

        var first = unitVersions[id] === undefined;
        var changed = !first && data.version !== unitVersions[id];
        unitVersions[id] = data.version;

        if (first || !changed) return;

        var scope = document.querySelector('[data-live-unit="' + id + '"]');
        var journeyBox = scope ? scope.querySelector('[data-live-journey]') : null;
        var nextBox = scope ? scope.querySelector('[data-live-nextstep]') : null;

        swap(journeyBox, data.journey);

        // Tanggal yang tampil di bagian info dan bagian ubah jadwal harus
        // berbunyi sama dengan tanggal yang baru disetujui admin.
        if (typeof data.dates_html === 'string' && data.dates_html !== '') {
            var dates = document.querySelectorAll('[data-live-dates]');
            for (var i = 0; i < dates.length; i++) {
                dates[i].innerHTML = data.dates_html;
            }
        }

        if (nextBox) {
            if (data.next_step) {
                if (formBusy(nextBox)) {
                    // Sekali saja: penjajakan berulang tidak boleh mengulang
                    // pita yang sama setiap enam belas detik.
                    if (!nextBox.hasAttribute('data-live-pending')) {
                        nextBox.setAttribute('data-live-pending', '1');
                        toast(
                            'Ada pembaruan pesanan',
                            'Panel ini sedang kamu isi, jadi belum diganti. Selesaikan dulu, lalu segarkan bila perlu.',
                            null,
                            'quiet'
                        );
                    }
                } else {
                    swap(nextBox, data.next_step);
                    nextBox.removeAttribute('data-live-pending');
                }
            } else if (!formBusy(nextBox)) {
                // Panel tindakan tidak lagi berlaku (mis. tahap sudah lewat):
                // dikosongkan, bukan dibiarkan menampilkan tombol basi.
                nextBox.innerHTML = '';
            }
        }

        // Pita hanya untuk perubahan TAHAP, bukan setiap perubahan tanggal atau
        // catatan: kabar biasa sudah datang lewat lonceng, dan dua pita untuk
        // satu kejadian hanya membuat layar berisik.
        var kunciBaru = String(data.journey_key || '');
        var kunciLama = unitKeys[id];
        unitKeys[id] = kunciBaru;

        if (kunciLama !== kunciBaru) {
            var tujuan = data.page_url || null;
            if (tujuan && tujuan.split('#')[0] === window.location.pathname) tujuan = null;

            // Tahap berubah berarti bagian lain di halaman ini (pembayaran,
            // desain, riwayat) juga mungkin berubah, dan bagian itu tidak
            // diganti otomatis. Strip kecil memberi jalan satu klik — tanpa
            // memuat ulang halaman secara diam-diam di tengah pekerjaan.
            strip(scope);

            toast(
                isAdmin ? 'Pesanan diperbarui' : 'Pesananmu diperbarui',
                data.journey_label ? ('Sekarang: ' + data.journey_label + '.') : '',
                tujuan,
                'quiet'
            );
        }
    }

    /* ------------------------------------------------------------------ */
    /* Jaringan                                                            */
    /* ------------------------------------------------------------------ */
    function getJson(url) {
        if (!window.fetch) return Promise.reject(new Error('fetch tidak tersedia'));

        // Batas waktu: tanpa ini, satu permintaan yang menggantung membuat
        // penjajakan unit itu berhenti selamanya (penanda "sedang menjajaki"
        // tidak pernah dilepas).
        var kendali = ('AbortController' in window) ? new AbortController() : null;
        var jam = kendali ? setTimeout(function () { kendali.abort(); }, 12000) : null;

        return fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            cache: 'no-store',
            signal: kendali ? kendali.signal : undefined
        }).then(function (response) {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        }).then(function (data) {
            if (jam) clearTimeout(jam);
            return data;
        }, function (galat) {
            if (jam) clearTimeout(jam);
            throw galat;
        });
    }

    function pollNotifications() {
        getJson(config.notifUrl).then(function (data) {
            if (!data || typeof data.unread !== 'number') return;

            applyBadges(data.unread);

            var items = Array.isArray(data.items) ? data.items : [];
            if (lastNotificationId === null) {
                // Penjajakan pertama hanya mencatat titik mulai: daftar di layar
                // sudah memuat kabar itu, jadi menyisipkannya lagi akan
                // menggandakan baris yang sama.
                lastNotificationId = items.length ? parseInt(items[0].id, 10) || 0 : 0;
                lastUnread = data.unread;
                return;
            }

            var fresh = items.filter(function (item) {
                return (parseInt(item.id, 10) || 0) > lastNotificationId;
            });

            if (fresh.length) {
                lastNotificationId = Math.max.apply(null, fresh.map(function (item) {
                    return parseInt(item.id, 10) || 0;
                }));
                var tersisip = prependItems(fresh.slice().reverse());

                // Di halaman kotak masuk, barisnya sudah muncul di daftar dan
                // diumumkan lewat live region; pita tambahan hanya mengulang
                // kabar yang sama.
                if (config.inbox && tersisip > 0) {
                    lastUnread = data.unread;
                    return;
                }

                // Satu pita untuk sekumpulan kabar: lima kabar sekaligus tidak
                // boleh menutupi setengah layar.
                if (fresh.length === 1) {
                    toast(fresh[0].title, fresh[0].message, fresh[0].url);
                } else {
                    toast(
                        fresh.length + ' pembaruan baru',
                        fresh[0].title + (fresh.length > 1 ? ' dan ' + (fresh.length - 1) + ' lainnya.' : '.'),
                        fresh[0].url
                    );
                }
            }

            lastUnread = data.unread;
        }).catch(function () {
            // Jaringan putus sesaat bukan alasan menakut-nakuti pengguna:
            // penjajakan berikutnya akan mencoba lagi.
        });
    }

    function pollUnit() {
        units.forEach(function (unit) {
            var id = String(unit.id);
            if (unitChecking[id]) return;
            unitChecking[id] = true;

            getJson(unit.url).then(function (data) {
                applyUnit(id, data);
            }).catch(function () {
            }).then(function () {
                unitChecking[id] = false;
            });
        });
    }

    /* ------------------------------------------------------------------ */
    /* Penjadwalan                                                         */
    /* ------------------------------------------------------------------ */
    function hidden() {
        return document.visibilityState === 'hidden';
    }

    function start() {
        stop();
        notifTimer = setInterval(function () {
            if (!hidden()) pollNotifications();
        }, interval);

        if (units.length) {
            unitTimer = setInterval(function () {
                if (!hidden()) pollUnit();
            }, Math.max(12000, Math.round(interval * 0.8)));
        }
    }

    function stop() {
        if (notifTimer) clearInterval(notifTimer);
        if (unitTimer) clearInterval(unitTimer);
        notifTimer = unitTimer = null;
    }

    // Begitu tab terlihat atau jendela difokus, jangan tunggu sisa interval:
    // pengguna yang kembali ke tab ingin melihat keadaan sekarang.
    function wake() {
        if (hidden()) return;
        pollNotifications();
        pollUnit();
    }

    document.addEventListener('visibilitychange', function () {
        if (!hidden()) wake();
    });
    window.addEventListener('focus', wake);
    window.addEventListener('online', wake);

    // Halaman yang sedang dikirim (form) tidak perlu penjajakan: hasil kiriman
    // akan memuat halaman baru, dan dua permintaan bersamaan hanya menambah
    // beban tanpa memberi kabar.
    document.addEventListener('submit', function (event) {
        if (event.target && event.target.closest && event.target.closest('[data-live-ignore]')) return;
        stop();
        setTimeout(start, 8000);
    }, true);

    start();

    // Penggantian tertunda dibereskan saat pengguna selesai mengetik dan
    // meninggalkan panel: sekali saja, bukan berulang.
    document.addEventListener('focusout', function (event) {
        var box = event.target && event.target.closest ? event.target.closest('[data-live-nextstep][data-live-pending]') : null;
        if (!box) return;
        setTimeout(function () {
            if (!formBusy(box)) box.removeAttribute('data-live-pending');
        }, 400);
    });
})();
