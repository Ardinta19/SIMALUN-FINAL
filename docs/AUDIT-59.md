# AUDIT 59 — Guest & auth (putaran 64)

Langkah kedua alur: **guest → auth**. Putaran ini menyelesaikan bagian **auth**
sampai ke detailnya; bagian **guest** sudah diaudit dan pekerjaannya dicatat di
bagian 4 untuk putaran berikutnya.

---

## 1. Temuan utama: lima layar masuk, tiga bahasa visual

| Layar | Rupa sebelum |
|---|---|
| Masuk (`/login`) | latar wine penuh + kartu kaca, aksen **cyan** `#90e0ef` |
| Daftar (`/register`) | salinan rupa masuk (± 800 baris CSS sebaris, aksen cyan yang sama) |
| Lupa / atur ulang sandi | panel terbelah **krem** (`.auth-shell`) — bahasa visual ketiga |
| Konfirmasi sandi | kartu abu-abu bawaan **Breeze** (`x-guest-layout` versi lama) |
| Verifikasi email | sama dengan konfirmasi |

Pelanggan yang lupa sandi berpindah dari kartu kaca wine → panel krem → kartu
abu-abu dalam satu alur. Tidak ada satu pun alasan produk untuk itu; semuanya
sisa dari dua generasi kode yang berbeda.

## 2. Yang disatukan

Satu cangkang untuk **lupa sandi, atur ulang sandi, konfirmasi sandi, dan
verifikasi email**:

- `public/css/berkah-auth-shell.css` — rupa halaman masuk (latar wine, kartu
  kaca, label huruf besar, tombol pil) diangkat menjadi rupa bersama. Palet
  literal, bukan token tema, karena halaman ini selalu gelap-wine di kedua tema
  (teks putih tetap lolos kontras).
- `resources/views/layouts/guest.blade.php` — kini hanya berisi merek, kartu,
  kaki halaman, dan tautan kembali; seluruh gaya berasal dari berkas di atas.
  Tidak ada lagi `<style>` sebaris di view auth.
- `public/js/auth-forms.js` — satu skrip untuk keempat layar.

Akibatnya `auth/forgot-password.blade.php` turun dari 50 baris CSS+markup
tercampur menjadi markup formulir saja, dan `confirm-password` /
`verify-email` tidak lagi memakai komponen bawaan Breeze.

## 3. Detail yang ditutup

| Detail | Sebelum | Sesudah |
|---|---|---|
| Aksen tautan | cyan di atas wine (di luar palet merek) | rose-krem `#ffd3dd`, sama di masuk & daftar |
| Tampilkan kata sandi | hanya di halaman masuk | semua kolom sandi (atur ulang, konfirmasi) |
| Caps Lock | tidak ada tanda | peringatan halus saat Caps Lock menyala |
| Dua sandi sama? | baru ketahuan setelah kirim | dicek saat mengetik, diumumkan `aria-live` |
| Panjang minimal | tidak disebut | `minlength="8"` + petunjuk “Minimal 8 karakter” |
| Keadaan memuat | tidak ada | tombol berputar + `aria-busy`, pulih lewat `pageshow` |
| Sasaran sentuh | tombol ikon 28 px di layar lama | 44 × 44 px (lihat mata, kembali, tautan sekunder) |
| Cincin fokus | bawaan peramban | `outline: 3px solid #fff` — terlihat di atas wine |
| Tagline | ditulis ulang di tiap layar | satu sumber `Laundry::tagline()` di cangkang |
| `noindex` | ditulis di setiap view | diwarisi dari cangkang (dan tetap diuji) |
| Komponen mati | 4 komponen Breeze tak terpakai | dihapus; tes “setiap view bisa dijangkau” kembali hijau |

Halaman **masuk** dan **daftar** sengaja tidak dibongkar pada putaran ini:
keduanya adalah pintu depan dengan animasi splash, dan mengganti strukturnya
tanpa verifikasi visual berisiko lebih besar daripada manfaatnya. Yang diubah
hanya aksen cyan → rose supaya satu keluarga warna dengan cangkang baru.

## 4. Guest: hasil audit (dikerjakan putaran berikutnya)

Yang sudah baik dan **tidak** perlu disentuh:

- Pencarian katalog: tiga pencarian terakhir, saran saat mengetik, koreksi
  salah ketik, “Mencari di: …”, filter aktif yang bisa dilepas satu per satu,
  dan keadaan kosong yang menawarkan tanggal lain.
- Gerak: Lenis + GSAP dimuat lewat `_form_controls`, seluruh animasi menghormati
  `prefers-reduced-motion`.
- Sasaran sentuh navigasi ≥ 44 px; kartu-kartu katalog adalah tautan penuh.

Utang yang dicatat (belum dikerjakan):

1. `catalog/layout.blade.php` menyimpan ± 4 KB CSS sebaris yang menduplikasi
   token (`--wine`, `--line`, `--ink`) — saat token tema berubah, katalog tidak
   ikut. Perlu dipindah ke berkas, seperti yang baru dilakukan pada auth.
2. Kartu produk, halaman detail, dan keranjang perlu satu putaran visual
   (375/768/penuh + tema gelap) sebelum alur checkout.
3. Navigasi pelanggan di ponsel membungkus menjadi dua baris; perlu diputuskan
   apakah tetap dua baris atau diringkas menjadi satu baris dengan “Lainnya”.

## 5. Verifikasi

- `tests/Feature/AuthScreensTest.php` (baru, 4 tes): satu cangkang untuk keempat
  layar, tidak ada `<style>` sebaris, tombol lihat sandi, Caps Lock, `aria-live`
  pada pesan pembanding, 44 px, `prefers-reduced-motion`, aksen rose, dan
  `#ffd3dd` di masuk/daftar.
- Suite sandbox: **369 lulus, 0 gagal, 354 dilewati**.
- Pratinjau statis: `docs/preview/masuk.html` (tiga layar dalam satu halaman,
  memakai CSS asli + `auth-forms.js`).

---

## 6. Kartu katalog di ponsel (pertanyaan pengguna)

Tangkapan layar 375 px memperlihatkan kartu yang terasa "penuh dan aneh". Tiga
sebabnya, semuanya struktural:

1. **Kisi tetap dua kolom sampai 350 px.** Pada 375 px tiap kartu hanya ± 190 px,
   padahal isinya enam baris: kategori, nama, harga, rating, jumlah suka,
   ajakan masuk, stepper jumlah, dan tombol Tambah → kartu setinggi ± 380 px.
2. **Ajakan "Masuk untuk menyukai" berbentuk pil penuh** (`.bk-like`), jadi ia
   terbaca sebagai tombol utama dan mengalahkan tombol **Tambah** yang justru
   aksi sebenarnya. Tiga kontrol bersaing dalam satu kartu selebar 190 px.
3. **Foto produk adalah logo** dengan latar transparan di atas bidang 4:3 merah
   muda, sehingga terbaca sebagai kotak logo raksasa. Ini data, bukan kode —
   menggantinya dengan foto produk (4:3, minimal 800 px) di panel admin akan
   langsung memperbaiki tampilan.

Perbaikan (di `public/css/berkah-experience.css`, `@media (max-width: 620px)`):

- kisi **satu kolom**, kartu **mendatar**: gambar 100 px di kiri, isi di kanan →
  tinggi kartu ± 150 px, dua kali lebih ringkas;
- **stepper jumlah disembunyikan** di kartu: satu ketuk menambah 1 unit, jumlah
  diatur di keranjang yang sudah punya stepper per baris;
- **tombol Tambah** memakai isian wine pekat dengan teks putih — aksi utama
  kartu, termasuk di tema gelap;
- ajakan masuk menjadi **tautan teks** di semua lebar (bukan hanya ponsel);
- **"Belum ada rating" dihapus** bila belum ada ulasan; rating hanya muncul
  kalau memang ada angkanya.

Pratinjau: `docs/preview/katalog.html` (bingkai 375 px dan 768 px, memakai CSS
asli aplikasi).

### 6b. Putaran lanjutan: harga hidup, foto utuh, kisi otomatis

Permintaan pemilik usaha, "kenapa tidak kalau ditambah jadi 2 harganya juga
berubah jadi total sesuai jumlahnya" dan "full size, gambar tidak terpotong,
otomatis terlayout", membatalkan dua keputusan lama:

| Keputusan lama | Sekarang |
|---|---|
| Kolom "Total" yang berubah dicabut (putaran 36) | Total ikut jumlah unit & jumlah hari, tanpa animasi |
| Jumlah kolom dikunci titik henti 4 → 3 → 2 | `repeat(auto-fill, minmax(min(100%, clamp(158px,19vw,250px)), 1fr))` |
| Label "Tambah ke keranjang" (terpotong jadi "Tambah ke…") | Label pendek "Tambah" di dalam kartu; nama lengkap di `aria-label` |

Yang berubah:

1. **`resources/views/catalog/_price.blade.php`** — satu partial harga untuk
   kartu katalog dan halaman detail. Server menulis angka awal (harga × jumlah
   hari bila tanggal dipilih); `data-unit-price`, `data-unit-days`, dan
   `data-unit-label` menjadi bahan hitung skrip.
2. **`public/js/berkah-price.js`** — saat − atau + ditekan (atau isian jumlah
   diketik), baris pertama menjadi total, baris kedua menjelaskan asalnya
   ("Rp 75.000 × 2 unit"), dan keterangan berubah menjadi "untuk 3 hari" bila
   tanggal dipilih. Memakai `Intl.NumberFormat('id-ID')`, `textContent`, dan
   tanpa animasi uang. `pageshow` menggambar ulang setelah tombol kembali.
3. **Kisi otomatis** di `catalog/layout`: dua kolom di ponsel, empat di tablet
   dan desktop, tanpa lonjakan kartu 580 px pada layar 1024–1200 px.
4. **Foto** kartu: `height: auto` + `object-fit: contain` pada bidang 4:3 —
   seluruh foto terlihat, tidak pernah dipotong. Penyebab foto terlihat
   terpotong sebelumnya adalah `height: 100%` pada kartu mendatar.
5. **Kontrol kartu** dirapikan: stepper 38 px, tombol Tambah berisi wine
   (aksi utama), tautan "Masuk untuk menyukai" tetap tautan teks, tombol hati
   pelanggan 32 px.
6. **Tes baru** `tests/Feature/CatalogCardPriceTest.php` (3 tes) mengunci
   partial harga, skrip tanpa animasi, dan kisi otomatis. Dua tes lama
   (`ProductVariantTest`, `CheckoutFlowTest`) diperbarui: harga kini satu
   partial, bukan markup sebaris di dua view.


---

## 7. Tes merah dari mesin pengguna (RentalWaitingQueuesTest)

`tests/Feature/RentalWaitingQueuesTest.php:53` gagal karena dasbor tidak lagi
menyebut "unit dalam toleransi pembayaran" ketika jumlahnya nol: baris berangka
nol disaring, padahal tes (dan catatan P2 di `docs/ALUR-PEMESANAN.md`) meminta
tiga antrean itu selalu terbaca.

Perbaikan yang dipilih menjaga dua keputusan yang tampak bertentangan:

- baris berangka nol tetap **tidak** dipajang (dikunci
  `AdminPolishTest::test_dasbor_tidak_menampilkan_baris_berangka_nol`);
- antrean toleransi pembayaran tetap **disebut** satu kalimat karena batasnya
  H+1 pukul 12.00 WIB: `Tidak ada unit dalam toleransi pembayaran saat ini.`
  (kelas `.dash-queue__idle`, sejajar dengan baris antrean lain).

Kalimat cadangan itu hanya muncul bila kartu berisi baris lain, sehingga kasus
"semua kosong" tetap satu kalimat tenang. Dikunci tes baru
`AdminPolishTest::test_antrean_toleransi_pembayaran_tetap_disebut_saat_nol`.

---

## 8. Angka "scramble" + relayout keranjang

**Permintaan:** saat jumlah ditambah/dikurangi, angka berubah dengan efek
*scramble text*; terapkan juga di halaman pelanggan; keranjang perlu relayout
dan redesign.

### 8.1 Efek angka (`public/js/berkah-scramble.js`)

- `window.bkScramble(elemen, teks)` — digit diacak ± 0,42 detik lalu mendarat.
  Hanya digit yang diganti; `Rp`, titik, dan spasi tetap → **tata letak tidak
  bergeser**. Angka memakai `font-variant-numeric: tabular-nums`.
- Tanpa pustaka, tanpa build step (bukan GSAP ScrambleText); urutan piksel
  dihitung dengan `requestAnimationFrame`, permintaan sebelumnya dibatalkan.
- `prefers-reduced-motion: reduce` → angka langsung ditulis.
- Pembaca layar: `aria-live` dimatikan selama digit diacak, dinyalakan lagi
  **sebelum** angka final ditulis → satu perubahan, satu pengumuman.

Dipasang di dua tempat:

| Tempat | Berkas | Angka |
|---|---|---|
| Kartu katalog & halaman detail | `berkah-price.js` | total harga (unit × jumlah × hari) |
| Keranjang | `berkah-cart-live.js` | jumlah unit baris, subtotal, total, penghitung kepala halaman |

Keputusan putaran 39 ("angka uang tidak dianimasikan") tidak dibatalkan
seluruhnya: yang dilarang adalah *pop* — angka membesar/berkedip dan menggeser
mata (`.is-updated`, `@keyframes bk-total-pop`). Tes `CartQuietNumbersTest`
diperbarui: pop tetap dilarang, scramble diwajibkan, `aria-live` tetap ada.

### 8.2 Keranjang (`resources/views/catalog/cart.blade.php`)

| Sebelum | Sesudah |
|---|---|
| Satu kolom 900 px; total & tombol lanjut jauh di bawah daftar | ≥ 960 px: daftar di kiri, ringkasan **menempel** di kanan (336 px) |
| Semua isi baris menumpuk dalam satu kolom teks | Dua bagian per baris: identitas papan (atas) · baris kendali stepper + subtotal + aksi (bawah, bergaris pemisah) |
| Tanggal pilihan berupa kalimat panjang | Chip bertanggal dengan ikon kalender |
| Foto 112 px `contain` | 96 px (72 px di ponsel) `contain`, tidak dipotong |
| Penghitung unit berupa strip penuh | Menempel pada judul sebagai chip "3 unit · di keranjang" |
| Keranjang kosong: kartu teks | Kartu tenang dengan ikon, satu kalimat, satu tombol |

Kelas penanda tetap: `card body cart-item`, `cart-qty`, `bk-qty-num`,
`cart-subtotal`, `data-cart-*`, `id="cart-next"` — skrip keranjang dan tes lama
tidak perlu diubah. Tema gelap: permukaan ringkasan, chip tanggal, dan keadaan
kosong memakai `--theme-*` (aksen memakai `--theme-accent-light` yang
saturasinya sudah diturunkan).

Pratinjau: `docs/preview/keranjang.html` (375 px dan 1100 px, angka bisa
ditekan − / +).

## 9. Penyempurnaan keranjang setelah relayout

Empat hal kecil yang mudah terlewat, semuanya diperiksa ulang:

1. **Tidak berkedip saat halaman dibuka.** `bkScramble()` memanggil dirinya
   sendiri untuk setiap angka saat `DOMContentLoaded`; karena angkanya memang
   sudah benar, kini ada penjagaan
   `node.textContent === target && !options.force` → langsung berhenti. Animasi
   hanya berjalan bila angka benar-benar berubah (`{force: true}` untuk memaksa).
2. **Sasaran tap 44 px.** Di kepala keranjang tautan "kembali"/penghitung kini
   `min-height: 32px` + `inline-flex`; tombol ‑ / + di baris keranjang dan
   "Hapus unit" naik ke `min-height: 44px` — tiga aksi berdempet dalam satu baris
   tetap nyaman di jempol.
3. **Digit tabular.** `.bk-items__price` (dipakai keranjang, checkout, pesanan,
   admin) dan seluruh angka uang keranjang memakai `font-variant-numeric:
   tabular-nums`, jadi lebar angka tidak melompat saat digit acak berganti.
4. **Persentase checkout.** Bilah kemajuan di `/checkout` sekarang ikut memakai
   efek acak (`[data-co-progress-pct]`), dengan `textContent` sebagai cadangan
   bila skrip gagal dimuat; `aria-valuenow` pada `role="progressbar"` tetap
   sumber kebenaran untuk pembaca layar.

`.bk-cart-count` dibiarkan di `berkah-theme.css` meski keranjang baru tidak
memakainya lagi: `UiKitTest::test_catalog_secondary_text_has_dark_values`
mengunci pasangan gelapnya. Kelas `bk-cart-heading` justru dipasang kembali pada
kepala keranjang supaya kicker dan jarak h1 sama dengan kepala checkout.

Pratinjau kini punya tiga bingkai: ponsel 375 px, desktop 1100 px, dan **tema
gelap 1100 px** (`keranjang-isi.html?dark=1` — pratinjau memasang `data-theme`
sebelum CSS digambar). Kartu katalog juga mendapat bingkai gelap 768 px.

Tes: `ScrambleNumbersTest` bertambah empat — penjagaan teks-sama, efek acak di
checkout, digit tabular, dan sasaran tap keranjang. Total sandbox: **383 lulus,
0 gagal, 354 dilewati**.

## 10. Perapian tampilan checkout

Yang **tidak** berubah: urutan tiga bagian per unit, ketiga tab, semua isian
wajib, lembar persetujuan, tombol kirim, dan perilaku tanpa JavaScript. Yang
diubah hanya bentuk — seluruhnya di CSS, tanpa satu pun perubahan markup
`resources/views/rental/checkout.blade.php`.

| Bagian | Sebelum | Sesudah |
|---|---|---|
| Tab bagian unit | Tiga tautan bergaris bawah, berpadu dengan garis pemisah isian | Satu **segmented control** di dudukan `#fdf5f3`; tab terpilih berbidang putih dengan bayangan tipis |
| Nomor unit | Kotak 38 px berwarna krem datar | Ubin 40 px bergradien hangat, angka `tabular-nums` |
| Label status unit | Hanya warna (wine ↔ hijau) | Ditambah titik 6 px `currentColor` — sinyal kedua untuk buta warna ringan |
| Tautan teks ("Periksa ketersediaan", "Unggah foto referensi") | 40 px | 44 px |
| Tombol Lanjut / Kembali | 46 px, tombol Lanjut selebar isi | 48 px; di ponsel kedua tombol berbagi lebar |
| Kartu kesiapan | Putih, sama seperti kartu lain | Gradien gading–merah muda tipis, garis `#ecd6dc` — blok penutup terasa berbeda |
| Tombol kirim | 50 px | 52 px, teks 1rem, bayangan anggur halus |
| Jarak dua kolom | 336 px / 20 px | 340 px / 24 px |

Tema gelap menyusul: dudukan tab memakai `--theme-surface-2`, tab terpilih
memakai `--theme-card`, kartu kesiapan kembali menjadi `--theme-surface`, dan
garis `bk-co-more__body`/`bk-co-unit__nav` memakai `--theme-line-soft`. Gerak tab
ikut dimatikan di `prefers-reduced-motion`.

Pratinjau baru: `docs/preview/checkout.html` — tiga bingkai (375 px, 1100 px,
gelap 1100 px) di atas `checkout-isi.html`, HTML statis yang memuat CSS dan
`berkah-scramble.js` asli. Tab, tombol Lanjut/Kembali, dan persentase kemajuan
berfungsi, jadi bentuk barunya bisa dicoba sebelum halaman sungguhan dibuka.

Tes: `CheckoutFlowTest` bertambah dua — `test_perapian_tampilan_tidak_mengubah_alur`
(mengunci bentuk tab, sasaran 44 px, CTA 52 px, digit tabular, dan pasangan
gelapnya) serta `test_pratinjau_checkout_memakai_berkas_asli_tanpa_cdn`.
Sandbox: **385 lulus, 0 gagal, 354 dilewati**.

## 11. Penyisiran detail setelah checkout

Empat hal yang hanya terlihat kalau diperiksa satu per satu:

1. **Tab ketiga tidak pernah tersembunyi.** Di bawah 560 px tab checkout dulu
   digeser ke samping (`overflow-x: auto`) sehingga "Serah terima" berada di
   luar layar tanpa petunjuk apa pun. Sekarang tab **membungkus** dan berbagi
   lebar; bonusnya cincin fokus tidak lagi terpotong wadah bergulir.
2. **Jarak kolom kanan tidak dobel.** `.bk-co__aside` memakai `gap: 16px`,
   sedangkan setiap `.bk-co-card` membawa `margin-bottom: 14px` — di dalam grid
   margin tidak menyusut, jadi jaraknya 30 px. Ditambahkan
   `.bk-co__aside > * { margin-bottom: 0 }`.
3. **Tema gelap untuk progres pesanan.** `.bk-progress` (lima langkah),
   `.bk-stage` (bilah ramping), dan `.bk-order-progress` (chip status) memakai
   nilai terang literal: garis `#ecdfe2`, titik `#f4e9e6`, label `#7c6068`,
   petunjuk `#6f5960`. Di atas kartu gelap label 12 px turun di bawah 4,5:1.
   Semua kini memakai token tema (`--theme-line-soft`, `--theme-surface-3`,
   `--theme-brand`, `--theme-ink-mid`, `--theme-accent-text`).
4. **Tinta gelap yang hilang di tema gelap.** `.bk-co-subhead` ("Item
   tambahan" di checkout), `.bk-catalog-hook` + `strong` (kalimat penjaga di
   kartu katalog), dan `.bk-product-assurance` (kotak jaminan di halaman
   detail) memakai tinta `#54051f`/`#7a5c64`. Ketiganya kini memakai
   `--theme-ink`/`--theme-ink-mid`/`--theme-surface-2`.

Sisiran angka: satu aturan `.price, .price__total, .price__per, .price__calc,
.bk-rating-total { font-variant-numeric: tabular-nums }` di `berkah-ui-kit.css`
menutup label harga di luar kartu katalog — keranjang, checkout, dan halaman
pesanan memakai berkas yang sama, jadi tidak perlu diulang per halaman.

Yang diperiksa dan **tidak** perlu diubah: `?v=filemtime` sudah dipasang pada
setiap CSS/JS di kedua layout; `aria-live` pada keranjang dan checkout sudah
tepat; semua animasi checkout hening di `prefers-reduced-motion`; sasaran
sentuh admin sudah naik ke 44 px lewat `@media (pointer: coarse)`.

Tes: `UiKitTest` bertambah satu (`test_progres_pesanan_dan_teks_kartu_punya_padanan_gelap`)
dan `ScrambleNumbersTest` diperluas ke aturan `.price*`. Sandbox: **386 lulus,
0 gagal, 354 dilewati**.

## 12. Pratinjau checkout meniru halaman asli

Versi pertama `docs/preview/checkout-isi.html` hanya menghias: persentase naik
per tab, dan tab diberi centang semata karena berada di kiri tab aktif. Halaman
asli bekerja lain — tab bertanda bila **isian wajib di bagian itu** lengkap,
label unit berbunyi "n isian lagi", dan kemajuan menghitung seluruh isian wajib
di formulir. Sekarang pratinjau memakai logika yang sama:

- isian wajib dihitung dengan `[required]` yang tidak dinonaktifkan;
- tab, label unit, dan butir daftar kesiapan masing-masing bertanda/mundur
  sesuai isinya, bukan urutan tab;
- bilah kemajuan memakai `aria-valuenow`, `aria-valuetext`, kelas `is-complete`,
  dan tombol kirim mendapat `is-ready` hanya saat tidak ada isian kosong;
- tiga tahap (Detail papan → Ketentuan → Kirim) berpindah seperti aslinya, dan
  label tombol Lanjut mengikuti `labels[active]` ("Lanjut ke ketentuan" di
  langkah terakhir).

Diverifikasi tanpa peramban: skrip jsdom memuat berkas pratinjau, mencentang
persetujuan, mengosongkan satu isian, lalu memindahkan tab — **24 pemeriksaan
lolos** (persentase 80% → 100% → 80%, `is-ready`, tiga tahap, tiga label
tombol). Pratinjau juga tinggal satu papan supaya cocok dengan daftar
kesiapan dan ringkasan item.

## 13. Cetakan variabel CSS + pratinjau pesanan admin

**Variabel tanpa definisi.** `var(--token)` yang tidak pernah didefinisikan
tidak memunculkan galat: peramban diam-diam memakai cadangan atau mewarisi nilai
induk. Tiga temuan nyata:

| Temuan | Akibat | Perbaikan |
|---|---|---|
| `var(--adm-fs-13, 13px)` di `berkah-dashboard.css` | Ukuran huruf hanya benar karena cadangan; tokennya tidak ada | `var(--adm-fs-xs, 13px)` |
| `--theme-accent-light` dipakai chip keranjang tanpa definisi | Aksen pink di tema gelap jatuh ke abu `--theme-ink-lt` | didefinisikan `#f3c6d3` di token gelap |
| `--theme-line-strong` dipakai batas ringkasan keranjang | Garis kembali ke `--theme-line` yang lebih pudar | didefinisikan `#5d4550` |

Ditambah `--theme-danger-ink` pada rantai warna galat pemilih tanggal
(`berkah-controls.css`) agar teks galat di tema gelap memakai token bahaya,
bukan aksen merek.

`tests/Feature/CssTokensTest.php` menjaga ini: semua `--token:` di `public/css`
dikumpulkan, setiap `var(--token` dicocokkan, dan token yang memang dipasang
dari markup/skrip (`--mx`, `--bp`, `--adm-i`, `--adm-toast-life`,
`--bk-ribbon-*`, `--dash-hud-top`) didaftarkan satu per satu sebagai pengecualian
yang terlihat di code review.

**Cincin fokus chip antrean.** Di bawah 560 px `.adm-chipbar` menjadi satu baris
bergulir; cincin fokus 3 px terpotong tepi wadah. Ditambahkan
`.adm-chipbar :is(a, button):focus-visible { outline-offset: -3px }` sehingga
pilihan yang sedang difokuskan tetap terlihat saat digeser dengan papan ketik.

**Pratinjau baru: `docs/preview/admin-pesanan.html`.** Empat bingkai — 375,
1024, 1280, dan gelap 1280 — di atas `admin-pesanan-isi.html` yang memakai
markup dan kelas asli `rental/admin.blade.php`: kerangka sidebar 252 px, topbar,
bilah bawah ponsel, antrean kerja berhitung, penyaring, chip keadaan filter, tiga
kartu pesanan (tugas mendesak, tugas tenang, dan pesanan tanpa tugas), serta
paginasi. Dua puluh ikon diambil langsung dari tabel Lucide
(`_icon_glyphs.php`) lewat skrip perakit, bukan digambar ulang — jadi geometri
dan ketebalan garisnya sama dengan aplikasi.

Tes: `PreviewAdminTest` (4 tes) menjaga pratinjau tetap memakai berkas asli,
bebas sintaks Blade/CDN, memuat bagian penting halaman, dan menampilkan empat
bingkai. Sandbox: **392 lulus, 0 gagal, 355 dilewati**.

## 14. Detail pesanan admin: tautan tugas yang mendarat di bagian tertutup

Chip tugas di daftar pesanan menunjuk bagian tertentu:
`#pembayaran-12`, `#ongkos-12`, `#desain-12`, `#riwayat-12`, dan `#unit-12`.
Empat yang pertama adalah **`<details>` yang tertutup**. Sebelumnya:

- peramban menggulir ke judul yang terlipat — admin mendarat di kartu yang
  tampak kosong dan mengira tautannya rusak;
- topbar admin lengket 64 px, sementara `scroll-margin-top` hanya dipasang
  untuk `#main-content` dan `#unit-…`, jadi tiga bagian lain tertutup topbar.

Perbaikan:

1. `berkah-admin.js` bagian **10** — `hashTarget()` membuka `<details>` yang
   dituju (beserta induknya, untuk bagian bersarang), lalu merapikan posisi
   gulir **setelah** bagian itu punya tinggi. Dipanggil saat halaman dimuat,
   saat `hashchange`, dan saat tautan dengan hash yang sama diketuk ulang
   (peramban tidak memicu event apa pun pada kasus terakhir). Gerak gulir
   mengikuti `prefers-reduced-motion`.
2. `berkah-admin.css` — `scroll-margin-top` kini mencakup `[id^="ongkos-"]`,
   `[id^="pembayaran-"]`, `[id^="desain-"]`, dan `[id^="riwayat-"]`.
3. **Baris total tagihan** menjadi bidang sendiri (`.adm-total`): garis aksen
   kiri 3 px, latar `--adm-surface-3`, digit tabular, dan catatan potongan
   voucher sebagai elemen kecil. Kata-katanya tidak berubah sedikit pun.

Diuji tanpa peramban: skrip jsdom memuat `berkah-admin.js` sungguhan, lalu
memeriksa enam keadaan — hash saat dimuat, mengetuk tautan yang sama setelah
bagian ditutup manual, bagian bersarang yang membuka induknya, dan hash tak
dikenal yang tidak menggagalkan apa pun. Hasil: **6 pemeriksaan lolos**.
`AdminDeepLinkTest` mengunci kontrak JS↔CSS↔markup (termasuk `#unit-…`), dan
`ResponsiveLayoutTest` diperbarui mengikuti daftar sasaran yang baru.

**Pratinjau baru: `docs/preview/admin-detail.html`** — 375, 1280, dan gelap
1280. Isinya dua unit dengan dua keadaan: unit siap diserahkan yang **tertahan
pembayaran** (panel langkah berikutnya memblokir tombol, menyebut kurang
Rp 150.000, dan menautkan ke `#pembayaran-12`), serta unit yang masih menunggu
konfirmasi. Bagian ongkos dan pembayaran dibuka supaya baris total dan kartu
bukti bayar terlihat.

Sandbox: **398 lulus, 0 gagal, 355 dilewati**.

## 15. Cetak panel admin dan cincin fokus antrean

**Mencetak dari tema gelap.** `berkah-theme.css` sudah punya blok `@media print`
yang mengembalikan token `--theme-*` ke nilai terang. Masalahnya panel admin
tidak memakai token itu — ia punya `--adm-*` sendiri di `berkah-admin.css`.
Akibatnya mencetak halaman admin dari tema gelap menghasilkan kartu gelap
(tinta tebal) di atas kertas putih, dan sebagian teks terang nyaris hilang.
Kini blok `@media print` admin juga mengembalikan seluruh token `--adm-*`
(permukaan, garis, tinta, wine, serta lima pasangan status) ke nilai terang.
Bilah bawah ponsel (`.adm-bottomnav`) ikut disembunyikan — sebelumnya hanya
sidebar, topbar, toast, aksi, paginasi, latar, dan laci.

**Cincin fokus chip antrean.** `berkah-ui-kit.css` dimuat **sesudah**
`berkah-admin.css` dan memasang cincin fokus global
`html body :is(a, button, summary, input, select, textarea, [tabindex]):focus-visible`
dengan spesifisitas (0,3,1) dan `outline-offset: 2px`. Aturan admin untuk chip
antrean hanya (0,2,1), jadi kalah — padahal `.adm-chipbar` di ponsel menjadi
wadah bergulir yang memotong cincin. Aturan itu dinaikkan menjadi
`html body .adm-app .adm-chipbar :is(a, button):focus-visible` (0,3,3) sehingga
menang tanpa `!important`, dan alasannya ditulis sebagai komentar agar tidak
"dirapikan" kembali oleh penyunting berikutnya.

Dijaga `AdminChromeTest` (2 tes): token cetak + bilah bawah, dan spesifisitas
cincin fokus. Sandbox: **400 lulus, 0 gagal, 355 dilewati**.

## 16. Buku kas: angka dibaca, bukan ditebak

Halaman kas bukan halaman tindakan seperti daftar pesanan — isinya angka. Jadi
yang dirapikan adalah **cara membacanya**, bukan menambah tombol.

### 16.1 Selisih negatif

Dulu nilai negatif dicetak `number_format()`, hasilnya **"Rp -150.000"**: tanda
minus nyempil di antara "Rp" dan angka, terbaca seperti salah ketik. Sekarang
seluruh halaman memakai satu pembantu rupiah yang menaruh tanda di depan
awalan — **"−Rp 150.000"** — dan baris selisih memakai warna
`--adm-danger` karena defisit memang kabar buruk, bukan sekadar angka.

Animasi hitung-naik ikut disesuaikan: `data-prefix-negative="−Rp "` membuat
skrip memakai prefiks itu dan menghitung **nilai mutlak**. Tanpa ini, angka
sempat melintas "Rp -0" di awal animasi lalu mendarat di bentuk yang berbeda
dari hasil server.

### 16.2 Dua kartu, satu bobot

Dulu "Periode dipilih" dan "Periode sebelumnya" adalah dua kartu statistik
setara, masing-masing tiga kotak besar. Enam angka besar di layar, padahal
tiga di antaranya hanya pembanding. Sekarang:

- kartu **Periode dipilih** memuat tiga angka utama dengan ikon Lucide
  (`dollar-sign`, `receipt`, `bar-chart`), penanda arah, dan baris kecil
  "Periode lalu Rp …";
- kartu **Periode sebelumnya** turun derajat: latar sewarna halaman, tanpa
  bayangan, isinya daftar tiga baris (`<dl>`), plus tautan **Buka periode ini**
  yang membawa periode yang sama dengan tanggal acuan digeser ke awal periode
  sebelumnya.

Penanda arah (`+12%`, `−4%`, `tetap`, `baru`) **tidak** diberi warna hijau atau
merah. "Pengeluaran naik" bukan kabar baik dan "pemasukan turun" bukan kabar
buruk, jadi hijau–merah otomatis di sini justru menyesatkan; hanya keadaan
"baru ada" yang diberi nada informasi. Persentasenya untuk mata; satu kalimat
`.bk-sr-only` menyebut angka aslinya ("pemasukan naik 12 persen (Rp 1.150.000
menjadi Rp 1.285.000)") supaya pembaca layar tidak perlu menghitung.

### 16.3 Kolom yang tadinya berbahasa mesin

Kolom **Sumber** menampilkan `rental_payment`, `rental_refund`, `manual` — nilai
basis data. Sekarang label manusia plus penanda asal:

| Nilai | Label | Penanda |
| --- | --- | --- |
| `rental_payment` | Pembayaran sewa | otomatis |
| `rental_refund` | Pengembalian dana | otomatis |
| `manual` | Catatan manual | manual |
| kosong | Catatan lama | manual |

Kategori yang ditulis mesin ikut diterjemahkan (`income` → "Pemasukan sewa",
`pengembalian` → "Pengembalian dana"); kategori yang diketik admin dibiarkan
apa adanya.

### 16.4 Mencegah salah catat sebelum menyimpan

- Kolom **Nominal** memantulkan "Rp 150.000" di bawahnya selagi diketik. Kolom
  `type=number` menampilkan `150000` tanpa pemisah ribuan — di sinilah nol
  sering kelebihan atau kurang. Pantulan ini `aria-hidden`, karena nilai kolom
  aslinya sudah diumumkan saat diketik.
- Sakelar **"bukan pembayaran sewa"** hanya bermakna untuk pemasukan (validasi
  server pun hanya memintanya pada jenis itu). Skrip menyembunyikannya saat
  jenisnya pengeluaran; tanpa JavaScript sakelar tetap tampil, jadi tidak ada
  kolom yang hilang.
- Tombol simpan diberi penjelasan "Catatan yang tersimpan langsung muncul di
  daftar transaksi di bawah."

### 16.5 Keadaan kosong punya jalan keluar

Dulu keadaan kosong hanya memberi tahu tidak ada catatan. Sekarang ada dua
tombol: **Lihat periode sebelumnya** (periode sama, tanggal digeser) dan
**Tambah catatan** (lompat ke formulir; `#tambah-catatan` diberi
`scroll-margin-top` yang sama dengan sasaran lompat lain agar judulnya tidak
tertutup topbar).

### 16.6 Cetak

Lembar kas sering dicetak untuk arsip. Blok cetak kini menyembunyikan toolbar
filter, formulir tambah catatan, ringkasan filter aktif, paginasi, dan penanda
"otomatis/manual" — yang tersisa: ringkasan periode dan tabelnya. Header tabel
tidak lagi `sticky` saat dicetak.

### 16.7 Bukti

- jsdom memuat `public/js/berkah-admin.js` yang sebenarnya: **9 pemeriksaan
  lolos** (tanda minus di depan "Rp", prefiks negatif tidak bocor ke angka
  positif, pantulan nominal, nol tidak dipantulkan, sakelar mengikuti jenis,
  dan markup awal tanpa `hidden`).
- Pratinjau `docs/preview/admin-kas.html` memuat **berkas CSS dan JS asli**:
  **7 pemeriksaan lolos**, termasuk tanpa galat konsol, semua bagian terlihat,
  dan angka statis sudah benar sebelum skrip berjalan.
- `CashBookViewTest` (7 tes) mengunci kaitan Blade ↔ CSS ↔ JS dan kelima
  keadaan pratinjau. `AdminFlowTest` diperbarui mengikuti kontrak pembanding
  yang baru (array, bukan string).

Sandbox: **407 lulus, 0 gagal, 355 dilewati**.

## 17. Jadwal sewa: bulan harus punya bentuk

Halaman jadwal dulu menampilkan **hanya tanggal yang terisi**. Akibatnya bulan
kehilangan bentuknya: admin tidak bisa melihat minggu mana yang padat, tanggal
mana yang kosong, atau di mana "hari ini" berada di antara semua itu — padahal
justru itu yang dicari saat menerima telepon "tanggal 24 masih kosong?".

### 17.1 Kalender indeks

Tabel `adm-monthgrid` di atas daftar: tujuh kolom Senin–Minggu (Senin lebih
dulu, seperti kalender kerja), sel kosong di awal/akhir bulan sebagai
`<td aria-hidden="true">`, dan tiap tanggal berisi angka besar + jumlah unit
sebagai angka kecil. Tiga tingkat intensitas saja:

| Keadaan | Tampilan |
| --- | --- |
| tanpa unit | garis putus-putus, angka tenang |
| terisi (1–2 unit) | latar `--adm-wine-soft` |
| padat (3+ unit) | `--adm-solid` dengan angka putih |

Gradasi sebelas tingkat tidak dipakai: hanya terbaca kalau dibandingkan
berdampingan. Sabtu–Minggu diberi latar `--adm-surface-3` saat kosong, tanpa
arti bisnis apa pun — hanya membantu mata menemukan akhir pekan.

Tanggal yang terisi menjadi tautan ke kartunya di bawah; tanggal kosong tetap
teks, jadi **tidak ada tautan yang mendarat di tempat kosong**. Hari ini
mendapat cincin `--adm-rose` di kalender, `aria-current="date"`, garis tepi kiri
pada kartunya, dan label "· hari ini".

Satu jebakan ikut diperbaiki: kartu hari ini ber-id **`hari-ini`** (dipakai
tombol "Hari ini" dan tautan dasbor), sedangkan kalender sempat menaut ke
`#hari-2026-11-22` yang **tidak pernah ada** — tautannya mati. Sekarang tautan
memilih `#hari-ini` untuk hari ini. `[id^="hari-"]` ikut diberi
`scroll-margin-top` 72 px supaya kartunya tidak tertutup topbar lengket.

### 17.2 Panel pengembalian berkelompok

Panel ini bisa memuat belasan papan dan semuanya tercentang sejak awal. Dua hal
hilang tanpa JavaScript — jumlah yang akan dikirim, dan jalan kembali setelah
beberapa centang dilepas. Sekarang ada penghitung `aria-live` ("3 papan
dipilih") dan tombol yang berganti label **Lepas semua / Pilih semua**.
Tombol kirim dimatikan saat tidak ada yang tercentang. Server tetap mencetak
angka awal yang benar dan tombol toggle ber-atribut `hidden`, jadi tanpa
JavaScript panelnya tetap jujur.

Tabelnya kini `adm-table--stack` dengan `data-label` per sel: di ponsel ia
bertumpuk, bukan menjadi lima kolom yang harus digeser mendatar.

### 17.3 Tanggal kosong: rentang, bukan daftar

Delapan belas butir tanggal sulit dibaca. Sekarang tanggal kosong berurutan
digabung menjadi rentang: **1–13 Nov, 16–19 Nov, 24–30 Nov**. Logikanya
sederhana: berurutan → digabung, selisih lebih dari satu hari → rentang baru.

### 17.4 Cetak

Blok cetak jadwal menyembunyikan toolbar, ringkasan filter, dan panel
pengembalian (panel tindakan, bukan laporan). Kalender tetap tercetak dengan
`break-inside: avoid` — ringkasan bulan di kertas justru berguna.

### 17.5 Navigasi bulan di samping judul

Tombol "Bulan sebelumnya / berikutnya" sudah ada di toolbar, tetapi begitu admin
menggulir ke kalender, kembali ke atas hanya untuk berpindah bulan memutus
alurnya. Dua tombol ikon kini mengapit judul bulan (`← November 2026 →`),
masing-masing berlabel `aria-label` untuk pembaca layar — bukan sekadar tanda
"‹ ›" tanpa nama. Semua parameter filter lain (`status`, `activity`) tetap
dibawa saat berpindah bulan.

### 17.6 Bukti

- jsdom + berkas JS asli pada pratinjau: **18 pemeriksaan lolos** — tanpa galat
  konsol, 30 tanggal, 6 tautan (dan **semua tautannya punya sasaran**), hari ini
  menunjuk `#hari-ini`, tiga sel padat, 24 sel kosong, penghitung/toggle/tombol
  berperilaku benar, dan keadaan kosong tanpa kalender.
- Uji perilaku centang terpisah: **9 pemeriksaan lolos**.
- `ScheduleViewTest` (6 tes) mengunci kaitan Blade ↔ CSS ↔ JS ↔ pratinjau.
- `AdminChromeTest` kini mencari blok cetak utama lewat penandanya, bukan
  "blok cetak pertama" — berkas sudah punya tiga blok cetak.

Pratinjau: `docs/preview/admin-jadwal.html` — 375, 1280, gelap 1280, dan
bulan kosong 1280.

Sandbox: **413 lulus, 0 gagal, 355 dilewati**.

## 18. Lembar cetak: serah terima & pengembalian

Dua halaman ini adalah ujung alur jadwal — dokumen yang dibawa ke lapangan dan
diisi tangan. Keduanya sengaja **tidak memuat theme/UI kit** (dokumen kertas
harus tetap terang dan mandiri), jadi seluruh perbaikannya ada di berkasnya
sendiri.

### 18.1 Identitas dokumen

Dulu lembar tidak menyebut siapa yang mencetak dan kapan. Untuk dokumen yang
menemani serah terima fisik, itu jejak yang hilang. Keduanya kini mencetak
`Dicetak 22/11/2026 14:05 WIB · oleh Sari` — dengan format tanggal-jam yang
sama dengan seluruh aplikasi (`d/m/Y H:i`). Judul dokumen lembar harian juga
disamakan: `<title>` sebelumnya "Lembar harian" sementara h1 dan tautan di
jadwal menyebut "Lembar serah terima".

`<meta name="color-scheme" content="light">` ditambahkan supaya perangkat
bertema gelap tidak membalik warna formulir bawaan saat halaman dibuka.

### 18.2 Kesetiaan cetak

- `@page { margin: 14mm }` — margin kertas ditentukan di sana, bukan oleh
  padding `body`, jadi tidak ada margin ganda.
- `print-color-adjust: exact` — latar kotak peringatan (`#fff3e8`) tetap
  tercetak; tanpa ini peramban membuangnya dan kalimat pentingnya menyatu
  dengan isi lain.
- `thead { display: table-header-group }` di lembar pengembalian: kepala tabel
  berulang di setiap halaman, `tr { break-inside: avoid }` menjaga satu papan
  tidak terbelah dua lembar.
- `h1, h2 { break-after: avoid }` supaya judul tidak tertinggal sendirian di
  dasar halaman.

### 18.3 Lembar serah terima

- **Daftar bernomor.** Nomor dipakai saat menelepon unit ("nomor 3 belum
  datang"). Ditulis sebagai `<ol role="list">` — `role="list"` dipasang karena
  Safari/VoiceOver menghapus semantik daftar saat penandanya dimatikan — dengan
  lencana nomor `aria-hidden` supaya tidak dibacakan dua kali.
- **Bagian kosong tidak dicetak.** Dulu "Pengembalian · 0 unit" ikut tercetak
  hanya untuk menulis satu kalimat kosong. Sekarang bagian tanpa unit
  dilewati (`@continue`), dan bila kedua bagian kosong ada satu kalimat
  penjelasan.
- **Blok tanda tangan** "Yang menyerahkan / Yang menerima", sama seperti lembar
  pengembalian — dulu hanya lembar pengembalian yang punya.
- Alamat tetap hanya muncul pada bagian yang tepat: alamat antar di Penerimaan,
  alamat jemput di Pengembalian.

### 18.4 Lembar pengembalian

- **Delapan kolom di ponsel.** Tanpa pembungkus gulir, delapan kolom itu
  menghimpit sampai tak terbaca. Di bawah 640 px baris berubah menjadi kartu
  berlabel (`data-label` → `::before`): nomor, papan, pesanan, pelanggan, cara
  kembali, tanggal, kondisi, paraf — kotak isian tangan tetap ada.
- `class="num"` yang dipakai untuk keterangan "unit #42" diganti `.muted`:
  `.num` adalah kolom sempit nomor urut, bukan kelas teks sekunder.
- Label "lewat" memakai `.late` (tebal, warna bahaya) alih-alih `<strong>`
  polos, dan hitungan "1 lewat tanggal kembali" di ringkasan diberi warna yang
  sama.

### 18.5 Sasaran sentuh

Tombol "Cetak / simpan PDF" dan tautan "Kembali ke jadwal" kini `min-height:
44px` dengan `inline-flex` — ditekan di ponsel sebelum kertas keluar printer,
jadi harus lolos 44 px seperti kendali lain.

### 18.6 Bukti

- jsdom atas pratinjau: **13 pemeriksaan lolos** — dua bagian bernomor dengan
  nomor 1,2,1 (nomor ulang per bagian), tiga unit, dua baris alamat (hanya di
  Penerimaan), empat baris pengembalian dengan **32 sel berlabel**, delapan
  kotak kondisi/paraf, dan tanpa galat.
- `PrintSheetTest` (5 tes) mengunci identitas dokumen, kesetiaan cetak, dan
  sasaran sentuh.
- `TypographyScaleTest` dan `UiDefaultsTest` sempat menolak versi pertama
  (`.82rem` dan `d F Y, H:i`) — keduanya diperbaiki mengikuti aturan aplikasi,
  bukan aturan tesnya dilonggarkan.

Pratinjau: `docs/preview/lembar-cetak.html` — serah terima 375 & 900 px,
pengembalian 375 & 900 px. Gaya di pratinjau **diambil langsung** dari blok
`<style>` berkas Blade, jadi yang dilihat = yang dipakai.

Sandbox: **418 lulus, 0 gagal, 355 dilewati**.

## 19. Voucher sewa: status yang jujur & formulir yang tidak menutupi daftar

Halaman voucher punya dua pekerjaan yang saling berebut ruang: membuat kode
baru, dan mengurus kode yang sudah berjalan. Sebelumnya formulir 90 baris
selalu terbuka — begitu ada beberapa voucher, daftar baru muncul setelah satu
setengah layar menggulir.

### 19.1 Formulir terlipat, tapi tidak pernah menyembunyikan galat

Formulir sekarang `<details class="adm-card">` dengan ringkasan satu baris
("Buat voucher" + keterangan singkat + chip cakupan). Ringkasannya memakai
gaya lipatan yang sudah ada (`.adm-card > summary`, sasaran 44 px penuh,
chevron berputar), jadi tidak ada komponen baru.

Lipatan **terbuka otomatis** dalam dua keadaan: saat belum ada voucher sama
sekali (tidak ada yang bisa diurus di bawahnya), dan saat `$errors->any()`
— galat validasi tidak boleh tersembunyi di balik judul yang tertutup. Tanpa
JavaScript pun lipatan tetap berfungsi karena `<details>` asli peramban;
halaman ini tidak menambah ketergantungan baru pada skrip.

### 19.2 Empat keadaan, bukan dua

Dulu lencana hanya membaca `is_active`, sehingga voucher yang masa berlakunya
sudah lewat atau kuotanya sudah penuh tetap tertulis **Aktif** — admin mengira
kode itu masih bisa dipakai pelanggan, dan pelaporannya salah alamat. Sekarang
statusnya diturunkan dari data:

| Keadaan | Dasar | Lencana |
|---|---|---|
| Nonaktif | `is_active = false` | merah |
| Belum mulai | `valid_from` > hari ini (WIB) | biru |
| Kedaluwarsa | `valid_until` < hari ini (WIB) | kuning |
| Kuota habis | `used_count >= usage_limit` | kuning |
| Aktif | sisanya | hijau |

Urutan pemeriksaannya disamakan **persis** dengan `Voucher::isCurrentlyValid()`
(nonaktif → belum mulai → kedaluwarsa → kuota). Kalau urutannya berbeda,
lencana bisa bilang "Kuota habis" untuk voucher yang checkout tolak sebagai
"kedaluwarsa". Tanggal dibandingkan sebagai `Y-m-d`, bukan selisih jam, supaya
tidak bergeser karena zona waktu server.

Sisa masa berlaku hanya ditampilkan bila dekat: "Berakhir hari ini",
"Berakhir besok", "Berakhir n hari lagi" (≤ 30 hari). "Berakhir 240 hari lagi"
hanya menambah angka tanpa menolong keputusan.

### 19.3 Penyaring cepat di peramban

Daftar voucher tidak berhalaman, jadi menyaring lewat server berarti satu
muat ulang halaman untuk setiap kata kunci. Kolom **Cari voucher** menyaring
kartu di tempat; penghitung `4 voucher ditampilkan` adalah `role="status"`
dengan `aria-live="polite"`, dan bila tidak ada yang cocok muncul keadaan
kosong yang menjelaskan cara kembali ("kosongkan kolom cari") — bukan daftar
kosong yang terasa seperti data hilang.

Kunci pencarian memuat **apa yang terbaca di kartu**: kode, keterangan,
status, cakupan ("hanya harga sewa" / "harga sewa + ongkos"), dan besaran
potongan. Admin mencari "ongkos" atau "50.000" sama seringnya dengan kode.
Pencocokan tidak peka huruf besar-kecil.

### 19.4 Kolom yang mengikuti jenis potongan

- **Jenis potongan** menentukan isi kolom nilai: persen → `max="100"` dan
  petunjuk "Persen 1–100"; nominal tetap → batas atasnya Rp 100 juta, petunjuk
  berganti ke rupiah, dan kolom **Batas potongan persen** dilipat (field itu
  tidak dipakai untuk nominal tetap). Tanpa JavaScript kolom tetap tampil dan
  server yang menjaga — skrip hanya menghilangkan kolom yang pasti diabaikan.
- **Kode voucher** dikapitalkan saat diketik, dengan posisi kursor
  dikembalikan (`setSelectionRange`), bukan kursor yang melompat ke ujung.
  Ini mencerminkan perilaku server (`mb_strtoupper` di
  `prepareForValidation`) sehingga yang terlihat = yang tersimpan.
- **Contoh potongan dihitung langsung** di bawah kolom nilai: "Contoh: belanja
  Rp 150.000 → potongan Rp 15.000". Dasarnya minimum belanja (tagihan terkecil
  yang boleh memakai kode ini), atau Rp 100.000 bila minimum dikosongkan; batas
  potongan persen dan aturan "potongan tidak melebihi tagihan" ikut diterapkan
  seperti `Voucher::calculateDiscount`. Angka rupiah ditulis tanpa
  `toLocaleString` supaya titik ribuan sama di semua peramban, dan tanpa
  animasi angka — nilainya bergerak saat admin mengetik, bukan berdenyut.
- **Salin kode** muncul hanya bila peramban memang bisa menyalin
  (`navigator.clipboard` + `window.isSecureContext`); tanpa HTTPS tombolnya
  tidak dirender palsu. Setelah menekan, labelnya berganti "Tersalin" selama
  dua detik — umpan balik di tempat, bukan toast di pojok layar.

### 19.5 Detail kecil yang ikut dirapikan

- Bar kuota memakai `.adm-bar` yang sudah ada; voucher tanpa batas kuota tidak
  merender track kosong (dulu bar 0% hanya menyesatkan).
- Tombol hapus tetap dua langkah lewat `_delete_form`; untuk voucher yang
  sudah dipakai, alasan "catatan pemakaiannya tidak boleh hilang" tetap tampil
  dan tombolnya tidak dirender.
- Tanggal di kartu memakai `d/m/Y` sesuai aturan format aplikasi.
- `data-adm-reveal` dipasang di kepala, formulir, judul daftar, penyaring, dan
  setiap kartu, sehingga bagian yang muncul saat menggulir tetap memakai
  animasi yang sudah ada (dan mati saat `prefers-reduced-motion`).

### 19.6 Bukti

- **jsdom atas pratinjau** (`docs/preview/admin-voucher-isi.html`, skrip admin
  asli dijalankan): **24 pemeriksaan lolos, 0 gagal** — empat kartu, tiga
  keadaan turunan (Aktif/Kedaluwarsa/Kuota habis/Nonaktif), kuota 100%,
  voucher tanpa kuota tanpa track, saring "leb" & "ongkos" & kata tanpa hasil,
  kembali ke semua, salin `WISUDA10`, lipat/buka kolom batas persen,
  `max` 100 ↔ 100.000.000, kode kapital, enam kasus contoh potongan
  (kosong, 10% dari Rp 100.000, ikut minimum belanja, dipotong batas, nominal
  tetap, dikosongkan lagi), formulir terbuka, `adm-bottomnav`, skip link +
  `#main-content`.
- **Logika status** (blok `@php` diekstrak apa adanya, dijalankan PHP-wasm
  dengan stub): **6 + 3 pemeriksaan lolos** — nonaktif menang atas tanggal,
  kedaluwarsa menang atas kuota, kuota habis, belum mulai, "berakhir hari ini",
  "berakhir 12 hari lagi", dan keadaan jauh yang sengaja tanpa angka.
- **Kelas**: 50 kelas berawalan `adm`/`muted`/... di view ini semuanya punya
  aturan di `berkah-admin.css` + `page-transitions.css` (pemeriksaan yang sama
  dengan `AdminFlowTest`). Kelas lencana dirakit di `@php`
  (`$kelasLencana`) karena pemeriksa gaya membaca atribut `class` apa adanya.
- `VoucherViewTest` (5 tes, 46 pernyataan) mengunci janji-janji di atas:
  kelima keadaan lencana dan urutannya, lipatan yang terbuka saat galat,
  penyaring + penghitung + keadaan kosong, kolom yang mengikuti jenis potongan
  beserta contoh potongannya, serta salin kode dan larangan hapus voucher
  terpakai. Kelima tesnya dijalankan di sandbox dengan `TestCase` tiruan
  (hanya `resource_path`/`public_path`/`File::get` yang dibutuhkan), jadi
  isi pernyataannya sudah terbukti terhadap berkas yang dikirim.
- Suite Laravel tidak dapat dijalankan di sandbox ini pada putaran ini
  (`vendor/` tidak tersedia); pemilik repo menjalankan
  `git pull && php artisan test` setelah menerima perubahan.

Pratinjau: `docs/preview/admin-voucher.html` — 375 px, 1280 px, tema gelap
1280 px, dan keadaan "belum ada voucher" 375 px. Isi halamannya
`admin-voucher-isi.html` / `admin-voucher-kosong-isi.html`, memakai
`berkah-admin.css`, `berkah-theme.css`, dan `berkah-admin.js` yang sebenarnya.

## 20. Universitas & tarif: angka pemakaian, urutan, dan tarif sebelum disimpan

Halaman ini menentukan ongkos antar & jemput yang dibayar pelanggan. Dulu
isinya hanya daftar nama + dua tarif: tidak ada cara mencari satu kampus di
antara puluhan, tidak ada cara melihat kampus mana yang tarifnya paling mahal,
dan mengubah tarif berarti mengetik ulang angka tanpa pembanding.

### 20.1 Pemakaian dibaca dari salinan nama, bukan dari relasi

Tiap unit pesanan menyimpan `delivery_university` / `return_university` beserta
tarifnya sendiri, dan baris universitas boleh diganti nama atau dihapus tanpa
mengubah riwayat. Jadi jumlah pemakaian dihitung dari **salinan nama** di unit
pesanan:

```php
RentalOrderUnit::query()
    ->whereNotNull('delivery_university')
    ->selectRaw('delivery_university as nama, COUNT(*) as jumlah')
    ->groupBy('delivery_university')
    ->get()
    ->mapWithKeys(fn ($baris) => [(string) $baris->nama => (int) $baris->jumlah]);
```

`get()` + `mapWithKeys`, **bukan** `pluck('jumlah', 'nama')`: kolom di sana
adalah alias, dan `pluck()` menyusun daftar kolomnya sendiri sehingga hasilnya
bisa berbeda antara MySQL dan SQLite.

Karena itu kalimatnya dibuat tepat: **"Dipakai pada 34 unit pesanan (22 antar ·
12 jemput)"**, dan bila nol: **"Belum ada pesanan dengan nama ini."** — bukan
"belum pernah dipakai", yang akan salah setelah kampus diganti nama.

### 20.2 Empat angka sebelum menaikkan tarif

Strip ringkasan memakai `.adm-stat` yang sudah ada: jumlah kampus (dengan
"4 aktif · 1 nonaktif"), **tarif antar terendah** (dengan "tertinggi Rp 30.000"),
**tarif jemput terendah**, dan jumlah unit yang memakai tarif kampus. Tarif 0
ditulis **"Gratis"**, bukan "Rp 0" — satu tempat (`$tarifTeks`), dipakai di strip
maupun di kartu.

Kampus yang paling sering dipakai mendapat lencana **"Paling sering dipakai"**
dan disebut di strip, supaya kelihatan tarif mana yang paling menentukan
pendapatan ongkos.

### 20.3 Penyaring & pengurutan di peramban

Kolom **Cari universitas** menyaring kartu di tempat; penghitungnya
`role="status" aria-live="polite"`, dan bila tidak ada yang cocok muncul keadaan
kosong yang menjelaskan cara kembali. **Urutkan** menyediakan empat urutan:
nama A–Z, tarif antar tertinggi, tarif jemput tertinggi, paling sering dipakai
(seri dipecah dengan nama).

Pengurutan **memindahkan simpul yang sudah ada** (`list.appendChild`), bukan
membuat ulang kartu — isian yang sedang diketik di formulir ubah tidak hilang
saat admin mengganti urutan. Saringan dan urutan tidak saling membatalkan:
kartu yang tersembunyi tetap tersembunyi setelah diurutkan.

Pintasan `/` yang sudah ada di panel admin langsung menuju kolom cari ini,
karena kolomnya `type="search"`.

### 20.4 Tarif terbaca saat mengetik, dan pembanding sebelum disimpan

- Di bawah tiap kolom tarif ada baris yang menuliskan angkanya: `15000` →
  **"Rp 15.000 per unit."**, `0` → **"Gratis — tanpa ongkos."**, kosong →
  "Belum diisi.". Nol yang kelebihan langsung terlihat sebelum disimpan.
- Formulir ubah menampilkan **perbandingan sebelum → sesudah**:
  `Antar ~~Rp 15.000~~ → Rp 18.000`. Tarif lama dicoret (`--adm-ink-3`), tarif
  baru ditandai (`--adm-ok`), dan keduanya `tabular-nums` supaya angka sejajar.
  Baris itu `aria-live="polite"`; panahnya `aria-hidden` dan diganti kata
  **"menjadi"** khusus pembaca layar, agar arah perubahan tetap terbaca.
- Tombol **Kembalikan isian** (`type="reset"`) juga memulihkan baris
  perbandingan. Acara `reset` berjalan **sebelum** nilai dipulihkan, jadi
  pemeriksaan diulang lewat `setTimeout(…, 0)`.

### 20.5 Formulir terlipat, penghapusan tetap dua langkah

Formulir tambah memakai pola yang sama dengan halaman voucher: `<details>` dengan
ringkasan 44 px, terbuka sendiri hanya saat belum ada kampus atau saat validasi
gagal. Status **Nonaktif** tidak berhenti di lencana — kartunya menjelaskan
akibatnya: "Tidak muncul di checkout; pesanan lama tetap memakai tarif
tersimpan." Penghapusan tetap lewat `_delete_form` (dua langkah, tanpa
`confirm()`), dengan catatan bahwa pesanan lama tidak berubah.

Sekalian: kartu voucher pada §19 dulu berderet tanpa jarak karena `.adm-card`
tidak punya margin — sekarang `[data-adm-voucher] + [data-adm-voucher]` diberi
jarak 14 px, dibatasi ke kartu voucher agar halaman lain tidak ikut bergeser.

### 20.6 Bukti

- **jsdom atas pratinjau** (`docs/preview/admin-uni-isi.html`, skrip admin asli):
  **24 pemeriksaan lolos, 0 gagal** — lima kartu, saring "sriwijaya"/"POLITEKNIK"/
  tanpa hasil dan kembali, empat mode urutan, saringan bertahan setelah
  diurutkan, perbandingan tampil saat halaman dibuka (`Rp 15.000 → Rp 18.000`),
  tarif lama ditandai coret, tarif jemput ikut, kembali ke tarif awal = "Tidak
  ada perubahan.", kata "menjadi" untuk pembaca layar, rupiah bertitik/nol/kosong,
  reset memulihkan perbandingan, formulir terlipat, `adm-bottomnav`, skip link.
- **`UniversityViewTest`** (5 tes, 47 pernyataan) mengunci semuanya terhadap
  berkas yang dikirim. Klaim §19 tetap hijau: `VoucherViewTest` 46 pernyataan.
  Keduanya dijalankan di sandbox lewat `TestCase` tiruan → **97 pernyataan
  lolos, 0 gagal**.
- **Kelas**: 60 kelas berawalan `adm`/`bk`/… di view ini semuanya punya aturan
  di `berkah-admin.css` + `page-transitions.css`; kelas lencana & status dirakit
  di `@php` (`$kelasStatus`) agar lolos pemeriksa gaya admin.
- Suite Laravel penuh tidak dapat dijalankan di sandbox ini (`vendor/` tidak
  tersedia); pemilik repo menjalankan `git pull && php artisan test`.

Pratinjau: `docs/preview/admin-uni.html` — 375 px, 1280 px, tema gelap 1280 px,
dan keadaan "belum ada kampus" 375 px (`admin-uni-isi.html` /
`admin-uni-kosong-isi.html`).

---

## 21. Kelola katalog: saringan di server, angka yang berlaku, dan foto sebelum diunggah

Halaman ini satu-satunya jalan mengurus papan: kategori, papan, warna, dan
paket durasi. Sebelumnya semuanya tampil sebagai satu kolom formulir panjang —
mencari satu papan berarti menggulir, dan menambah papan berarti melewati
seluruh daftar lebih dulu.

### 21.1 Saringan dikerjakan server, bukan di peramban

Daftar papan berhalaman (`paginate(20)`). Menyaring di peramban hanya menyaring
dua puluh baris yang kebetulan sedang tampil: papan ke-21 tidak akan pernah
ditemukan meski namanya cocok. Jadi kata kunci, kategori, dan status ikut ke
query string dan bertahan saat berpindah halaman:

```php
$filters = $request->validate([
    'q' => ['nullable', 'string', 'max:160'],
    'category' => ['nullable', 'integer', 'min:1'],
    'status' => ['nullable', 'in:aktif,nonaktif'],
]);
```

Hasilnya `->when(...)` berlapis + `paginate(20)->withQueryString()`. Perubahan
pada pilihan kategori/status langsung memuat ulang (tombol "Tampilkan" tetap
ada untuk pengguna keyboard dan untuk peramban tanpa JavaScript).

**Ringkasan dihitung dari seluruh katalog, bukan dari hasil saringan.** Kalau
ikut tersaring, angkanya berubah setiap kali admin mencari satu nama dan tidak
lagi bisa dipakai sebagai gambaran katalog. Empat angkanya: jumlah papan
(dengan "2 aktif · 1 nonaktif"), jumlah kategori (dengan "1 masih kosong"),
papan yang belum difoto (`whereNull('image_path')`), dan jumlah yang sedang
ditampilkan.

### 21.2 Stok yang ditampilkan adalah stok yang berlaku

Papan punya dua sumber stok, dan yang dipakai checkout adalah:

- bila papan punya **warna aktif** → jumlah stok warna-warna aktif itu;
- bila belum → `products.stock`.

Karena itu kartu menuliskan **stok yang berlaku** beserta asalnya ("jumlah stok
2 warna aktif" atau "stok papan (belum ada warna aktif)"). Menampilkan
`products.stock` saja akan membuat admin mengira punya lima unit padahal warna
yang aktif hanya menyisakan dua.

### 21.3 Harga dan paket terbaca ulang sebelum disimpan

- **Harga dasar** ditulis ulang lengkap dengan satuannya di bawah kolomnya:
  `Rp 450.000 per hari`, `Rp 0` → **"Gratis."**, kosong → "Belum diisi."
  Pratinjau awalnya dirender server (`$hargaTeks`) sehingga tetap benar tanpa
  JavaScript.
- **Harga paket** dibandingkan durasinya: `Rp 1.200.000 ÷ 3 hari` →
  **"Rp 400.000 per hari"**, sekaligus di ringkasan paket ("setara Rp 400.000 per
  hari"). Inilah angka yang dipakai memutuskan paket masih masuk akal.

### 21.4 Foto dan warna terlihat sebelum disimpan

- Foto yang baru dipilih dipratinjau lewat `URL.createObjectURL`, dan objek URL
  itu **dicabut** saat berkas diganti atau halaman ditinggalkan — tanpa itu
  berkas tertahan di memori selama halaman dibuka. Berkas yang bukan gambar
  menyembunyikan pratinjau, bukan menampilkan bingkai kosong.
- Pemilih warna menggeser bulatan contoh (`--bk-swatch`) secara langsung.

### 21.5 Papan tertutup, tapi tidak menyembunyikan apa pun

Satu papan = satu `details`. Ringkasannya sudah cukup untuk memutuskan mana yang
perlu dibuka: foto kecil (dekoratif, `alt=""`), nama, kategori + harga + satuan,
lencana status, dan chip stok yang berlaku. Papan tanpa foto memakai ikon
`image-off`, bukan ruang kosong.

Formulir "Tambah papan" juga `details`, terbuka sendiri bila belum ada kategori
(tidak ada gunanya menyembunyikan satu-satunya jalan) atau bila validasi gagal.
Tautan `#papan-12` dari halaman lain membuka seluruh lipatan induknya dulu.

Kemampuan lama tidak hilang: peringatan `PublicMedia::tautanSiap()`, paginasi
`->links()`, hapus warna dua langkah (`data-variant-delete` +
`showConfirmModal`), teks "Warna & foto (varian)", dan `_delete_form` dengan
catatan `blocked` untuk papan yang sudah pernah dipesan.

### 21.6 Bukti

- **jsdom atas pratinjau** (`docs/preview/admin-katalog-isi.html`, skrip admin
  asli): **19 pemeriksaan lolos, 0 gagal** — pratinjau harga awal `Rp 450.000
  per hari`, ganti angka, ganti satuan ke per acara, kosong → "Belum diisi.",
  nol → "Gratis.", paket `1.200.000 ÷ 3 hari = 400.000` dan `÷ 5 hari`, paket
  gratis, paket baru kosong → ajakan mengisi, `450.000 ÷ 3 = 150.000`, foto
  dipilih → pratinjau `blob:` tampil, berkas non-gambar → pratinjau hilang,
  pemilih warna → `--bk-swatch` ikut, angka statistik berhenti di nilai akhir,
  `#papan-2` membuka lipatan sementara papan lain tetap terlipat, halaman kosong
  tetap "Belum diisi.".
- **`CatalogAdminViewTest`** (7 tes, 87 pernyataan) mengunci saringan server,
  stok yang berlaku, pratinjau angka/foto/warna, kemampuan lama, keadaan kosong
  vs tanpa hasil, dan kesesuaian pratinjau statis. Digabung dengan klaim §19–§20:
  **184 pernyataan lolos, 0 gagal**.
- **Kelas**: 63 kelas di `catalog/admin.blade.php` dan 4 di
  `catalog/product-fields.blade.php` semuanya punya aturan CSS; pratinjau 0
  kesalahan HTML; nol placeholder tersisa.
- Suite Laravel penuh tidak dapat dijalankan di sandbox ini (`vendor/` tidak
  tersedia); pemilik repo menjalankan `git pull && php artisan test`.

Pratinjau: `docs/preview/admin-katalog.html` — 375 px, 1280 px, tema gelap
1280 px, dan keadaan "belum ada kategori & papan" 375 px
(`admin-katalog-isi.html` / `admin-katalog-kosong-isi.html`).

---

## 22. Jejak audit: kode aksi yang bisa dibaca, catatan per hari, dan rincian yang hanya muncul saat perlu

Halaman ini dibuka saat ada yang dipertanyakan: "siapa yang mengubah tarif
kampus ini", "kapan voucher itu dinonaktifkan". Sebelumnya isinya daftar
`rental.catalog.product.toggle` berjajar dengan jam dan IP — benar, tetapi
menuntut pembaca menerjemahkan kode sendiri, dan setiap catatan membawa seluruh
rincian kolom sehingga tiga puluh baris menjadi dinding teks.

### 22.1 Kode aksi diterjemahkan, tetapi tidak disembunyikan

`App\Support\AuditLabels` memetakan kode aksi menjadi kalimat
(`rental.catalog.product.toggle` → **"Mengubah status papan katalog"**), nama
modul (`rental.catalog` → **"Katalog papan"**), dan label kolom
(`base_price` → **"Harga dasar"**). Kode aslinya tetap tampil sebagai chip kecil
di samping kalimat — begitulah cara mencarinya di kode program.

Pemetaannya longgar: aksi baru yang belum terdaftar tetap menjadi kalimat dari
pemisahan titik, tidak pernah muncul sebagai kode mentah di judul. Penyaring
memakai **modul** (`rental.catalog`, `cashbook`), bukan prefiks `rental` yang
akan menyatukan semua modul sewa dalam satu keranjang.

Nilai snapshot juga dibaca manusia: kolom uang menjadi `Rp 250.000`, `is_active`
menjadi **Aktif/Nonaktif**, tanggal menjadi `22/11/2026`, kosong menjadi
**"(kosong)"**.

### 22.2 Penyaring divalidasi, rentang terbalik ditukar

```php
$filters = $request->validate([
    'q' => ['nullable', 'string', 'max:120'],
    'actor_id' => ['nullable', 'integer', 'min:1'],
    'action' => ['nullable', 'string', 'max:80'],
    'date_from' => ['nullable', 'date_format:Y-m-d'],
    'date_to' => ['nullable', 'date_format:Y-m-d'],
]);
```

Tanpa validasi, `?actor_id=abc` dan tanggal mengarang menghasilkan kueri yang
diam-diam mengembalikan seluruh tabel. Kata kunci mencari di tiga tempat
sekaligus: kode aksi, ringkasan, dan alamat IP — itulah tiga hal yang biasanya
dipegang orang saat melapor ("voucher WISUDA10", "IP 103.28.14.7").

Tanggal yang dibalik (`dari` > `sampai`) dulu menghasilkan daftar kosong tanpa
penjelasan. Sekarang keduanya ditukar dan halaman memberi tahu bahwa itu yang
terjadi. Pintasan **Hari ini / 7 hari terakhir / 30 hari terakhir** mengisi
keduanya sekaligus.

### 22.3 Dikelompokkan per hari, rincian dibuka saat perlu

Catatan dikelompokkan per tanggal WIB di server (`groupBy` atas koleksi
halaman), dengan judul hari berbahasa Indonesia dan penanda **"Hari ini"**.
Tiap catatan adalah satu `details`: ringkasannya cukup untuk memutuskan apakah
perlu dibuka — jam, titik warna modul, kalimat tindakan, kode aksi, aktor, dan
jumlah kolom yang berubah.

Di dalamnya: ringkasan bebas, aktor + peran, IP, sasaran (bertanda tautan ke
halaman terkait, mis. `Papan katalog #12` → `/admin/katalog#papan-12`), waktu
lengkap, dan kotak rincian. Rincian **hanya** memuat kolom yang benar-benar
berbeda; kolom yang nilainya sama tidak ditampilkan. Panah `→` diberi
`aria-hidden` dan kata "menjadi" untuk pembaca layar; nilai lama dicoret, nilai
baru ditebalkan. Bila tidak ada satu pun kolom berubah (formulir disimpan tanpa
perubahan), halaman mengatakannya, bukan menampilkan kotak kosong.

Tombol **Buka semua / Tutup semua** bekerja untuk seluruh halaman, dan
keadaannya (`aria-pressed`) ikut menyesuaikan saat satu baris dibuka manual —
bukan hanya saat tombolnya ditekan. Tombol **Salin rincian** memakai mekanisme
`data-adm-copy` yang sudah dipakai halaman voucher; teksnya berisi aksi, waktu,
aktor, dan IP supaya bisa ditempel ke laporan.

### 22.4 Empat angka dan keadaan kosong yang dibedakan

Strip ringkasan: catatan tersimpan (dengan jumlah jenis tindakan), catatan hari
ini (dengan 7 hari terakhir), aktor tercatat (dengan jumlah catatan tanpa aktor
— aksi sistem), dan alamat IP berbeda. Keadaan kosong dibedakan: **"Tidak ada
catatan yang cocok"** bila penyaring aktif (dengan jalan "Atur ulang filter"),
dan **"Belum ada catatan audit"** bila memang belum ada tindakan sama sekali.

### 22.5 Bukti

- **jsdom atas pratinjau** (`docs/preview/admin-audit-isi.html`, skrip admin
  asli): **24 pemeriksaan lolos, 0 gagal** — sembilan catatan, dua kelompok
  hari, judul hari "Sabtu, 22 November 2026", keadaan awal tombol
  (`false/false` karena satu baris sudah terbuka), buka semua → semua terbuka +
  `aria-pressed` benar, tutup semua → nol terbuka, buka manual → keadaan tombol
  ikut berubah, judul "Mengubah papan katalog" dengan kode asli
  `rental.catalog.product.update`, rincian hanya satu baris
  (`Rp 450.000 → Rp 500.000`) dengan kata "menjadi", catatan tanpa perubahan
  diberi penjelasan, salin rincian berisi aksi/aktor/IP + umpan balik
  "Tersalin", dan keadaan kosong tanpa galat.
- **`AuditViewTest`** (8 tes, 104 pernyataan) mengunci validasi penyaring,
  penukaran rentang, terjemahan kode aksi (termasuk nilai uang/status/tanggal),
  rincian yang hanya memuat kolom berubah, pengelompokan per hari WIB, tombol
  buka/tutup + salin, keadaan kosong, dan kerangka admin (`adm-toolbar__hint`,
  `_filter_state`, `->links()`, WIB + ISO). Gabungan dengan §19–§21:
  **288 pernyataan lolos, 0 gagal**.
- **Kelas**: 70 kelas `adm-*`/`bk-*` di view ini semuanya punya aturan di
  `berkah-admin.css` + `page-transitions.css`; pratinjau 0 kesalahan HTML; nol
  placeholder tersisa; ketiga berkas pratinjau balas **200**.
- Suite Laravel penuh tidak dapat dijalankan di sandbox ini (`vendor/` tidak
  tersedia); pemilik repo menjalankan `git pull && php artisan test`.

Pratinjau: `docs/preview/admin-audit.html` — 375 px, 1280 px, tema gelap
1280 px, dan keadaan "belum ada catatan" 375 px (`admin-audit-isi.html` /
`admin-audit-kosong-isi.html`).

---

## 23. Kotak masuk admin: antrian yang paling lama dulu, kabar per hari, dan penyaring di server

Halaman ini mencampur dua hal yang berbeda, dan sebelumnya keduanya tampil
sebagai dua daftar datar: kartu "antrian operasional terbaru" berisi sepuluh
pesanan **terbaru** (padahal yang mendesak justru yang paling lama menunggu),
dan daftar kabar tanpa cara mencari satu pun di antaranya.

### 23.1 Antrian: urutannya dibalik, umur menunggunya disebut

```php
RentalOrderUnit::with('order.customer')
    ->where('status', 'pending')
    ->orderBy('created_at')   // paling lama menunggu di atas
    ->take(6)
    ->get();
```

Yang paling terlama adalah yang paling mudah terlupakan, jadi kartu ini
menampilkan **enam yang paling lama** (bukan sepuluh yang terbaru) dan
menyebutkan sisanya dengan tautan ke `admin.rental.orders?status=pending`.
Setiap baris menulis umur tunggunya ("menunggu 2 hari 4 jam"): sisa jam ikut
disebut supaya dua hari empat jam tidak terbaca sama dengan dua hari dua puluh
jam. Lewat 48 jam, penandanya berubah warna — bukan animasi, hanya warna.

### 23.2 Kabar: disaring di server, dikelompokkan per hari

Daftar kabar berhalaman (`paginate(20)`), jadi penyaringnya di server:

```php
$filters = $request->validate([
    'q' => ['nullable', 'string', 'max:120'],
    'status' => ['nullable', Rule::in(['belum', 'dibaca'])],
]);
```

Kata kunci mencari di `data->title` dan `data->message` (jalur JSON yang
dikerjakan Laravel untuk MySQL maupun SQLite). Pilihan status memakai
`whereNull('read_at')` / `whereNotNull('read_at')`, dan jumlah yang belum dibaca
ikut tertulis di pilihannya ("Belum dibaca (3)") supaya terlihat sebelum dipilih.

Kabar dikelompokkan per tanggal WIB dengan judul hari berbahasa Indonesia dan
jumlah "belum dibaca" per kelompok. Yang belum dibaca punya garis tepi berbeda,
lencana **"Belum dibaca"**, dan `aria-label` "(belum dibaca)" — tiga jalur
sekaligus, karena warna saja tidak cukup.

### 23.3 Waktu dua lapis, pesan panjang dipotong tanpa disembunyikan

Setiap kabar menulis `22/11 13:20 WIB` (dengan padanan ISO di `datetime` untuk
mesin) **dan** jaraknya ("1 jam lalu"). Pesan panjang dipotong tiga baris lewat
`-webkit-line-clamp`, tetapi isi penuhnya tetap ada di DOM — jadi pembaca layar
dan pencarian peramban tidak kehilangan apa pun. Judul dan pesan yang bukan
teks (larik) tidak pernah dicetak mentah: diperiksa dengan `is_scalar()` dan
diganti "Notifikasi".

### 23.4 Dua keadaan kosong, dan satu koreksi pada pratinjau

Antrian kosong berkata **"Tidak ada pesanan menunggu konfirmasi"**; kabar kosong
membedakan **"Tidak ada kabar yang cocok"** (penyaring aktif, ada jalan atur
ulang) dari **"Belum ada notifikasi sistem"**. Tombol "Tandai semua dibaca (N)"
hanya muncul bila memang ada yang belum dibaca.

Sekalian: pratinjau semua halaman yang dikerjakan sesi ini memakai bilah navigasi
bawah yang **sama dengan aslinya** (Beranda, Pesanan, Jadwal, Buku kas, Lainnya).
Sebelumnya butir keempat diganti nama halaman yang sedang dipratinjau — sesuatu
yang tidak pernah terjadi di aplikasi, karena halaman-halaman itu dibuka dari
"Lainnya".

### 23.5 Bukti

- **jsdom atas pratinjau** (`docs/preview/admin-notif-isi.html`, skrip admin
  asli): **28 pemeriksaan lolos, 0 gagal** — tiga baris antrian dengan yang
  terlama di atas ("BK-2026-0431", 3 hari 6 jam), penanda lewat-48-jam hanya pada
  dua baris lama, angka ringkasan `3,5,4,9`, sembilan kabar dengan tiga belum
  dibaca, dua kelompok hari, waktu `22/11 13:20 WIB` + ISO, "1 jam lalu", pesan
  160 karakter tetap utuh di DOM, formulir saring bertanda otomatis
  (`data-adm-autofilter="on"`), dan keadaan kosong bertingkah benar.
- **`NotificationViewTest`** (7 tes, 79 pernyataan) mengunci urutan antrian,
  penyaring server, pengelompokan hari + penanda belum dibaca, WIB + ISO,
  tindakan lama (tandai semua & buka satu kabar), dan keadaan kosong. Gabungan
  dengan §19–§22: **367 pernyataan lolos, 0 gagal**.
- **Kelas**: 60 kelas `adm-*`/`bk-*` di view ini semuanya punya aturan CSS;
  pratinjau 0 kesalahan HTML; nol placeholder tersisa; tiga berkas pratinjau
  balas **200**.
- Suite Laravel penuh tidak dapat dijalankan di sandbox ini (`vendor/` tidak
  tersedia); pemilik repo menjalankan `git pull && php artisan test`.

Pratinjau: `docs/preview/admin-notif.html` — 375 px, 1280 px, tema gelap 1280 px,
dan keadaan "kotak masuk kosong" 375 px (`admin-notif-isi.html` /
`admin-notif-kosong-isi.html`).

---

## 24. Profil admin: tiga lapis, tanpa kalimat pengisi

Halaman `/admin/profile` adalah halaman yang paling sering dibuka untuk
memastikan "saya masuk sebagai siapa", tetapi isinya masih tersusun dari
potongan lama: kartu identitas di kiri, dua kartu angka bertumpuk di kanan, dan
satu kotak peringatan berisi **"Optimalkan operasi — Cek performa usaha dan
kelola semua pesanan dari panel ini"**. Kalimat itu tidak memberi tahu apa pun
yang belum terlihat di layar. Kotak itu dihapus, bukan diganti kalimat lain.

### 24.1 Susunan baru

1. **Identitas & fakta akun** satu kartu selebar isi: avatar 72 px, nama,
   "Administrator · Berkah Kreatif", lencana mode pengujian, lalu empat fakta
   berlabel — email, WhatsApp, **bergabung** (`d M Y`), **terakhir diubah**
   (`d M Y · H:i` WIB). Dua fakta terakhir sebelumnya tidak ada sama sekali,
   padahal keduanya bisa dibaca langsung dari model tanpa kueri tambahan.
2. **Tiga angka** yang benar-benar dihitung: menunggu konfirmasi
   (`RentalOrderUnit::pending`), unit aktif (`confirmed` dan belum kembali), dan
   notifikasi belum dibaca (`NavCounts::unreadNotifications()`). Angka ketiga
   baru: sebelumnya jumlah yang sama hanya muncul sebagai lencana di tombol.
   Ketiganya tautan ke halaman yang menjelaskannya.
3. **Pintasan harian** berupa daftar bergaris delapan baris (bukan delapan kartu
   di dalam kartu). Seluruh baris 44 px dapat diklik, keterangannya satu baris,
   panah bergeser 3 px saat ditunjuk, baris turun 1 px saat ditekan.
4. **Keamanan akun** menggantikan ruang kosong di kanan: status verifikasi email
   yang nyata (`$user->email_verified_at`), jalan ke ganti kata sandi, dan tombol
   keluar yang tetap memakai modal konfirmasi bersama.

### 24.2 Detail yang mudah terlewat

- Tanggal memakai `Carbon::parse($waktu)->timezone('Asia/Jakarta')`, **bukan**
  `$waktu->timezone(...)`; yang kedua memutasi atribut Carbon pada model dan
  membuat `updated_at` "berpindah zona" untuk sisa permintaan.
- Email panjang dan nama tanpa spasi tidak mendorong avatar keluar kartu:
  `overflow-wrap: anywhere` pada `dd` dan `h2` di dalam `.adm-min0`.
- Di bawah 560 px label fakta pindah ke atas nilainya; di bawah 1000 px kedua
  kolom (pintasan + keamanan) menumpuk.
- Ikon pintasan diperbaiki: katalog memakai `package` (dulu `user-plus`),
  jadwal memakai `calendar` (dulu `report`), jejak audit memakai `file-text`
  (dulu `audit`, yang sebenarnya jatuh ke glyph cadangan `circle-dot`).
- Gerak dimatikan total di `prefers-reduced-motion: reduce`; sorotan baris di
  tema gelap memakai `--adm-surface-2`, bukan merah muda terang.

### 24.3 Skill desain baru

`design-taste-frontend` (tasteskill 2.5.1, `Leonxlnx/taste-skill`) dipasang
proyek-level lewat `npx skills add … --skill design-taste-frontend -a claude-code`
dan `-a codex`; hasilnya `.claude/skills/design-taste-frontend`,
`.agents/skills/design-taste-frontend`, dan entri `skills-lock.json`
(`952435f6…`). Ketiganya sudah masuk `.gitignore`, jadi aset skill tidak ikut
komit. Catatan jujur: skill itu ditujukan untuk **situs perusahaan** (hero,
babak foto, shader), dan gerbang otomatisnya (`scripts/gate.mjs`) tidak ikut
terpasang serta butuh Chrome — jadi yang dipakai di halaman ini adalah bagian
yang memang berlaku untuk panel admin: satu aksi utama per layar, tepi kiri-kanan
yang sama, ikon nyata (bukan gambar buatan), mikro-interaksi hover/tekan, dan
larangan kalimat pengisi.

### 24.4 Bukti

- **jsdom atas pratinjau** (`docs/preview/admin-profile-isi.html`, skrip admin
  asli): **33 pemeriksaan lolos, 0 gagal** — empat fakta berurutan, email dan
  nomor apa adanya, `12 Feb 2025`, `22 Nov 2026 · 09:41 WIB`, tiga angka `3,5,4`,
  delapan pintasan bertautan dengan ikon dan keterangan, panah `aria-hidden`,
  status email, formulir keluar bertoken, keadaan akun baru (`0,0,0`, "Semua
  kabar sudah dibaca", "Belum diverifikasi", "Belum diisi").
- **`AdminProfileViewTest`** (9 tes, 79 pernyataan) mengunci susunan, sumber
  angka, ketiadaan kalimat pengisi, aturan gaya (44 px, panah 3 px, reduced
  motion, sorotan gelap), dan seluruh `var(--adm-*)` di blok 27 benar-benar
  didefinisikan. Gabungan `/tmp/uji-tampilan.php`: **439 pernyataan lolos,
  0 gagal**.
- 45 kelas di view semuanya punya aturan CSS; 962 kurung kurawal CSS seimbang;
  blok `@php` lolos uji urai; tiga berkas pratinjau balas **200**; 0 kesalahan
  HTML; 0 placeholder tersisa.
- Regresi: notifikasi 28/0, audit 24/0. Suite Laravel penuh tetap dijalankan
  pemilik repo (`git pull && php artisan test`).

Pratinjau: `docs/preview/admin-profile.html` — 375 px, 1280 px, tema gelap
1280 px, dan keadaan "akun baru, angka nol" 375 px
(`admin-profile-isi.html` / `admin-profile-kosong-isi.html`).

---

## 25. Ubah profil admin: pratinjau langsung, dan empat ketidakcocokan yang ditutup

Halaman `/profile/edit` versi admin sudah memakai shell admin, tetapi isinya
masih satu kartu panjang: tombol "Simpan perubahan" di ujung kiri bawah, kolom
kanan kosong, dan tidak ada tanda apa pun bahwa isian sudah berubah. Sekarang
dua kolom: **formulir di kiri, pratinjau + ringkasan akun di kanan**.

### 25.1 Empat ketidakcocokan yang ditemukan saat membaca ulang

1. **Batas unggah foto.** Teks bantuan menulis "maksimal 5 MB", sedangkan
   validasi server `'avatar' => [... 'max:2048']` menolak di atas 2 MB. Orang
   memilih foto 3 MB, membaca "maksimal 5 MB", lalu ditolak tanpa mengerti
   sebabnya. Teks kini "maksimal 2 MB" dan tesnya membandingkan kedua angka.
2. **Nomor WA tanpa awalan.** Kolom `users.phone` menyimpan `81234567890`;
   halaman profil mencetaknya apa adanya, dan formulir membukanya sebagai
   `81234567890` padahal contoh di bawahnya `0812 3456 7890`. Tambah
   `WhatsApp::display()` — satu bentuk baku untuk masukan `0…`, `62…`, `+62…`,
   dengan spasi/titik/tanda hubung → `0812 3456 7890`; nomor yang tidak masuk
   akal menghasilkan string kosong, bukan tebakan.
3. **Nomor wajib, label tidak.** Validasi server menuntut `phone` (`required`
   + regex `^8[0-9]{8,12}$`), tetapi labelnya "Nomor WhatsApp" tanpa penanda
   wajib. Ditambah `(wajib)` dan keterangan "Boleh diawali 0 atau +62".
4. **Kata sandi berhasil diganti tanpa kabar.** `PasswordController` mengirim
   `status = password-updated`, tetapi halaman admin ini hanya menangani
   `profile-updated`. Halaman pelanggan sudah menampilkannya; admin tidak.
   Sekarang ada kabar "Kata sandi diperbarui — sesi di perangkat lain ikut
   berakhir" (akurat: `remember_token` memang dirotasi).

### 25.2 Yang membuat halaman terasa hidup

- **Pratinjau langsung** di kolom kanan: nama, email, dan nomor mengikuti
  ketikan sebelum disimpan, dengan lencana "Belum disimpan". Nomor kosong
  ditulis "Belum diisi", nama kosong "Nama belum diisi" — pratinjau tidak
  pernah menampilkan kotak kosong tanpa keterangan.
- **Penanda perubahan** di kaki formulir (`aria-live="polite"`): "Semua
  perubahan tersimpan." → "2 perubahan belum disimpan." Tombol "Batalkan
  perubahan" hanya muncul saat ada yang perlu dibatalkan, dan memulihkan nilai
  awal tanpa memuat ulang halaman.
- **Penjaga halaman ditutup**: `beforeunload` hanya aktif saat ada perubahan
  dan tidak aktif lagi setelah formulir dikirim.
- **Tampilkan / Sembunyikan** pada ketiga isian kata sandi, `aria-pressed`
  ikut berubah. Tombolnya mulai `hidden` dan dibuka skrip — tanpa JavaScript
  halaman tetap utuh.
- **Dua syarat kata sandi** yang benar-benar dicek server (`min(8)` dan
  `confirmed`): penanda kosong → bercentang hijau, ringkasan "1 dari 2 syarat
  terpenuhi" → "Siap disimpan: 2 dari 2 syarat terpenuhi". Tidak ada aturan
  karangan (tanpa "harus ada angka/simbol").
- Cincin tipis pada tombol simpan saat formulir `is-dirty` — isyarat tenang
  tanpa mengubah ukuran tombol.

### 25.3 Bukti

- **jsdom atas pratinjau** (`admin-profile-edit-isi.html` +
  `-kotor-isi.html`, memakai **skrip halaman yang sama**, bukan tiruan):
  **42 pemeriksaan lolos, 0 gagal** — status 1→2→1 perubahan, pemulihan nilai
  lewat "Batalkan", `beforeunload` menahan hanya saat kotor, tiga tombol
  tampilkan, syarat 0/2 → 1/2 → 2/2, pratinjau kotor menampilkan nama baru.
- **`AdminProfileEditViewTest`** (11 tes, 95 pernyataan) mengunci id isian,
  kewajiban nomor, bantuan 2 MB ↔ `max:2048`, kabar `password-updated`, hook
  pratinjau, kaki formulir, syarat sandi, larangan atribut `aria-describedby`
  ganda, dan aturan gaya baru. Gabungan `/tmp/uji-tampilan.php`: **541
  pernyataan lolos, 0 gagal**.
- **`WhatsAppDisplayTest`** (6 tes) mengunci bentuk tampilan nomor; perilakunya
  juga dijalankan langsung di sandbox (`/tmp/cek_wa.php`, 10/10).
- Regresi jsdom: notifikasi 28/0, audit 24/0, profil 33/0, katalog 19/0,
  voucher 24/0, voucher-live 12/0, universitas 24/0, buku kas 7/0.
- 41 kelas di view ini punya aturan CSS; 987 kurung kurawal CSS seimbang;
  pratinjau 0 kesalahan HTML, 0 placeholder, empat berkas balas **200**.

Pratinjau: `docs/preview/admin-profile-edit.html` — 375 px, 1280 px, tema gelap
1280 px, dan keadaan "sedang diubah" 1280 px.

---

## 26. Panduan admin: isi tetap, jalan pintasnya ditambahkan

Isi panduan admin sudah benar dan spesifik — lima langkah kerja, empat tanya
jawab soal uang, empat pengingat tenggat. Yang tidak ada: jalan pintas. Satu
kolom memanjang, tanpa daftar isi, dan untuk menemukan satu kalimat tentang
pelunasan orang harus menggulir sambil membaca. Tidak ada satu pun kalimat
panduan yang diubah di sini; yang ditambahkan hanya cara memakainya.

### 26.1 Yang ditambahkan

- **Daftar isi yang menempel** di kolom kiri (layar ≥1000 px), berisi tiga
  bagian dengan jumlah butirnya. Bagian yang sedang dibaca ditandai
  `IntersectionObserver` (`rootMargin: -40% 0px -55% 0px`), jadi penandanya
  berpindah saat bagian itu melewati tengah layar — bukan saat ia menyentuh
  tepi atas. Di ponsel daftar ini berubah menjadi baris chip mendatar yang ikut
  tergulir bersama konten, bukan panel lengket yang memakan tinggi layar.
- **Pencarian di peramban** yang menyaring 13 butir sekaligus (langkah, tanya
  jawab, pengingat). Bagian yang tidak punya hasil ikut disembunyikan supaya
  tidak ada kartu kosong; jawaban yang cocok **langsung terbuka** tanpa satu
  klik lagi, dan tertutup kembali saat pencarian dikosongkan. Hitungannya
  diumumkan lewat `aria-live`: "3 dari 13 butir cocok".
- **Keadaan kosong sendiri** ("Tidak ada panduan yang cocok") dengan saran kata
  yang memang ada di halaman — hanya muncul saat pencarian tidak menemukan apa
  pun, bukan saat kotak masih kosong.
- **Buka/tutup semua jawaban** dengan `aria-pressed` dan label yang berganti.
- **Perintah penjadwal** `php artisan rental:remind` kini satu baris kode dengan
  tombol **Salin perintah**. Tombolnya memakai penyalin bersama yang sudah ada
  di `berkah-admin.js` (`data-adm-copy`, butuh konteks aman); tanpa HTTPS atau
  tanpa JS tombolnya tetap tersembunyi, jadi tidak pernah ada tombol mati.
- `Escape` mengosongkan pencarian, dan tautan bagian memakai `scroll-margin-top`
  setinggi topbar supaya judul tidak tertutup bilah atas.

### 26.2 Bukti

- **jsdom atas pratinjau** (skrip halaman yang sama): **41 pemeriksaan lolos,
  0 gagal** — 13 butir terhitung, saring "pelunasan" → 2 butir, "QRIS"
  (huruf besar/kecil bebas) → satu jawaban dan otomatis terbuka, bagian tanpa
  hasil tersembunyi, pengosongan memulihkan semuanya, `Escape` bekerja,
  buka/tutup semua menjaga `aria-pressed`, dan keadaan tanpa hasil menampilkan
  "0 dari 13 butir cocok" beserta saran kata.
- **`AdminGuideViewTest`** (9 tes, 93 pernyataan): isi panduan utuh (termasuk
  semua tautan kerja dan saringan `pending`), penanda butir, pengumuman hasil
  saring, daftar isi, penyalin perintah, aturan CSS (lengket, satu kolom <1000
  px, sembunyi saat dicetak, `[hidden]` benar-benar menyembunyikan, reduced
  motion), dan larangan teks larik/placeholder. Gabungan
  `/tmp/uji-tampilan.php`: **634 pernyataan lolos, 0 gagal**.
- Regresi jsdom: notifikasi 28/0, audit 24/0, profil 33/0, ubah profil 42/0,
  katalog 19/0, voucher 24/0, universitas 24/0, buku kas 7/0.
- 37 kelas di view ini punya aturan CSS; 1024 kurung kurawal CSS seimbang;
  pratinjau 0 kesalahan HTML, 0 placeholder, tiga berkas balas **200**;
  `node --check berkah-admin.js` bersih (skrip halaman ini tidak menyentuh berkas
  bersama).

Pratinjau: `docs/preview/admin-panduan.html` — 375 px, 1280 px, tema gelap
1280 px, dan keadaan "pencarian tanpa hasil" 1280 px.

Dengan ini seluruh halaman role admin pada tahap 3 selesai: pesanan, buku kas,
jadwal, lembar serah terima, voucher, universitas, katalog, jejak audit,
notifikasi, profil, ubah profil, dan panduan.

---

## 27. Audit halaman tamu: di mana skill desain baru berlaku, dan di mana justru berbahaya

Pertanyaan pemilik repo: *"cek halaman lain dari mulai guest — apakah skill
(`design-taste-frontend`) bisa diterapkan dan memaksimalkan yang sebelumnya?"*
Jawaban singkat: **sebagian besar bisa, sebagian besar sudah**, dan sisanya
sengaja tidak diterapkan. Berikut periksa per halaman, beserta buktinya.

### 27.1 Peta halaman tamu

| Halaman | Aturan skill yang berlaku | Keadaan sekarang | Tindakan |
|---|---|---|---|
| `/` katalog | foto memimpin, satu aksi utama, satu fakta di layar pertama, entrance | hero foto nyata (`berkah-atelier-hero.jpg` di krop desktop & ponsel), aksi tunggal "Jelajahi koleksi", catatan fakta "Dirangkai tangan · Tanggal ditahan 24 jam · Admin mengonfirmasi", `data-bk-reveal` | tidak diubah |
| `/katalog/{papan}` | produk besar, swatch mengganti gambar, tombol menekan | gambar 4/5 menempel di desktop, swatch → foto varian, `:active` pada tombol, satu aksi utama | tidak diubah |
| `/keranjang`, `/checkout` | — (layar fungsional) | sudah dirapikan pada putaran sebelumnya | tidak diubah |
| `/masuk`, `/daftar`, `/lupa-kata-sandi` | copy polos, tombol kerja + objek, galat hidup | label kalimat, `aria-live` pada galat, tombol tampilkan sandi, keadaan memuat | tidak diubah |
| `/apresiasi/{token}` | — (dibatasi privasi) | sengaja hanya jumlah suka; tes melarang membocorkan produk, penerima, ucapan, dan alamat | **tidak boleh** ditambah foto |
| panel admin | — (domain lain) | diselesaikan pada §20–§26 | tidak diubah |

### 27.2 Yang tidak diterapkan, dan alasannya

- **Babak foto 12–20 gambar**: asetnya tidak ada. Menambal dengan foto stok
  berarti pelanggan melihat papan yang bukan milik usaha ini — bertentangan
  dengan aturan skill sendiri ("nothing is invented").
- **Shader, scene, WebGL**: hanya untuk produk teknis. Toko papan bunga bukan
  domainnya; menambahkannya justru menurunkan kepercayaan.
- **"Satu bagian per layar setinggi 1440×900"**: itu ritme halaman penawaran.
  Katalog adalah daftar yang harus bisa dipindai; memaksakan ritme itu akan
  menyembunyikan produk di bawah lipatan.
- **Angka/efek "dealt moment" buatan**: skill melarang mengarang; semua angka
  di halaman tamu sudah berasal dari data (jumlah pilihan, unit tersedia,
  jumlah suka, tarif).

### 27.3 Yang memang ditemukan, dan diperbaiki

Audit otomatis atas seluruh view tamu (kelas tanpa aturan CSS, id ganda,
`img` tanpa dimensi, `aria-*` ganda, rujukan `aria-describedby`/`for`/`href="#"`
yang putus, `href="#"`, formulir POST tanpa `@csrf`, tombol tanpa `type`)
menghasilkan **nol pelanggaran** — kecuali satu hal yang selama ini hanya
ditangani di sisi admin: **sasaran sentuh**.

Empat kendali tamu lebih kecil dari 44 px dan tidak punya pengecualian untuk
layar sentuh: tombol suka **40 px**, tombol warna **34 px**, saran pencarian
**40 px**, tindakan pada kartu pelacakan pesanan **36 px**. Di desktop kerapatan
itu disengaja; di ponsel ibu jari tidak bisa mengenai sasaran selebar itu.
Sekarang keempatnya naik ke `var(--bk-touch)` (44 px) **hanya** pada
`(pointer: coarse)`, mengikuti pola yang sudah dipakai admin. Kerapatan desktop
tidak berubah — dan tes memastikan angka dasarnya tetap 34/40/40/36.

### 27.4 Bukti

- **`GuestTouchTargetTest`** (5 tes, 17 pernyataan): `--bk-touch: 44px` ada,
  blok `(pointer: coarse)` memuat keempat kendali, nilai dasar desktop tetap
  kecil, stepper jumlah & tombol utama tetap dijaga blok lamanya, dan kelas yang
  diatur benar-benar dipakai view tamu (bukan CSS mati). Gabungan
  `/tmp/uji-tampilan.php`: **651 pernyataan lolos, 0 gagal**.
- **Probe tamu yang "gagal" ternyata artefak waktu**, bukan regresi:
  penandaan tombol keranjang sengaja ditunda satu tick (agar validator lain
  sempat membatalkan) dan jumlah suka menunggu jawaban `fetch`. Probe baru
  `guest-async.cjs` menunggu keduanya: **17 pemeriksaan lolos, 0 gagal** —
  status memuat, label "Menambahkan…", `aria-busy`, `name/value` tetap
  terkirim, kiriman ganda dicegah, label pulih setelah `pageshow`, jumlah suka
  0 → 1 → 0, pengumuman pembaca layar, `aria-pressed` sinkron.
- Pemeriksaan markup tamu: 0 kelas tanpa aturan CSS, 0 id ganda, 0
  `aria-describedby` ganda, 0 rujukan putus, 0 formulir POST tanpa CSRF, 0
  tombol tanpa `type`, 0 `href="#"`.

## 28. Sintaks Blade: 88 view diperiksa, 0 blok menggantung

### 28.1 Masalah yang hendak dijawab

Galat `ParseError: unexpected token "endif"` (atau `"endforeach"`) tidak
muncul saat berkas ditulis, melainkan saat halaman dirender: Blade mengubah
`@if … @endif` menjadi `if (…): … endif;`, dan bila satu penutup hilang, PHP
baru mengeluh ketika view itu dikompilasi. Akibatnya satu berkas rusak bisa
lolos berhari-hari sampai ada yang membuka halamannya.

### 28.2 Hitungan mentah menyesatkan — kesalahan pertama saya

Pemeriksa cepat berbasis regex (hitung `@if` vs `@endif`, `@foreach` vs
`@endforeach`) melaporkan **25 dari 88 view bermasalah**. Semuanya palsu:

- `@section('judul', route('admin.rental.orders', ['status' => 'pending']))`
  adalah bentuk satu baris yang **tidak** punya `@endsection`; hitungan
  mentah menagihnya.
- `@empty` di tengah `@forelse` adalah penanda tengah, bukan pembuka blok
  yang butuh `@endempty`.
- `@enderror`, `@endauth`, `@endguest`, `@endisset` tidak dikenali sebagai
  penutup sehingga setiap `@error(...)` tampak menggantung.

Kesimpulan: keseimbangan direktif hanya bisa diperiksa oleh pengurai kecil
yang tahu bentuk-bentuk di atas, bukan oleh pencacah kata.

### 28.3 Yang dibuat

`tests/Feature/BladeDirectiveBalanceTest.php` (5 tes):

1. **Pengurai** membaca tiap view, membuang lebih dulu bagian yang bukan
   direktif — komentar `{{-- --}}`, isi `@verbatim … @endverbatim`, dan isi
   blok `@php … @endphp` — sambil mempertahankan jumlah barisnya agar nomor
   baris pada pesan galat tetap tepat. `@@if` diperlakukan sebagai teks
   biasa. `@empty` polos dibedakan dari `@empty($x)`; `@php(...)` satu
   ekspresi tidak dianggap membuka blok. Pembuka ditumpuk, penutup dicocokkan,
   dan pesan galat menyebut baris pembuka sekaligus penutup yang diharapkan.
2. **Uji mutu pemeriksa** (agar tidak "selalu hijau"): teks rusak
   `@if → @foreach → @endif` harus dilaporkan sebagai blok tertukar,
   `@if` tanpa penutup sebagai "tidak pernah ditutup", `@endif` sendirian
   sebagai "tanpa blok yang dibuka", dan teks seimbang (termasuk
   `@forelse/@empty/@endforelse`) tidak boleh dilaporkan.
3. **Direktif di dalam komentar, `@php`, dan `@verbatim` diabaikan.**
4. **`@@if` bukan direktif.**
5. **Seluruh view** (`resources/views/**/*.blade.php`) diperiksa sekaligus,
   dengan syarat minimal 80 berkas agar tes tidak lolos diam-diam ketika
   penelusuran direktori salah. Ditambah pemeriksaan khusus
   `rental/daily-sheet.blade.php` dan `rental/vouchers.blade.php`.

### 28.4 Hasil

- **88 view diperiksa, 0 blok menggantung, 0 penutup berlebih.**
- `rental/daily-sheet.blade.php`: 5 `@if`/5 `@endif`, 2 `@foreach`/
  2 `@endforeach`, 2 `@else` — seimbang.
- `rental/vouchers.blade.php`: 6 `@if`/6 `@endif`, 7 `@error`/7 `@enderror`,
  2 `@php`/2 `@endphp`, 2 `@foreach`/2 `@endforeach`, 1 `@forelse`/
  1 `@endforelse` dengan 1 `@empty` di dalamnya — seimbang.
- Bukti silang: seluruh view juga diurai menjadi PHP lalu dilinting
  (`php -l`): **88/88 tanpa galat sintaks**.
- Gabungan `/tmp/uji-tampilan.php`: **663 pernyataan lolos, 0 gagal**
  (sebelumnya 651; +12 dari kelas baru).

### 28.5 Bila galat masih muncul di server

Karena view di repo ini seimbang, `ParseError` yang tersisa hampir pasti
berasal dari **view terkompilasi lama** di `storage/framework/views/` —
Laravel memuat berkas hasil kompilasi itu, bukan `.blade.php` aslinya.
Urutan yang disarankan:

1. `php artisan view:clear`
2. buka ulang halaman; bila masih galat: `php artisan optimize:clear`
3. kirim jejak galat lengkap. Baris pertama jejak menyebut berkas seperti
   `storage/framework/views/ab12cd….php`; nama hash itu bisa dicocokkan
   dengan view sumbernya, dan nomor barisnya menunjuk baris di view sumber.
   Tanpa jejak itu, perbaikan hanya menebak.

## 29. Galeri foto papan: banyak foto per item, foto per warna, pratinjau saat kursor berhenti

### 29.1 Keputusan bentuk

Satu papan sekarang bisa punya **banyak foto**, dan tiap foto boleh **terikat
ke satu warna**. Tiga pilihan desain yang menentukan:

1. **Satu tabel, satu kolom penentu.** `rental_product_images` menyimpan
   `rental_product_variant_id` yang boleh kosong. Kosong berarti foto berlaku
   untuk semua warna; terisi berarti foto hanya tampil saat warna itu dipilih.
   Alternatif "kolom galeri berupa JSON di produk" ditolak: foto perlu dihapus,
   dipindah warna, dan diurutkan satu per satu lewat formulir yang bisa gagal
   sendiri — itu pekerjaan baris tabel, bukan satu teks panjang.
2. **Foto umum tidak dibuang saat warna dipilih.** Satu foto rangkaian sering
   berlaku untuk semua warna. Kalau foto umum disembunyikan begitu warna
   dipilih, galeri jadi kosong hanya karena admin tidak mengunggah ulang foto
   yang sama untuk tiap warna.
3. **Foto lama tetap menang di atas foto umum, kalah dari foto khusus warna.**
   Urutan `coverPath()`: foto khusus warna → `rental_product_variants.image_path`
   (fitur lama) → foto umum → `rental_products.image_path`. Papan yang sudah
   punya foto per warna tidak berubah tampilannya hanya karena ada galeri baru.

### 29.2 Panel admin

Bagian **Galeri foto** pada tiap papan:

- **Unggah banyak foto sekaligus** (`photos[]`, maksimal 8 berkas, tiap berkas
  maksimal 5 MB, JPG/PNG/WebP). Berkas disimpan di `catalog/photos`.
- **Pilih warna tujuan**: "Semua warna" atau salah satu warna papan.
- **Buat warna baru di tempat yang sama**: nama, kode warna, dan stok. Warna
  dibuat dalam transaksi yang sama dengan fotonya, jadi admin yang baru
  memotret satu warna tidak perlu pindah ke bagian varian lalu mengunggah
  ulang. Mengisi warna baru **dan** memilih warna lama sekaligus ditolak
  dengan kalimat yang menjelaskan pilihannya; nama warna yang sudah ada juga
  ditolak.
- **Per foto**: pindah warna, teks alternatif (maksimal 160 karakter),
  "Jadikan foto utama" (menggeser nomor urut, bukan menyimpan angka negatif),
  dan hapus dua langkah lewat `_delete_form` yang sudah dipakai panel lain.
- **Berkas tidak tertinggal**: foto yang dihapus, warna yang dihapus, dan papan
  yang dihapus membersihkan berkasnya — tetapi hanya bila berkas itu tidak
  dipakai baris lain.

### 29.3 Halaman tamu

- **Detail papan**: satu foto besar + deretan foto kecil yang bisa diklik
  (`catalog/_gallery.blade.php`). Foto milik warna lain disembunyikan, foto
  umum selalu tampil, dan foto yang sedang besar ditandai `aria-current`.
  Tanpa JavaScript seluruh deretan tetap terlihat.
- **Kartu katalog & keranjang**: memakai foto warna yang dipilih, bukan foto
  papan yang sama untuk semua warna.
- **Pratinjau saat kursor berhenti** (hanya di peramban bermouse,
  `(hover: hover) and (pointer: fine)`): menahan kursor atau memfokuskan swatch
  mengganti foto besar ke warna itu **tanpa** mengubah `variant_id`, harga,
  label, atau batas stok. Kursor pergi → foto pulih ke warna yang benar-benar
  dipilih. Di layar sentuh tidak ada pratinjau: ketukan langsung memilih, jadi
  tidak ada foto yang "berkedip" sebelum pilihan terkirim.

### 29.4 "Mulai Rp …" di hero

Angkanya **dihitung dari katalog**, bukan ditulis tangan: papan aktif termurah
pada kategori aktif dengan `base_price > 0`, lalu ditampilkan sebagai
"Mulai Rp 450.000 per hari" **beserta nama papannya**, supaya angkanya bisa
diperiksa sendiri oleh pemilik usaha. Bila katalog kosong atau semua harga 0,
baris itu tidak muncul sama sekali — lebih baik diam daripada menawarkan angka
yang tidak bisa dipesan. Varian **tidak** mengubah harga (keputusan lama tetap
dipegang), jadi "mulai" tidak bisa berbeda antarvarians.

### 29.5 Bukti

- `tests/Feature/CatalogGalleryTest.php` (10 tes): migrasi & indeks, urutan
  `photosFor`/`coverPath`, batas unggah, rute, markup galeri (tombol
  `type="button"`, `width`/`height`, `aria-current`), kartu & keranjang,
  asal-usul angka hero, CSS, dan perilaku skrip.
  Gabungan `/tmp/uji-tampilan.php`: **770 pernyataan lolos, 0 gagal**
  (sebelumnya 754).
- `jsdom` (`/tmp/wasm-php/gallery.cjs`): **32 pemeriksaan lolos, 0 gagal**.
  Yang dibuktikan: keadaan awal mengikuti server; hover mengganti foto tanpa
  mengubah `variant_id`/label/`aria-pressed`; `mouseleave` memulihkan foto;
  klik berpindah warna termasuk menyembunyikan foto warna lama dan
  mempertahankan foto umum; klik foto kecil hanya mengganti foto besar;
  `focusin`/`focusout` berperilaku sama; layar sentuh tanpa pratinjau tapi
  ketukan tetap memilih.
- Regresi skrip lama: katalog 19/0, panduan 41/0, profil 33/0, ubah profil
  42/0, notifikasi 28/0, audit 24/0, tamu-async 17/0.
- CSS: `berkah-experience.css` 1035/1035 pasang kurung,
  `berkah-admin.css` 1030/1030.

### 29.6 Yang harus dijalankan di server

1. `php artisan migrate` — membuat tabel `rental_product_images`.
2. `php artisan storage:link` bila belum (berkas disimpan di disk `public`).
3. `php artisan view:clear` — halaman detail dan panel katalog berubah.

Suite Laravel penuh **belum** dijalankan dari sini (tidak ada `vendor/` di
lingkungan ini). Mohon jalankan `git pull && php artisan test` dan kirim
hasilnya bila ada yang merah.

## 30. Putaran perbaikan setelah `php artisan test` di mesin pengguna

Laporan: **18 gagal / 848 lulus**. Tujuh di antaranya bisa dibaca langsung dari
keluaran; sisanya tidak ikut tersalin. Karena lingkungan ini tidak punya
`vendor/`, tes pemindai berkas dijalankan ulang dengan harness kecil
(`/tmp/uji-laravel.php`: `TestCase`, `File` facade, `collect()`, helper path,
autoload `App\`) sehingga kesalahan yang sama bisa ditelusuri dan diperbaiki.
Hasil akhir harness: **4335 pernyataan lolos**, sisa 12 kegagalan semuanya
"class Laravel tidak ada / permintaan HTTP" — bukan cacat kode.

### 30.1 Yang diperbaiki

| Tes | Sebab | Perbaikan |
| --- | --- | --- |
| `ResponsiveLayoutTest::test_kendali_sentuh…` | Regex menuntut blok `(pointer: coarse)` berbentuk persis; empat kendali baru (putaran 27) menambah selektor di blok yang sama | Tes membaca **semua** blok kasar lalu memeriksa tiap chip punya `min-height: var(--bk-touch)`, bukan urutan teks |
| `TypographyScaleTest::test_no_literal_text_size…` | Label warna pada foto galeri memakai `10px` | `var(--bk-fs-2xs)` |
| `UiDefaultsTest::test_no_view_prints_the_word_array` | Komentar di `profile_edit.blade.php` menyebut kata "Array" | Komentar ditulis "larik literal" |
| `UiDefaultsTest::test_format_tanggal_jam_seragam` | `audit/index.blade.php` memakai `format('H:i')` sendirian | `format('d/m/Y H:i')` (dua tempat) |
| `UiDefaultsTest::test_setiap_kolom_validasi_punya_label…` + `ValidationAttributeTest` | Kunci validasi baru belum punya nama Indonesia: `photos`, `photos.*`, `alt`, `new_variant_name`, `new_variant_color`, `new_variant_stock`, `primary`; serta `actor_id`, `action`, `date_from`, `date_to` di panel audit | Ditambahkan di `lang/id/validation.php` bagian `attributes` |
| `FormPlaceholderTest::test_contoh_isian_memakai_kata_contoh` | Lima kotak pencarian memakai placeholder berupa label ("Nama papan…", "Nama kampus…", …) | Bentuk yang diterima tes: "Cari …" |
| `AdminSurfaceTest::test_view_admin_tidak_memakai_style_sebaris…` | Swatch "warna baru" memakai nilai heksa tetap di atribut `style` | Nilainya dinamis: `--bk-swatch:{{ old('new_variant_color', '#85092d') }}` |
| `UiAccessibilityTest::test_kolom_bergalat_ditandai_aria_invalid` | Tiga kolom di formulir **ubah** universitas tidak bertanda `aria-invalid` padahal pesan galatnya ada | `@error(...) aria-invalid="true" @enderror` pada `name`, `delivery_fee`, `collection_fee` |
| `CssTokensTest::test_setiap_var_css_punya_definisi` | Lima token yang nilainya memang dipasang dari markup/skrip tidak terdaftar di daftar putih tes: `--bk-swatch`, `--i`, `--spark-len`, `--surface-raised`, `--bk-danger-ink` | Kelimanya masuk `DYNAMIC` **dengan komentar asal nilainya**, sesuai maksud tesnya sendiri |

### 30.2 Catatan

- Perbaikan `aria-invalid` dan format tanggal bukan akibat fitur galeri; itu
  cacat lama yang baru terlihat karena suite penuh akhirnya dijalankan. Pesan
  galat yang dibaca pelanggan dan admin sekarang tidak lagi menampilkan nama
  kolom mentah.
- Bukti ulang setelah perbaikan: `php-wasm-cli /tmp/uji-tampilan.php` →
  **770 pernyataan lolos, 0 gagal**; jsdom galeri **32/0**, tamu-async **17/0**,
  pratinjau katalog **19/0**; kurung CSS 1035/1035 dan 1030/1030.
- 12 kegagalan yang tersisa di harness adalah keterbatasan lingkungan
  (`Illuminate\…` tidak ada, `config()`, permintaan HTTP), bukan kode. Bila
  `php artisan test` masih merah di mesin pengguna, **kirim daftar nama tes
  yang gagal** — tujuh yang terbaca sudah ditutup, sisanya perlu nama tesnya
  untuk ditelusuri tanpa menebak.

## 31. Putaran kedua: tiga `ParseError` dan kebocoran nama papan di hero

Laporan pengguna setelah `a2e1277`: **8 gagal / 858 lulus (6979 pernyataan)**.
Tiga nama tes terbaca di ekor keluaran; lima sisanya tidak tersalin.

Akar masalahnya bukan tiga, melainkan **dua sebab** yang tersebar:

### 31.1 Direktif Blade yang menempel pada kata sebelumnya

| View | Baris | Teks |
| --- | --- | --- |
| `rental/daily-sheet.blade.php` | 112 | `… WIB@if(auth()->user()) … @endif` |
| `rental/return-sheet.blade.php` | 121 | `… WIB@if(auth()->user()) … @endif` |
| `rental/vouchers.blade.php` | 272 | `… pesanan sewa@if($sisa) … @endif` |

Blade hanya membaca direktif yang didahului batas kata
(`preg_match('/\B@(@?\w+…)/')` di `BladeCompiler::parseToken()`). Karena `B`
pada `WIB` adalah karakter kata, `@if` dianggap teks biasa dan **tidak**
dikompilasi menjadi `if (…)`; `@endif` di ujung baris tetap dikompilasi
menjadi `endif;`. Hasilnya `ParseError: unexpected token "endif"` — persis
galat yang muncul di mesin pengguna, termasuk `daily-sheet` dan `vouchers`.

Perbaikan: satu spasi sebelum `@if` di ketiga tempat.

Kenapa tes penjaga tidak menangkapnya: `BladeDirectiveBalanceTest` dulu
menghitung **setiap** `@nama` tanpa peduli karakter sebelumnya, jadi pasangan
`@if … @endif` yang menempel tetap dianggap seimbang. Sekarang pemeriksa itu
melaporkan direktif yang menempel pada kata (`… menempel langsung pada kata
sebelumnya, jadi tidak dibaca Blade sebagai direktif (beri spasi)`) dan punya
tes khusus untuk kasus `WIB@if(...)`. `return-sheet` ikut dipatok di daftar
berkas yang wajib seimbang.

### 31.2 Nama papan bocor lewat harga hero

`RentalDateFilteringTest` mewajibkan papan yang penuh pada tanggal terpilih
tidak muncul di halaman (`assertDontSee('Papan Penuh')`). Daftar produk sudah
disaring per tanggal, tetapi hero di luar penyaringan itu mencetak
`Mulai Rp 100 per hari <span>Papan Penuh</span>` — nama papan yang justru
sedang disembunyikan. Baris harga sekarang berhenti di satuan
(`Mulai Rp 100 per hari`), dan `RentalCatalogController` tidak lagi mengirim
kunci `'nama'`. `CatalogGalleryTest` diperbarui: ia sekarang menegaskan nama
papan **tidak boleh** ada di markup hero maupun di larik `$mulaiDari`.

### 31.3 Alat baru: `tools/lint-blade.php`

Pemeriksa regex hanya meniru cara Blade membaca direktif; kasus 31.1 lolos
karena tiruan itu terlalu longgar. Karena itu ada alat yang memakai
**BladeCompiler asli** aplikasi:

```bash
php tools/lint-blade.php
```

Alat ini mengompilasi semua `resources/views/**/*.blade.php` (komponen
`<x-…>` dilewati karena butuh container), lalu menjalankan `php -l` pada hasil
kompilasi — tahap yang persis menghasilkan `ParseError` saat render. Keluar
dengan kode 1 bila ada berkas bermasalah. Sudah diuji: dengan view rusak
buatan (`<p>Dicetak WIB@if($u) … @endif</p>`) alat ini menunjuk berkas, baris,
dan token `endif`-nya.

Bukti untuk seluruh repo: **89 view dikompilasi, 0 bermasalah** (0 → 3 sebelum
perbaikan; `daily-sheet`, `return-sheet`, `vouchers`).

### 31.4 Bukti ulang

- `php tools/lint-blade.php` (autoload harness) → 89 view, 0 galat.
- Harness `/tmp/uji-laravel.php`: `BladeDirectiveBalanceTest` **16/0**
  (termasuk tes baru), `CatalogGalleryTest` **104/0**, `ALL` **4340 lolos /
  12 gagal** — keduabelasnya kegagalan lingkungan (`Illuminate\…` tidak ada,
  `config()`, permintaan HTTP), sama seperti putaran sebelumnya.
- Tes yang masih menunggu dijalankan di mesin pengguna (butuh DB/HTTP):
  `RentalDateFilteringTest`, `RentalScheduleTest`, `RentalVoucherTest`.

## 32. Putaran ketiga: sisa tiga kegagalan setelah `795fcba`

Laporan pengguna: **3 gagal / 864 lulus (7026 pernyataan)** — dan kelima
kegagalan yang dulu tidak terbaca ternyata ikut sembuh bersama `795fcba`
(ketiganya pecahan dari dua `ParseError` tadi).

| Tes | Sebab | Perbaikan |
| --- | --- | --- |
| `RentalAuthPresentationTest::test_password_recovery_uses_brand_and_surfaces_status_without_animation_dependencies` | View menulis "Jika email **itu** terdaftar", tes mencari "Jika email terdaftar" — kata "itu" memutus kalimatnya | View memakai kalimat yang sama dengan `lang/id/passwords.php`: "Jika email terdaftar, tautan pemulihan sudah dikirim." |
| `RentalCatalogTest::test_catalog_admin_form_survives_non_scalar_retry` | Tes mengirim `name` dan `base_price` sebagai larik. Validasi menolaknya, tetapi saat formulir digambar ulang `{{ old('name') }}` memanggil `e()` dengan larik → `TypeError: htmlspecialchars(): Argument #1 ($string) must be of type string, array given`, halaman 500 | `App\Support\InputSanitizer::text()` mengubah nilai lama menjadi teks (larik/objek → kosong), dipakai di **16 titik** di empat view: `catalog/admin`, `rental/universities`, `rental/addons`, `rental/vouchers` |
| `RentalDateFilteringTest::test_catalog_filters_by_confirmed_overlap_and_preserves_dates_to_checkout` | Chip tanggal di keranjang hanya berisi rentang + catatan "bisa diubah saat checkout", tanpa label apa pun — tes mencari "Tanggal pilihan" | Chip mendapat label `.cart-dates__label` ("Tanggal pilihan:") sebelum rentangnya |

### 32.1 Kenapa diperbaiki menyeluruh, bukan satu kolom

`RentalCatalogTest` hanya menyentuh panel katalog, tetapi pola
`{{ old('kolom') }}` yang sama ada di 15 kolom lain. Satu unggahan larik
(`name[]=…`) cukup untuk mematikan seluruh formulir dan menghapus semua isian
pengguna. Karena itu penjaganya dipasang di semua tempat, dan
`tests/Feature/FormValueGuardTest.php` memindai **semua** view: setiap
`{{ old(` yang dicetak langsung dianggap pelanggaran. Tes yang sama memastikan
`InputSanitizer::text()` mengembalikan `''` untuk larik, objek, dan `null`.

### 32.2 Catatan soal tangkapan layar "Problems" di VS Code

Intelephense menandai 22 masalah di `storage/framework/views/*.php`
(`Undefined variable '$__env'`, `Undefined method 'user'`, dan dua
`unexpected token "endif"`). Berkas di folder itu adalah **hasil kompilasi**
Blade dan selalu ditulis ulang saat view berubah, jadi:

- dua galat `endif` di sana adalah sisa kompilasi **sebelum** `795fcba`
  (voucher baris 307, lembar harian baris 121) — sumbernya sudah diperbaiki;
- `$__env`, `$date`, `$receiving`, `$returning` bukan variabel tak dikenal:
  Blade menyuntikkannya saat kompilasi (`$__env` adalah objek view), dan
  Intelephense tidak tahu konteks itu.

Untuk membersihkan sisa kompilasi lama: `php artisan view:clear`. Untuk
menghentikan galat palsu di editor, keluarkan folder itu dari analisis
(mis. `intelephense.files.exclude: ["**/storage/framework/views/**"]` di
`.vscode/settings.json`; berkas itu memang diabaikan git di repo ini).

### 32.3 Bukti

- `tools/lint-blade.php` → **89 view, 0 galat sintaks**.
- Harness `/tmp/uji-laravel.php ALL` → **4352 lolos / 12 gagal** (semuanya
  lingkungan: `Illuminate\…`, `config()`, permintaan HTTP);
  `FormValueGuardTest` 3/0, `BladeDirectiveBalanceTest` 16/0,
  `CatalogGalleryTest` 104/0.
- `/tmp/uji-tampilan.php` **775/0**; jsdom galeri 32/0, tamu-async 17/0,
  pratinjau katalog 19/0; kurung CSS 1037/1037 dan 1030/1030.

## 33. Audit halaman pelanggan (dasbor, daftar pesanan, detail pesanan, detail unit)

Diminta sebelum menyentuh halaman pelanggan. Metodenya: membaca keempat view
beserta pengendali, `berkah-experience.css`/`berkah-theme.css`, dan tata letak
`catalog/layout.blade.php`; mengukur berat kiriman halaman; memeriksa kueri
pengendali; lalu mencocokkannya dengan tes yang sudah ada supaya usulan tidak
menabrak kontrak yang sudah dipatok.

### 33.1 Yang sudah baik — jangan diutak-atik

| Hal | Bukti |
| --- | --- |
| Sasaran sentuh ≥ 44 px di layar sentuh | blok `@media (pointer: coarse)` menaikkan `.bk-jump a`, `.bk-tracking-item__actions a`, `.bk-like`, `.bk-variant` ke `var(--bk-touch)` |
| Pengumuman status untuk pembaca layar | `role="status"` pada sisa notifikasi, tautan salin, `aria-live` pada `data-cart-total-count` |
| Keadaan kosong dibedakan | `/sewa` membedakan "tidak ada untuk kata kunci", "belum ada dengan status itu", dan "belum ada pesanan" |
| Filter bertahan & bisa direset | formulir GET + `withQueryString()` + "Atur ulang filter" |
| Tanpa N+1 di halaman berat | `show` memuat `references, units.previews, units.addons, units.payments`; `unit` memuat tujuh relasi; `index` memakai `withCount` + `select` terbatas |
| Bahasa tanggal & jam seragam | `format('d/m/Y H:i')` + ` WIB`, sesuai penjaga `UiDefaultsTest` |
| Isian larik tidak lagi mematikan halaman | `InputSanitizer::text()` (putaran 32) |

Kesimpulan: yang dibutuhkan **bukan tulis ulang**. Empat masalah nyata ada di
bawah ini.

### 33.2 Temuan

| # | Temuan | Bukti | Dampak |
| --- | --- | --- | --- |
| **T1** | Dasbor menghitung empat hal yang tidak pernah dicetak: lima pesanan terakhir, jumlah pesanan, jumlah unit aktif, jumlah notifikasi | `DashboardController::customer()` vs `roles/customer/dashboard.blade.php` — keempat variabel muncul 0 kali di view | 3 kueri `count()` + 1 `get()` per muat dasbor |
| **T2** | Daftar `/sewa` tidak menandai pesanan yang **menunggu tindakan pelanggan**, padahal dasbor punya penandanya | `bk-tracking-item__actions` hanya ada di dasbor; `rental/index.blade.php` tidak menghitung ongkos/desain/pembayaran | Pelanggan harus membuka tiap pesanan untuk tahu "saya harus apa?" — keluhan yang sama dengan yang dulu diselesaikan di dasbor |
| **T3** | Detail pesanan mencetak daftar unit **dua kali**: ringkasan `_ordered_items` lalu "Rincian dan tindakan tiap papan" | `rental/show.blade.php` baris include `_ordered_items` dan blok `div.items` tepat di bawahnya | Halaman panjang; pembaca mengira dua daftar itu isinya berbeda |
| **T4** | Dua bahasa visual bercampur: halaman **unit** memakai 3 kartu `.card body` lama, sedangkan halaman detail pesanan sudah menormalkannya | `grep -c 'class="card'` → 4 di `show`, 3 di `unit`. **Koreksi setelah diperiksa**: `show` dibungkus `.bk-order-detail`, dan `.bk-order-detail .card` + `.card.body` sudah menormalkan radius 22 px, padding, dan garisnya — jadi 4 kartu di `show` **tidak** bermasalah. Yang terpapar hanya `unit` | Kartu di halaman unit beradius 20 px dan berpadding lain daripada kartu pesanan di halaman sebelumnya |
| **T5** | Berat kiriman: **±343 KB JS + ±277 KB CSS** per halaman pelanggan, tanpa kompresi | `berkah-controls.js` 100 KB, gsap 72 KB, ScrollTrigger 44 KB, `berkah-ui-kit.js` 28 KB, `berkah-motion.js` 28 KB, lenis 20 KB, `berkah-experience.js` 17 KB, varian 12 KB, pencarian 11 KB, ribbon 8 KB, cart-live 6 KB, price 6 KB, scramble 5 KB, page-transitions 1 KB, smart-back 1 KB; CSS: experience 130 + theme 62 + ui-kit 52 + controls 23 + motion 9 + fonts 2 + page-transitions 1 + blok `<style>` sebaris 7 KB | Inilah "terasa lambat" di ponsel: halaman pesanan memuat mesin form, animasi, dan varian warna yang tidak dipakai |
| **T6** | Aturan bisnis ikut ditulis di Blade: batas tenggang rating dihitung ulang di `show`, dua kebijakan tenggat di-`app()` di `unit` | `$ratingGrace`, `app(RentalPaymentDeadline::class)` | Satu perubahan aturan harus diubah di dua tempat; tidak ada tes yang menjaga keduanya tetap sama |
| **T7** | Sisa pembungkus `@foreach(collect([$unit]) as $unit)` dan `.items` lama di halaman unit | `rental/unit.blade.php` | Membingungkan saat dibaca, tanpa manfaat |
| **T8** | `public/build/` berisi hasil Vite (88 KB JS + 61 KB CSS) yang tidak dirujuk satu view pun | `@vite` tidak dipakai di mana pun | Berat repo; menyesatkan ("apakah aset ini yang dipakai?") |

### 33.3 Prioritas yang saya usulkan

**P1 — sudah dikerjakan di putaran ini**

- **T1**: empat kueri dihapus. Badge notifikasi tetap benar karena header
  menghitungnya sendiri lewat `NavCounts`.
- **T7**: pembungkus sisa dilepas (tampilan tidak berubah).

**P1 berikutnya — paling terasa saat dipakai (T5, bertahap)**

Ini yang paling besar dampaknya dan paling sesuai keluhan "berat", tetapi
**menyentuh kontrak tes**: `ProductVariantTest` mematok
`substr_count($layout, 'berkah-variants.js') === 1` dan `CatalogCardPriceTest`
mematok `asset('js/berkah-price.js')` di layout. Rencana dua langkah:

1. `berkah-variants.js`, `berkah-price.js`, `berkah-cart-live.js` dipindah dari
   tata letak ke `@push('scripts')` di halaman yang memakainya (katalog,
   detail papan, keranjang, checkout). Perkiraan hemat: 24 KB di luar halaman
   katalog, plus 100 KB `berkah-controls.js` untuk halaman tanpa `<select>`.
2. Tumpukan animasi (gsap + ScrollTrigger + lenis + `berkah-motion.js` = 164 KB)
   hanya dimuat bila halaman memang punya `[data-bk-reveal]`/`[data-bk-parallax]`.

Keduanya wajib disertai penyesuaian tes yang mematok lokasi skrip — bukan
menghapus tesnya, tetapi memindahkan patokannya ("muncul tepat sekali di
halaman yang membutuhkannya", "tidak muncul di halaman pesanan").

**P2 — dampak tinggi, risiko rendah**

- **T2**: chip tindakan di kartu `/sewa` (memakai perhitungan yang sama dengan
  dasbor, dipindah ke satu `Support` agar tidak ada dua versi aturan).
- **T4**: 7 blok `card body` → kelas `bk-*` supaya radius/padding/bayangan sama
  dengan `/sewa`.
- **T3**: ringkasan `_ordered_items` digabung ke judul bagian, bukan dua daftar.

**P3 — kerapian**

- **T6**: pindahkan aturan tenggat/rating ke `App\Support` yang sudah ada pola
  (`RentalLabels`, `OrderedItems`), lalu rujuk dari Blade.
- **T8**: hapus `public/build/` (atau pakai betulan lewat `@vite`); putuskan
  salah satu, jangan dua-duanya.

### 33.4 Bukti putaran ini

- `tools/lint-blade.php` → 89 view, 0 galat sintaks.
- `BladeDirectiveBalanceTest` 16/0; `/tmp/uji-tampilan.php` 775/0.
- Perubahan T1 tidak menyentuh tes pemindai: `QueryColumnTest` dan
  `AdminClarityTest` hanya memeriksa metode `admin()` pada pengendali yang sama
  (`min('confirmation_deadline')`, `hariIniTerima`, `hariIniKembali`), bukan
  `customer()`.

## 34. Putaran T2 + T4: "menunggu tindakanmu" di daftar pesanan, kartu unit diseragamkan

Dikerjakan sesuai pilihan pengguna: kerjakan T2 dan T4 lebih dulu, T5
(performa) menyusul. Animasi tetap dipertahankan di semua halaman pelanggan,
jadi rencana T5 nanti hanya memindahkan skrip katalog/keranjang — bukan
memangkas GSAP/Lenis.

### 34.1 T2 — daftar pesanan menyebut pekerjaan yang tertunda

Sebelumnya penanda "setujui ongkos / tinjau desain / bukti bayar ditolak"
hanya dihitung di beranda pelanggan, dengan **memuat** relasi `previews` dan
`payments` untuk empat unit. Daftar `/sewa` tidak punya penanda apa pun.

Yang ditambahkan:

| Bagian | Isi |
| --- | --- |
| `RentalOrderUnit` | Tiga scope: `awaitingTransportApproval`, `awaitingDesignReview`, `withRejectedPayment` — semuanya mengecualikan unit yang sudah dikembalikan, dan scope ongkos hanya menyentuh unit yang memang diantar/dijemput |
| `App\Support\CustomerActions` | `CHIPS` (alias `withCount` → label), `counts()` (alias yang dipasang ke query), `fromCounts()` (label yang benar-benar tampil, nol dilewati) |
| `RentalOrderController::index()` | Tiga hitungan digabung ke `withCount` yang sudah ada — **tidak** ada query kedua dan tidak ada unit yang dimuat |
| `rental/index.blade.php` | Chip "Menunggu tindakanmu" di kartu, menautkan ke detail pesanan; jumlah unit ikut disebut bila lebih dari satu |
| CSS | `.bk-order-actions*` mengikuti rupa chip di beranda; sasaran sentuh 44 px di `pointer: coarse`; varian tema gelap di `berkah-theme.css` |

Kenapa dihitung di query: daftar menampilkan 20 pesanan per halaman. Memuat
relasi untuk menghitungnya berarti ratusan baris unit dan pembayaran per
halaman — persis pola yang membuat halaman terasa lambat di ponsel.

### 34.2 T4 — halaman unit memakai kerangka kartu yang sama

Pemeriksaan ulang mengoreksi temuan awal: 4 kartu di `rental/show` **sudah**
dinormalkan oleh `.bk-order-detail .card` (radius 22 px, padding
`clamp(16px, 2.6vw, 22px)`). Yang benar-benar berbeda hanya `rental/unit`,
karena halamannya tidak memakai kerangka itu.

Perbaikan: isi halaman unit dibungkus `<div class="bk-order-detail">`, jadi
kartu `.card` di dalamnya otomatis ikut radius, garis, padding, dan jarak yang
sama dengan halaman sebelumnya — tanpa satu baris CSS baru dan tanpa menyalin
aturan.

### 34.3 Penjaga baru

`tests/Feature/CustomerOrderActionsTest.php` (7 tes, semuanya lolos tanpa
basis data):

- ketiga scope ada dan memakai syarat yang benar (dibaca dari sumber, bukan
  `method_exists()`, supaya bisa jalan tanpa `vendor/`);
- hitungan ikut `withCount` — tes menghitung `substr_count($controller,
  'withCount(') === 1` supaya tidak ada query kedua yang menyelinap;
- chip benar-benar dicetak dan menautkan ke detail pesanan;
- alias `withCount` dan label `CHIPS` tidak bisa berbeda (setiap alias wajib
  punya label);
- angka nol tidak menghasilkan chip;
- CSS chip, cincin fokus, aturan 44 px `pointer: coarse`, dan tema gelap ada;
- halaman unit memakai `bk-order-detail` dan aturan penormalkan kartunya ada.

### 34.4 Bukti

- `tools/lint-blade.php` → 89 view, 0 galat sintaks.
- Harness `ALL` → **4383 lolos / 12 gagal** (keduabelasnya kegagalan
  lingkungan: `Illuminate\…`, `config()`, permintaan HTTP).
- `/tmp/uji-tampilan.php` **775/0**; kurung CSS 1042/1042 (experience) dan
  288/288 (theme).
- Yang belum bisa saya buktikan di sini: tampilan chip pada data nyata dan
  query `withCount` terhadap MySQL — keduanya butuh basis data, jadi minta
  konfirmasi lewat `php artisan test` di mesin pengguna.

## 35. Katalog 500 karena migrasi tertinggal, dan progres pesanan pindah ke halaman pesanan

Dua hal dari laporan pengguna: halaman katalog publik melempar
`QueryException` di mesin pengembangan, dan bagian "Progres pesananmu"
diminta pindah dari beranda ke halaman pesanan.

### 35.1 `rental_product_images` tidak ada — migrasi belum dijalankan

Galatnya:

```
SQLSTATE[42S02]: Base table or view not found: 1146
Table 'berkah_preview_dev.rental_product_images' doesn't exist
```

Penyebabnya bukan kode: migrasi
`2026_11_22_000028_create_rental_product_images.php` sudah ada dan benar
(isinya `Schema::create('rental_product_images', …)`), tetapi **belum
dijalankan** di basis data pengembangan. Kueri yang gagal datang dari eager
load `RentalCatalogController::index()` → `->with(['category', 'variants', 'images'])`,
jadi halaman katalog — halaman pertama yang dibuka orang — langsung 500
sementara halaman lain normal. Gejala itu mudah disalahartikan sebagai
"katalog rusak".

Perbaikan di mesin pengguna:

```bash
php artisan migrate
```

Untuk basis data pengembangan yang boleh dikosongkan:
`php artisan migrate:fresh --seed`.

**Supaya tidak terulang**, ada pemeriksa baru:

```bash
php artisan simalun:check-migrations
```

Ia menjawab dua pertanyaan: migrasi mana yang belum tercatat di tabel
`migrations`, dan tabel mana yang dibuat migrasi tetapi tidak ada di basis
data. Daftar tabelnya **dibaca dari isi berkas migrasi**, bukan ditulis tangan
— jadi fitur baru otomatis ikut diperiksa. Keluar dengan kode 1 bila ada yang
tertinggal, sehingga bisa dipakai di skrip pemasangan atau sebelum demo.

Bagian yang bisa diuji tanpa basis data dipisah ke
`App\Support\MigrationCheck` (`belumJalan()`, `tabelDibuat()`, `tabelHilang()`)
dan dijaga `tests/Feature/MigrationCheckTest.php` (6 tes).

### 35.2 "Progres pesananmu" pindah ke halaman Pesanan saya

Alasannya masuk akal: bagian itu menampilkan unit yang sedang berjalan,
sedangkan daftar pesanan ada di halaman lain. Pelanggan harus berpindah
halaman untuk membandingkan keduanya.

| Sebelum | Sesudah |
| --- | --- |
| `roles/customer/dashboard.blade.php` memuat bagian progres + query `$trackedUnits` di `DashboardController::customer()` | Bagian dipindah utuh ke partial baru `rental/_tracking.blade.php`, dipanggil `rental/index.blade.php` (halaman `/sewa`) |
| Beranda: sapaan, progres, pratinjau katalog | Beranda: sapaan + dua tombol (katalog, **Pesanan saya**), lalu pratinjau katalog |
| `.bk-dashboard-tracking` | `.bk-tracking` (nama lama tidak ditinggal sebagai CSS mati) |

Rincian yang ikut dijaga:

- **Perhitungan di luar filter.** `$trackedUnits` dihitung sebelum alur
  pencarian/koreksi, jadi unit yang sedang dikerjakan tidak hilang hanya karena
  pelanggan mengetik kata kunci di daftar pesanan.
- **Tetap empat unit terbaru**, dengan relasi yang benar-benar dibaca partial
  (`order`, `previews`, `payments`) — bukan seluruh riwayat.
- **Ringkasan satu baris, bukan stepper penuh**: `_progress_bar` tetap dipakai
  (lima segmen + "Tahap 2 dari 5"), sedangkan stepper lima lingkaran tetap
  milik halaman detail pesanan dan halaman unit. Komentar `_progress_bar`
  diperbarui karena tempat pemakaiannya berubah.
- **Tombol di beranda**: `<p class="bk-dashboard-welcome__actions">` baru
  dengan dua tombol sejajar (`display: flex`, membungkus di layar sempit),
  supaya jalan ke pesanan tetap ada tanpa menampilkan progresnya.
- Sasaran sentuh 44 px (`pointer: coarse`), cincin fokus, dan varian tema gelap
  untuk chip tindakan tetap berlaku seperti sebelumnya.

### 35.3 Tes yang menyesuaikan + penjaga baru

| Tes | Perubahan |
| --- | --- |
| `ProgressJourneyTest::test_stepper_tampil_di_halaman_unit_dan_daftar_pesanan` | Assertion "Progres pesananmu / `bk-tracking-item` / `Belum lunas` / `Tahap 2 dari 5`" dipindah ke `route('rental.orders.index')`, ditambah penegasan beranda **tidak** memuatnya |
| `ProgressPresentationTest` | Nama tes menjadi `test_stepper_lengkap_di_halaman_pesanan_dan_ringkasan_di_daftar`; ringkasan diperiksa di `rental/_tracking.blade.php`, dan beranda wajib bebas dari `_progress_bar` maupun `_progress_steps` |
| `CustomerTrackingPlacementTest` (baru, 6 tes) | Satu sumber partial; beranda bersih dari bagian **dan** query-nya; controller beranda tidak lagi menyiapkan `$trackedUnits`; daftar menghitungnya sebelum alur pencarian; tombol beranda + CSS-nya ada; tidak ada CSS mati bernama lama |

### 35.4 Catatan kecil yang sengaja **tidak** diubah

Nomor pesanan lama tampil sebagai UUID (terlihat di tangkapan layar:
`3dcfb339-4b22-4afl-950b-72139f8ed357`). `App\Support\OrderReference` sudah
membuat nomor yang bisa dibaca (`BK-261127-001`) untuk pesanan **baru**, tetapi
baris lama tetap berisi UUID. Menyingkatnya di tampilan akan menyesatkan
(potongan UUID bukan nomor pesanan) dan memecah tes yang memang memeriksa
nomor pesanan apa adanya. Yang benar: migrasi data untuk pesanan lama — belum
dikerjakan, dan tidak menghalangi apa pun.

### 35.5 Bukti

- `tools/lint-blade.php` → **90 view** (satu partial baru), 0 galat sintaks.
- Harness `ALL` → **4428 lolos / 12 gagal**; keduabelasnya kegagalan
  lingkungan (`Illuminate\…`, `config()`, permintaan HTTP), bukan kode.
  `CustomerTrackingPlacementTest` 6/0, `MigrationCheckTest` 6/0,
  `CustomerOrderActionsTest` 7/0.
- `/tmp/uji-tampilan.php` 775/0; jsdom galeri 32/0, tamu-async 17/0, pratinjau
  katalog 19/0; kurung CSS 1044/1044, 288/288, 1030/1030.
- Yang butuh mesin pengguna: `php artisan migrate`, lalu `php artisan test`
  dan `php artisan simalun:check-migrations`.

## 36. "Rp 225.000 / Rp 225.000" — satu variabel yang tertimpa

Dilaporkan dari kartu katalog: harga tampil dua kali dengan angka yang sama,
sedangkan keterangan satuan ("/ hari") hilang.

### 36.1 Sebabnya

Di `public/js/berkah-price.js`, `paint()` memakai nama `label` untuk **dua**
hal berbeda:

```js
var label = price.getAttribute('data-unit-label') || 'hari';   // "hari"
...
var label = rupiah(unit * qty * days);                          // "Rp 225.000"
if (per) {
    per.textContent = days > 1 ? 'untuk ' + days + ' hari' : '/ ' + label;
}
```

Penimpaan kedua menghapus satuan sebelum dipakai, jadi yang tercetak adalah
`"/ Rp 225.000"`. Server menulis markup yang **benar** (`/ hari`), sehingga
tanpa JavaScript kartunya normal — bug ini hanya muncul pada jalur yang
menggambar ulang harga, yaitu kartu katalog dan halaman detail.

### 36.2 Perbaikannya

Dua nama yang tidak bisa tertukar:

| Variabel | Isi |
| --- | --- |
| `unitLabel` | satuan harga dari `data-unit-label` — `hari` atau `acara` |
| `amount` | angka rupiah hasil `unit × qty × days` |

`per.textContent` sekarang memakai `unitLabel`. Hasil di kartu:

```
Rp 225.000 / hari
Rp 75.000 × 3 unit
```

### 36.3 Bukti: skripnya benar-benar dijalankan

Bug seperti ini tidak terlihat dari pemeriksaan teks berkas — nilai yang
salah baru muncul setelah `paint()` dijalankan. Karena itu markup
`catalog/_price` disusun ulang di jsdom, `berkah-price.js` dieksekusi apa
adanya, lalu hasil render diperiksa (`/tmp/wasm-php/price-display.cjs`,
**13 pernyataan**):

| Kasus | Sebelum | Sesudah |
| --- | --- | --- |
| 1 unit / 1 hari | `/ Rp 75.000` ❌ | `/ hari` ✅ |
| 3 unit / 1 hari | `/ Rp 225.000` ❌ | `/ hari` ✅ |
| 3 hari | `untuk 3 hari` ✅ | `untuk 3 hari` ✅ |
| satuan acara | `/ Rp 225.000` ❌ | `/ acara` ✅ |
| jumlah diubah dari isian | `/ Rp 150.000` ❌ | `/ hari` ✅ |

Sebelum diperbaiki: **8 lulus, 5 gagal**; sesudahnya **13 lulus, 0 gagal**.

### 36.4 Penjaga di suite PHP

- `CatalogCardPriceTest::test_keterangan_satuan_harga_tidak_mengulang_angka_total`
  (baru) menolak `var label = rupiah(` dan `'/ ' + label`, serta mewajibkan
  `unitLabel` dan `amount` dipakai sebagaimana mestinya.
- `ScrambleNumbersTest` disesuaikan: patokan `total.textContent = label`
  menjadi `total.textContent = amount` — maksudnya tetap sama (tanpa skrip
  acak, harga tetap tampil), hanya nama variabelnya yang berubah.

### 36.5 Bukti lain

- `tools/lint-blade.php` → 90 view, 0 galat sintaks (tidak tersentuh putaran ini).
- Harness `ALL` → **4434 lolos / 12 gagal** (semua kegagalan lingkungan).
- `/tmp/uji-tampilan.php` 775/0; jsdom galeri 32/0, tamu-async 17/0, pratinjau
  katalog 19/0; kurung CSS 1044/1044, 288/288, 1030/1030.

Catatan: pelanggan sudah menjalankan `php artisan migrate`, sehingga tabel
`rental_product_images` kini ada dan katalog tidak lagi 500.

## 37. 22 "Problems" di VS Code — penjelasan dan pencegahannya

Pertanyaan pengguna: kenapa tab **Problems** menampilkan 22 masalah di
`storage/framework/views/0b019811b28bca8edcdc60be42de2a48.php`, padahal berkas
itu tidak ada di repo.

### 37.1 Isi folder itu hasil kompilasi

`storage/framework/views/` menyimpan PHP hasil kompilasi Blade: dibuat ulang
setiap view berubah, tidak pernah masuk git (`storage/framework/views/.gitignore`
berisi `*`), dan boleh dihapus kapan saja. Nama berkasnya hash, jadi tidak
berhubungan dengan nama view di `resources/views/`.

### 37.2 Dua puluh di antaranya galat palsu

Intelephense memeriksa berkas kompilasi sebagai PHP biasa, tanpa tahu bahwa
Blade menyuntikkan variabel ke hasil kompilasinya:

| Pesan | Sebenarnya |
| --- | --- |
| `Undefined variable '$__env'` (9×) | Objek view yang disuntikkan Blade ke setiap hasil kompilasi |
| `Undefined variable '$date'` (3×) | Berasal dari `@foreach(... as $date)` di view |
| `Undefined variable '$receiving'`, `'$returning'` (4×) | Variabel loop pada lembar serah terima |
| `Undefined method 'user'` (2×) | `auth()->user()` di dalam direktif; tipenya baru diketahui saat runtime |

Tidak satu pun bisa muncul saat halaman dibuka. Yang benar-benar berbahaya
hanya **sintaks PHP** hasil kompilasi.

### 37.3 Dua sisanya dulu nyata, sekarang tidak

```
Syntax error: unexpected token 'endif'  (ln 121, ln 307)
```

Itu sisa kompilasi **sebelum** `795fcba`: `rental/return-sheet.blade.php` dan
`rental/vouchers.blade.php` (`WIB@if(...)` yang tidak dibaca Blade sebagai
direktif). Sumbernya sudah diperbaiki; berkas kompilasi lama baru hilang
setelah `php artisan view:clear`.

### 37.4 Yang ditambahkan putaran ini

| Berkas | Isi |
| --- | --- |
| `.vscode/settings.json` | `intelephense.files.exclude` untuk `storage/framework/views`, `cache`, `sessions`, `logs`, `public/build`, `vendor`, `node_modules`; `files.watcherExclude`, `search.exclude`, dan asosiasi `*.blade.php` → `blade` |
| `.vscode/extensions.json` | Rekomendasi Intelephense + Laravel Blade |
| `.gitignore` | `/.vscode` diganti `/.vscode/*` + dua pengecualian, karena git tidak bisa mengecualikan berkas di dalam folder yang diabaikan seluruhnya |
| `docs/EDITOR-SETUP.md` | Penjelasan di atas, langkah `php artisan view:clear`, setelan untuk PhpStorm/LSP lain, dan cara memeriksa sintaks Blade yang benar |
| `tests/Feature/EditorSetupTest.php` | 4 tes: pengecualian wajib ada, `settings.json` JSON yang sah, `.gitignore` membuka dua berkas itu **tanpa** membuka seluruh `.vscode`, dan dokumen menjelaskan kedua jenis galat |

Bukti: harness `ALL` → **4452 lolos / 12 gagal** (semua kegagalan lingkungan);
`git check-ignore` menunjukkan kedua berkas `.vscode` tidak diabaikan, sehingga
setelan itu ikut di clone berikutnya.

## 38. Ringkasan progres membocorkan pesanan di luar hasil saringan

Laporan pengguna setelah `768389d`: satu tes merah.

```
RentalCustomerSearchTest::test_pencarian_dan_penyaringan_pesanan_pelanggan
Not to contain: 2372dad0-9038-478d-a838-a884f2d8da02
  → $this->get($url.'?status=cancelled')->assertSee($second->reference)->assertDontSee($first->reference);
```

### 38.1 Sebabnya: bagian baru saya tidak mengikuti filter

Putaran 35.2 memindahkan "Progres pesananmu" ke halaman pesanan, tetapi
kuerinya sengaja dihitung **di luar** filter (alasan saat itu: ringkasan
keadaan). Konsekuensinya: saat pelanggan membuka `?status=cancelled`, daftar
memang hanya berisi pesanan yang dibatalkan, **tetapi** bagian ringkasan di
atasnya tetap mencetak referensi pesanan `confirmed` miliknya sendiri.

Itu bukan hanya soal tes: halaman yang sedang disaring berjanji menampilkan
hasil saringan, lalu menampilkan pesanan lain di bagian atasnya. Untuk
pelanggan yang menyaring "dibatalkan" saat menyiapkan laporan, angka dan
referensi yang muncul jadi menyesatkan.

### 38.2 Perbaikan

```php
$trackingTampil = empty($filters['q']) && empty($filters['status']) && $orders->onFirstPage();
$trackedUnits = $trackingTampil ? RentalOrderUnit::with(...)->…->get() : collect();
```

Tiga akibat yang semuanya disengaja:

1. **Dengan filter aktif**, bagian ringkasan tidak dirender — daftar bersih
   berisi hasil saringan saja.
2. **Di halaman kedua dan seterusnya**, bagian itu juga tidak dirender: isinya
   hanya akan mengulang ringkasan yang sama.
3. **Kuerinya tidak dijalankan** saat bagiannya tidak tampil — satu query lebih
   sedikit pada setiap pencarian dan setiap halaman > 1.

Perhitungannya juga dipindah ke **setelah** blok koreksi kata kunci, sehingga
memakai paginator yang sudah final (bukan hasil sebelum koreksi).

### 38.3 Penjaga

`CustomerTrackingPlacementTest` bertambah satu tes:
`test_ringkasan_hanya_tampil_saat_tanpa_filter_dan_di_halaman_pertama`. Isinya
memaku tiga hal — syarat filter + halaman pertama, kueri yang hanya berjalan
saat perlu (`$trackedUnits = $trackingTampil ? RentalOrderUnit::with(` …
`: collect();`), dan urutan perhitungan setelah `$koreksi = null;`.

### 38.4 Bukti

- `tools/lint-blade.php` → 90 view, 0 galat.
- Harness `ALL` → **4454 lolos / 12 gagal** (semua kegagalan lingkungan);
  `CustomerTrackingPlacementTest` 7/0.
- Yang menunggu mesin pengguna: `RentalCustomerSearchTest` (butuh basis data).

## 39. T3 — satu daftar unit di detail pesanan

### 39.1 Masalahnya

`rental/show.blade.php` mencetak **dua** daftar unit:

1. `@include('rental._ordered_items')` — ringkasan: nomor, nama, warna, status,
   tanggal, item tambahan, harga;
2. `.items` — kartu tiap papan: nama, warna, status, langkah progres, tanggal,
   penerima, item tambahan, tombol tindakan.

Isinya nyaris sama. Yang benar-benar hanya ada di daftar pertama adalah
**harga**; sisanya pengulangan. Akibatnya halaman pesanan dua kali lebih panjang
dari yang perlu, dan pembaca mengira dua daftar itu menyajikan hal berbeda.

### 39.2 Perbaikan

- `_ordered_items` **tidak lagi** dipakai di halaman pelanggan. Partial itu tetap
  dipakai `checkout` dan `admin-detail` (di admin hanya untuk pesanan multi-unit
  — pola yang sudah ada di sana).
- Data tetap dinormalkan lewat `App\Support\OrderedItems::fromUnits()`, dihitung
  **sekali** di awal halaman, lalu kartu membaca barisnya lewat
  `$items[$loop->index]`.
- Ke dalam kartu dipindah: **harga sewa** (`bk-unit-price`, `Rp X / hari` atau
  `Rp X / paket N hari`) dan **contoh warna** varian (`bk-swatch`).
- Di kepala pesanan ditambah satu baris: `Sewa N papan: Rp X`, dengan catatan
  kecil bahwa unit yang dibatalkan tidak dihitung. Labelnya sengaja "Sewa",
  bukan "Total": ongkos antar tidak termasuk dan disetujui terpisah per papan.
- Aturan penamaan harga mengikuti putaran 36: satu angka + satuan, tidak diulang.

### 39.3 Penjaga

`OrderedItemsTest::test_detail_pesanan_pelanggan_tidak_mengulang_daftar_unit`
memaku: tidak ada include `_ordered_items`, tepat satu
`data-bk-reveal-group="units"`, `OrderedItems::fromUnits`, `bk-unit-price`,
`$item['price_amount']`, `bk-swatch`, dan pengecualian unit batal pada total.
`test_partial_dipakai_checkout_dan_admin` menggantikan daftar tiga berkas lama
(show dikeluarkan dengan alasan yang ditulis di tes).

## 40. T6 — aturan tenggat dan rating keluar dari Blade

### 40.1 Rating: satu aturan, dua salinan

Syarat "pesanan boleh dinilai" ditulis dua kali: di
`RentalFeedbackController::orderRating()` (penjaga kiriman) dan di
`rental/show.blade.php` (`$ratingGrace`, `$ratingSettled`). Satu perubahan di
sisi server bisa meninggalkan formulir yang tetap tampil padahal kirimannya
pasti ditolak.

Sekarang keduanya memakai `App\Support\OrderRating`:
`graceCutoff()`, `unitSettled()`, `eligible()`, `rejectionMessage()`.
Formulir: `@elseif(\App\Support\OrderRating::eligible($order->units))`.
Controller: `if (! OrderRating::eligible($units)) throw … rejectionMessage()`.

### 40.2 Pembayaran: `app()` di dalam tampilan

`rental/unit.blade.php` membuat dua layanan langsung dari Blade
(`RentalPaymentDeadline`, `RentalDesignDeadline`) lalu memakai hasilnya di
belasan tempat — termasuk `$deadlinePolicy->graceDeadline($unit)` di tengah
paragraf. Aturan bisnis yang hidup di tampilan tidak bisa diuji tanpa merender
halaman.

Sekarang `App\Support\UnitPaymentState::for($unit)` menghitung semuanya sekali
(`netPaid`, `pendingAmount`, `payable`, `lateEligible`, `canSubmit`,
`graceDeadlineBatas`, `graceDeadline`, `designDeadline`, `designOverridden`)
dan pengendali `customerUnit()` mengirimkannya sebagai `$bayar`. Tampilan
tinggal membaca `$bayar->…` — 53 rujukan, tanpa satu pun `app()`.

Dua batas tenggang tetap dipisah dengan sengaja: `graceDeadlineBatas` (batas
kirim bukti, selalu ada) dan `graceDeadline` (hanya diisi bila unit batal karena
`payment_timeout`). Menggabungkannya akan membuat kalimat pembatalan muncul di
unit yang tidak batal.

### 40.3 Bukti

- `OrderRatingTest` — 4 tes perilaku (dilewati di harness tanpa Carbon/Eloquent,
  berjalan di mesin pengguna) + 1 tes paritas sumber.
- Verifikasi logika di sandbox lewat `/tmp/cek/cek-rating.php` dengan stub
  Carbon/Eloquent: **10 lulus / 0 gagal** (batal, kembali, produksi, pending,
  acara 30 hari lalu, acara 2 hari lalu, campuran, ada yang belum, semua batal,
  tanpa unit).
- `UnitPaymentRuleTest` — 4 tes: tampilan tanpa `app()`, pengendali menghitung
  sekali, kelas memuat semua aturan lama, dua batas tenggang tetap terpisah.

## 41. T8 — `public/build/` dan keputusan T5

### 41.1 `public/build/` bukan beban repo

Audit awal menyebut "berat repo". Setelah diperiksa: direktori itu **tidak
terlacak** (`git ls-files public/build` kosong) dan sudah diabaikan lewat baris
`/public/build` + `/public/hot` di `.gitignore`. Yang tersisa hanyalah 156 KB di
komputer pengembang setelah percobaan `npm run build`, dan tidak satu view pun
memakai `@vite`, jadi hasil build itu tidak pernah dirujuk saat halaman dirender.

Karena itulah **tidak ada yang dihapus dari git** — tidak ada yang bisa dihapus.
Yang ditambahkan hanya penjaga agar hasil build tidak pernah ikut terkomit:
`FrontendAssetsTest::test_hasil_build_vite_tidak_pernah_ikut_terkomit`.
Bila ingin membersihkan cakram: `rm -rf public/build` (aman, tidak dirujuk).

### 41.2 T5 ditolak atas keputusan pengguna

Rencana memindahkan `berkah-variants.js`, `berkah-price.js`,
`berkah-cart-live.js`, `berkah-scramble.js`, `berkah-search.js` ke `@push('scripts')`
dan memuat `berkah-controls.js` (100 KB) hanya di halaman ber-`<select>`/`date`/
`number` **tidak dikerjakan**. Pengguna memilih keduanya tetap global:

- kontrol form tetap di semua halaman — tidak ada kotak pilihan yang tampil beda
  antarhalaman;
- skrip katalog/keranjang tetap dimuat di semua halaman.

Konsekuensi yang diterima: dasbor, notifikasi, keranjang, profil, alamat, dan
bantuan tetap memuat ±129 KB skrip yang tidak dipakainya. **Jangan tawarkan
pemindahan ini lagi** kecuali pengguna memintanya sendiri. Animasi (GSAP,
ScrollTrigger, Lenis, reveal) tetap utuh seperti sebelumnya.

## 42. Panel admin: gulir yang macet, kotak kosong, dan sidebar kaca

Tiga keluhan dari tangkapan layar pengguna. Dua yang pertama bug dengan sebab
yang bisa ditunjukkan di kode; yang ketiga permintaan desain.

### 42.1 Gulir terasa seret, bergetar, kadang tidak bergerak

Bukan satu sebab, melainkan tiga lapis yang saling menumpuk:

1. **Dua mesin gulir di satu halaman.** Panel admin memuat
   `layouts.component._form_controls`, dan partial itu memuat GSAP + Lenis
   (`berkah-motion.js`). Lenis menghaluskan roda mouse untuk seluruh dokumen,
   sementara sidebar admin adalah `position: fixed` dengan `overflow-y: auto`
   dan topbar-nya `position: sticky`. Dua pengendali gulir di halaman seperti
   ini saling tarik: halaman menyusul jari, topbar dan sidebar ikut dihitung
   ulang setiap frame — persis rasa "seret/bergetar".
2. **`overscroll-behavior: contain` pada sidebar.** Begitu daftar menu sampai
   di ujung, roda mouse berhenti menggerakkan apa pun. Karena sidebar menutupi
   seperempat lebar layar, pengguna sering menggulir tepat di atasnya →
   halaman terasa "tidak bisa digulir".
3. **Sisa kunci gulir.** Drawer/sidebar ponsel memakai
   `body.adm-layer-open`, dan lapisan kontrol `_form_controls` memakai
   `body.fc-scroll-lock` + `position: fixed`. Bila satu langkah pembersihan
   terlewat — halaman dipulihkan dari cache peramban, tab ditinggal saat sheet
   terbuka, atau navigasi terjadi di tengah animasi — kunci tertinggal dan
   halaman tidak dapat digulir **maupun diklik**.

Perbaikan:

| Sebab | Perbaikan |
| --- | --- |
| Lenis di kerangka aplikasi | `<html lang="id" data-bk-no-smooth>` di `layouts/admin.blade.php`. `berkah-motion.js` sudah membaca penanda itu dan melewati Lenis; **GSAP reveal, hitungan angka, dan bar tetap jalan** |
| Roda mouse tertahan | `overscroll-behavior: auto` pada `.adm-sidebar` |
| Kunci tertinggal | `pulihkanGulir()` di `berkah-admin.js`, dipanggil pada `pageshow` (bfcache) dan `visibilitychange`; hanya membersihkan bila tidak ada `.adm-drawer[data-open]`, `.fc-layer`, `.bk-dialog[open]`, atau `.adm-sheet[data-open]` |
| Batang gulir mendatar di sidebar | `overflow-x: hidden` (kepala/kaki memakai margin negatif) |

### 42.2 "Tambah papan" tampil sebagai kotak kosong

`catalog/admin.blade.php` menaruh kartu "Kategori" dan `<details>` "Tambah
papan" dalam `.adm-grid--split`. Grid meregangkan anak-anaknya
(`align-items: stretch` bawaan), jadi `<details>` yang **tertutup** ikut
setinggi daftar kategori di sebelahnya — hasilnya kotak kosong setinggi ±460
piksel dengan satu baris judul di atasnya.

Perbaikan: `.adm-grid--split { align-items: start; }` dan
`.adm-grid > details.adm-card { align-self: start; }`. Kartu lipat kembali
sebesar isinya, baik tertutup maupun terbuka.

### 42.3 Sidebar liquid glass

Struktur dipertahankan (merek → navigasi dari `App\Support\AdminNav` → kartu
mode uji coba → identitas pengguna), karena markup itu sudah memegang
`aria-current`, `aria-label`, dan target sentuh 44 px. Yang disusun ulang adalah
permukaannya:

- **Kaca**: latar wine semi-tembus pandang (α .88–.95) + `backdrop-filter:
  blur(18px) saturate(150%)`, garis kilau 1 px di tepi kanan, dan aura radial
  yang bergerak 18 detik — pelan, tidak menuntut perhatian.
- **Pil aktif**: tiga lapis (kilau atas, garis tepi, bayangan rose) plus batang
  penanda 3 px di kiri. Butir non-aktif hanya mendapat garis tepi tipis saat
  hover, supaya tidak ada dua hal yang tampak aktif sekaligus.
- **Kepala dan kaki lengket**: merek selalu terlihat, identitas dan tombol
  keluar selalu terjangkau walau daftar menu panjang. Latarnya gradien ke
  transparan agar tidak terbaca sebagai kotak terpisah.
- **Label kelompok** memakai garis rambut ke kanan — pemisah tanpa menambah
  kotak.

Anggaran yang dijaga:

| Hal | Nilai | Alasan |
| --- | --- | --- |
| Kontras teks | putih 8,4:1 · label 5,7:1 · nav idle 6,7:1 (kasus kaca paling terang) | Semua ≥ 4,5:1. Diukur dengan perhitungan WCAG di `AdminSidebarGlassTest` |
| Blur | 18 px, bukan 26 px | Sidebar tetap di atas konten yang bergulir, jadi blur dihitung ulang setiap frame; 18 px terasa sama tetapi jauh lebih murah |
| Lapisan dekoratif | `pointer-events: none` dan `z-index: 0`; isi `z-index: 1` | Kaca tidak boleh menelan klik |
| Radius | hanya `--adm-r-sm/md/lg/xl` | Menjaga `AdminPolishTest` (satu skala radius) |
| Tanpa `backdrop-filter` | `@supports not (…)` → wine pekat | Kaca transparan tanpa blur membuat teks hilang di atas konten terang |
| Transparansi dikurangi | `@media (prefers-reduced-transparency: reduce)` → pekat | Preferensi pengguna menang atas estetika |
| Gerak minimal | aura berhenti | Menghormati `prefers-reduced-motion` |
| Rel ikon tablet & drawer ponsel | kepala/kaki kembali statis, tanpa margin negatif, aura mati di ponsel | Rel 84 px tidak boleh meluber; aura ber-blur tidak sepadan di ponsel |

### 42.4 Bukti

- `AdminSidebarGlassTest` — 9 tes: gulir asli pada layout, `overscroll-behavior`,
  pemulihan kunci, kartu lipat, dua lapis kaca, jalan keluar `@supports`,
  kepala/kaki lengket, gerak minimal, dan **perhitungan kontras WCAG**.
- Harness `ALL` → **4499 lolos / 9 gagal (lingkungan) / 7 dilewati**.
- `tools/lint-blade.php` → 90 view, 0 galat sintaks.
- `AdminPolishTest` (skala radius) dan `UiKitTest` (baris selektor bilah sisi)
  tetap lolos tanpa diubah.

### 42.5 Yang belum bisa diverifikasi di sini

Sandbox tidak punya peramban, jadi rasa gulir dan tampilan kaca belum dilihat
mata. Yang sudah pasti: penanda `data-bk-no-smooth` dibaca sebelum Lenis dibuat,
Lenis tidak lagi berjalan di panel admin, dan nilai kontras sudah dihitung.
Bila masih ada satu perangkat yang terasa aneh, ada jalan keluar tanpa mengubah
kode: buka halaman dengan `?gerak=mati` (pilihan diingat).

## 43. Sembilan asersi merah di harness jsdom — semuanya usang, bukan bug

Sebelum putaran ini ada 9 asersi merah yang tercatat "belum diselidiki" di
`header-state.cjs` (4) dan `filter-sheet.cjs` (3), ditambah dua harness lain
yang ikut merah saat disapu ulang (`booked-dates.cjs` 4, `ui-kit.cjs` 6).
Setelah ditelusuri satu per satu, **tidak ada satu pun yang berasal dari
aplikasi**. Penyebabnya tiga pola yang berulang, dan semuanya ada di berkas uji
sendiri (harness tidak disimpan di repo, jadi tidak ada perubahan kode produk
di putaran ini).

| Harness | Asersi | Sebab sebenarnya |
| --- | --- | --- |
| `filter-sheet.cjs` | 3 (isi tanggal, label, layer tertutup) | Selector `.fc-cal__day:not(:disabled)` juga mengenai `<div class="fc-cal__day is-empty">` — sel pembantu tata letak tanpa `data-date`. Diperbaiki menjadi `button.fc-cal__day:not(:disabled):not(.is-empty)`; sesudah itu ketiga asersi lolos dan pemilih tanggal terbukti bekerja |
| `header-state.cjs` | 4 (ringkas/melebar) | (1) `syncHeader` dijadwalkan lewat `requestAnimationFrame` + tween morph, sedangkan asersi berjalan seketika; (2) setelah klik "kembali ke atas" ada `headerHold` 1200 ms yang memang menahan sinkronisasi; (3) jsdom tidak punya tinggi tata letak, jadi ambang melebar 16 px, bukan ±62 px seperti di peramban. Ditambah jeda yang sesuai dan digulir ke 0 |
| `booked-dates.cjs` | 4 + crash | Fixture memakai tanggal tetap November 2026, sementara jam sandbox sudah Desember 2026 → kalender membuka bulan yang salah dan `[data-date="2026-11-28"]` tidak pernah dirender. Fixture dibekukan ke Maret 2027 lewat `value` (kalender membuka bulan dari nilai terpilih) |
| `ui-kit.cjs` | 6 | (1) Penandaan "Menambahkan…" sengaja ditunda satu tick (`setTimeout`) supaya validasi `berkah-controls.js` di fase yang sama bisa membatalkannya; (2) jsdom memancarkan `pageshow` sesudah skrip dievaluasi, dan handler `pageshow` melepas status memuat — harness harus menunggu; (3) jumlah suka sekarang hidup di `<span data-bk-like-count>` di dalam `[data-bk-like-total]` (agar ikon hati tidak ikut terhapus saat angka diperbarui), sedangkan harness masih membaca teks `♡ 1 suka` langsung; (4) teks pembaca layar tombol suka kini `Disukai`/`Suka`, tanpa glyph hati |

### 43.1 Hasil

- Sapuan seluruh harness jsdom: **60 dari 60 hijau**, tidak ada yang merah.
- Yang ikut terbukti bekerja setelah harnessnya dibetulkan (bukan diasumsikan):
  pemilihan tanggal di sheet filter, penonaktifan tanggal yang sudah dibooking
  beserta label/title-nya, penolakan isian manual atas tanggal terblokir,
  penandaan status memuat tombol keranjang, dan pembaruan angka suka tanpa
  menghapus ikon.

### 43.2 Pelajaran untuk putaran berikutnya

Harness jsdom yang menulis markup sendiri harus dianggap **kode uji**, bukan
kebenaran: setiap kali markup atau kontrak Blade berubah (atribut, span
tambahan, teks), harness ikut usang. Tiga tanda paling sering: selector yang
juga mengenai elemen tata letak, tanggal tetap yang dibandingkan dengan jam
sekarang, dan asersi sinkron atas perilaku yang sengaja ditunda satu tick.

## 44. Nomor pesanan lama (UUID) akhirnya dimigrasikan

§35.4 mencatat pekerjaan ini sebagai "bisa ditunda, bukan penghalang". Pada
putaran ini pengguna memutuskan untuk **migrasikan datanya**, jadi dikerjakan.

### 44.1 Masalahnya

`rental_orders.reference` dulu diisi UUID. Sejak `App\Support\OrderReference`
dibuat, pesanan baru mendapat nomor yang bisa dibaca (`BK-261127-001`), tetapi
pesanan lama dibiarkan. Akibatnya satu daftar pesanan bisa memuat dua gaya
nomor sekaligus: satu rapi dan bisa diucapkan lewat telepon, satu deretan acak
36 karakter yang tidak muat di layar ponsel.

### 44.2 Yang dikerjakan

| Bagian | Isi |
| --- | --- |
| `database/migrations/2026_11_22_000029_migrate_uuid_order_references.php` | Menambah kolom `reference_legacy` (36 karakter, nullable, unik), lalu memberi nomor baru kepada setiap pesanan yang masih UUID. `down()` mengembalikan nomor lama dan membuang kolomnya |
| `app/Support/LegacyOrderReferences.php` | Mesin migrasinya: `count()`, `migrate(bool $dryRun, ?callable)`, `hasLegacyColumn()` |
| `app/Console/Commands/MigrateOrderReferences.php` | `php artisan simalun:migrate-references [--dry-run] [--force]` untuk melihat lebih dulu, atau menyelesaikan sisa setelah pemulihan cadangan |
| `App\Support\OrderReference::isLegacyUuid()` | Satu tempat yang tahu bentuk UUID (dipakai migrasi dan tampilan) |
| Pencarian pelanggan, pencarian admin, saran pencarian | Ikut mencari `reference_legacy` — tapi hanya bila kolomnya ada |
| `rental/admin-detail.blade.php` | Menampilkan "Nomor lama" bila pesanan pernah dimigrasikan, supaya admin bisa mencocokkan struk/WhatsApp lama |

Empat aturan yang dipegang:

1. **Tanggal nomor mengikuti `created_at` pesanan**, bukan tanggal migrasi.
   Tanpa ini, pesanan setahun lalu tampak dibuat hari ini.
2. **Nomor lama tidak dihapus**, disimpan di `reference_legacy`. Struk yang
   sudah dicetak dan pesan WhatsApp yang sudah dikirim memakai nomor lama.
3. **Aman dijalankan berkali-kali.** Hanya baris yang benar-benar masih UUID
   yang disentuh; jalan kedua mengubah nol baris.
4. **Tidak mengunci tabel.** Setiap baris diperbarui dengan syarat nomor
   lamanya masih sama (`where('reference', $lama)`), dan tabrakan nomor unik
   dicoba ulang sampai lima kali dengan nomor berikutnya.

### 44.3 Risiko yang ditutup sebelum sempat terjadi

Pencarian yang menyebut `reference_legacy` akan gagal dengan `Unknown column`
bila kode diperbarui tetapi `php artisan migrate` belum dijalankan — persis
kejadian `rental_product_images` di §35.1. Karena itu kueri pencarian memakai
`LegacyOrderReferences::hasLegacyColumn()` (diingat sekali per permintaan) dan
hanya menyertakan kolom jejak bila memang ada. Halaman tetap berjalan sebelum
migrasi dijalankan, hanya nomor lama belum bisa dicari.

### 44.4 Yang perlu dijalankan pengguna

**Nol: pastikan checkout sudah memuat komit terbaru.** Ketiga berkas baru
(migrasi, perintah artisan, tes) hanya ada di branch
`arena/abd2ecb2-simalun-final`, tidak di `main`. Gejala bila langkah ini
terlewat — dan ketiganya muncul bersamaan:

| Perintah | Pesan yang muncul | Sebab |
| --- | --- | --- |
| `php artisan migrate` | `Nothing to migrate` | berkas migrasi belum ada di checkout |
| `php artisan simalun:migrate-references --dry-run` | `Command … is not defined` | kelas perintah belum ada di checkout |
| `php artisan test --filter=LegacyReference` | `No tests found` | berkas tes belum ada di checkout |

```powershell
cd "D:\Berkah kreatif\berkah-preview"
git fetch origin
git branch --show-current                       # harus arena/abd2ecb2-simalun-final
git pull --ff-only origin arena/abd2ecb2-simalun-final
git log --oneline -3                            # 44d32d7, 608994b, 5a9a0c0
Test-Path .\database\migrations\2026_11_22_000029_migrate_uuid_order_references.php
Test-Path .\app\Console\Commands\MigrateOrderReferences.php
```

Bila `git branch --show-current` bukan branch itu, pindah dulu
(`git switch arena/abd2ecb2-simalun-final`) setelah memastikan tidak ada
perubahan lokal yang belum disimpan (`git status`).

Sesudah itu baru:

```bash
php artisan migrate                                # menjalankan migrasi 000029
php artisan simalun:check-migrations               # harus melaporkan tidak ada yang tertinggal
php artisan simalun:migrate-references --dry-run   # harus melaporkan 0 pesanan lagi
php artisan test --filter=LegacyReference
```

### 44.5 Bukti

- `LegacyReferenceSourceTest` (tanpa basis data, berjalan di sandbox) — 2 tes:
  migrasi & perintah tersedia, pengenal UUID benar, pencarian sadar-kolom,
  tampilan nomor lama ada.
- `LegacyReferenceMigrationTest` (butuh basis data, berjalan di mesin pengguna) —
  6 tes perilaku: nomor UUID diganti + jejak tersimpan, nomor rapi tidak
  disentuh, aman dijalankan dua kali, dua pesanan sehari mendapat urutan
  berbeda, `--dry-run` tidak menulis, dan nomor lama tetap bisa ditemukan.
- Harness `ALL` → **4516 lolos / 9 gagal (lingkungan) / 7 dilewati**.
- `tools/lint-blade.php` → 90 view, 0 galat sintaks.

**Terverifikasi di mesin pengguna** (Windows, MySQL):

```
2026_11_22_000029_migrate_uuid_order_references …… 70.66ms DONE
simalun:migrate-references --dry-run → Semua pesanan sudah memakai nomor
                                       yang bisa dibaca. Tidak ada yang perlu diubah.
php artisan test --filter=LegacyReference → 8 passed (35 assertions)
```

Artinya migrasi mengubah seluruh nomor lama pada sekali jalan, `--dry-run`
sesudahnya menemukan nol sisa, dan keenam tes perilaku yang tidak bisa berjalan
di sandbox (tanpa basis data) lulus di basis data nyata.

### 44.6 Keputusan yang menyertainya

Pada putaran yang sama pengguna memutuskan **tidak membuka PR ke `main`** untuk
branch ini, karena sistem akan dipindahkan ke repositori berbeda. Karena itu:

- branch `arena/abd2ecb2-simalun-final` tetap menjadi tempat seluruh pekerjaan
  sampai pemindahan dilakukan;
- `main` sudah dimasukkan ke branch (merge `5a9a0c0`), jadi saat pemindahan
  terjadi tidak ada konflik yang tertinggal;
- **jangan menawarkan pembukaan PR lagi** kecuali pengguna memintanya.

## 45. "Kenapa formulir filter ada di tengah halaman?" — skrip hanya dimuat untuk tamu/pelanggan

### 45.1 Gejala

Pengguna mengirim tangkapan layar katalog: kartu **"Cari papan untuk tanggalmu"**
beserta tombol *Cari papan* / *Hapus filter* tampil **di dalam alur halaman**,
padahal rancangannya hanya muncul di dalam sheet `<dialog id="bk-filter">`.
Pertanyaannya: "kenapa ada ini?"

### 45.2 Penyebab sebenarnya

Bukan cacat CSS, bukan cache, bukan ketiadaan dukungan `<dialog>`. Pada
`resources/views/catalog/layout.blade.php` skrip pengalaman dimuat bersyarat:

```blade
@if(!auth()->check() || auth()->user()->role === 'customer')
<script src="{{ $asset('js/berkah-experience.js') }}" defer></script>
@endif
```

Peran selain pelanggan/tamu — termasuk **admin** yang membuka katalog publik —
memakai cabang header lama (`.top`), dan justru di cabang itulah skrip tadi
**tidak dimuat**. Tambahan lagi, seluruh kode panel filter di
`public/js/berkah-experience.js` berada **sesudah** penjaga:

```js
if (!header || typeof HTMLDialogElement === 'undefined' || ...) return;
```

`header` = `[data-bk-header]`, yang hanya ada pada navigasi pelanggan. Jadi untuk
admin ada dua lapis sebab: skripnya tidak dimuat, dan seandainya dimuat pun
`filterSlot.appendChild(filterForm)` tidak akan pernah dieksekusi. Formulir
tertinggal di luar dialog — dialog kosong, kartu filter besar di tengah halaman.

### 45.3 Perbaikan

| Berkas | Perubahan |
| --- | --- |
| `resources/views/catalog/layout.blade.php` | Skrip `berkah-experience.js` dimuat **untuk semua peran**; cabang header lama mendapat pemicu sheet (`data-open-dialog="bk-filter"`, tersembunyi sampai JS siap) plus tautan cadangan `href="#catalog-filter"` untuk pengguna tanpa JS. |
| `public/js/berkah-experience.js` | Panel filter dipindah ke bloknya sendiri **sebelum** penjaga header (syaratnya hanya dukungan `<dialog>`): pemindahan formulir ke `[data-filter-slot]`, penampilan pemicu, buka/tutup dialog, pemulihan fokus, dan buka-otomatis saat `data-filter-errors="1"`. `syncHeader()` dan `focusWithoutScroll()` naik ke lingkup bersama; `expand` serta pemeriksaan "pemicu ada di header" kini null-safe. |
| `public/css/berkah-experience.css` | `html.bk-filter-sheet-ready .bk-filter-fallback{display:none}` (tautan cadangan hilang begitu sheet terpasang, tanpa bergantung pada `bk-enhanced`) dan `.top .bk-header-filter{flex:none}`. |

Penanda `html.bk-filter-sheet-ready` sengaja terpisah dari `html.bk-enhanced`:
kelas terakhir mengubah banyak tata letak khusus navigasi pelanggan, sedangkan
header lama tidak boleh ikut berubah hanya karena panel filter aktif.

### 45.4 Akibatnya per peran

| Peran | Header | Skrip | Formulir filter |
| --- | --- | --- | --- |
| Tamu / pelanggan | navigasi pelanggan (`data-bk-header`) | dimuat (dulu & sekarang) | di dalam sheet, dibuka dari pil "Cari & filter" |
| Admin / peran lain | header lama `.top` | **dulu tidak dimuat**, sekarang dimuat | **dulu menganga di alur halaman**, sekarang di dalam sheet |
| Tanpa JS (semua peran) | apa adanya | tidak jalan | tetap di alur halaman, dijangkau tautan `#catalog-filter` — perilaku cadangan yang memang dirancang |

### 45.5 Bukti

- `node --check public/js/berkah-experience.js` bersih.
- Harness jsdom baru (11 kasus) — 4 di antaranya khusus header lama: formulir
  pindah ke slot, pemicu tampil, `bk-filter-sheet-ready` terpasang tanpa
  `bk-enhanced`, klik pemicu membuka dialog **berisi** formulir, galat filter
  membuka sheet otomatis, dan tanpa `showModal` formulir tetap inline.
  Hasil: **11 lolos / 0 gagal**.
- Harness jsdom lama yang menyentuh area ini tetap hijau: `filter-sheet`,
  `filter-dialog-scroll`, `filter-after-removal-test`, `filter-errors-test`,
  `header-state`, `ui-kit`. Lima skrip debug yang merah sejak sebelum perubahan
  menghasilkan keluaran identik pada versi sebelum & sesudah (bukan regresi).
- `tools/lint-blade.php` — 90 view, 0 galat sintaks.
- Harness PHP `ALL` — **4517 lolos / 9 gagal (lingkungan) / 7 dilewati**; angka 9
  dan 7 sama seperti §43, satu tambahan berasal dari asersi `UiKitTest` yang kini
  memeriksa penjaga fokus null-safe.

### 45.6 Yang perlu dilihat pengguna

1. Masuk sebagai **admin**, buka `/` (katalog publik). Kartu filter **tidak lagi**
   menganga di tengah halaman; di header lama muncul pil **Cari & filter**.
2. Tekan pil itu: sheet terbuka (di ponsel naik dari bawah), formulir beserta
   tombol *Cari papan* / *Hapus filter* ada di dalamnya, Escape menutupnya dan
   fokus kembali ke pil.
3. Ulangi sebagai tamu (jendela privat): perilakunya sama seperti sebelumnya.
4. Bila tampilan lama masih terlihat, lakukan muat ulang paksa (Ctrl+F5) —
   berkas JS/CSS versi sebelumnya mungkin masih di cache peramban.

## 46. 116 "Problems" di VS Code — vendor dikecualikan dari indeks Intelephense

### 46.1 Gejala

Pengguna mengirim tangkapan layar VS Code: `tests/Feature/UiAccessibilityTest.php`
menumpuk **116 masalah**, semuanya berbunyi sama:

- `Undefined function 'Tests\Feature\base_path'` (`intelephense(P1010)`)
- `Undefined function 'Tests\Feature\public_path'`
- `Undefined method 'assertSame'` / `'assertStringContainsString'` /
  `'assertMatchesRegularExpression'` (`intelephense(P1013)`)
- `Undefined type 'Illuminate\Support\Facades\File'` (`P1009`)

### 46.2 Sebabnya konfigurasi editor, bukan kode

`.vscode/settings.json` memuat:

```json
"intelephense.files.exclude": [ ..., "**/vendor/**" ]
```

Akibatnya Intelephense **tidak mengindeks `vendor/`**, padahal seluruh simbol
yang dikeluhkan hidup di sana:

| Simbol | Berkas asal |
| --- | --- |
| `base_path()`, `public_path()`, `config()`, `route()` | `vendor/laravel/framework/src/Illuminate/Foundation/helpers.php` |
| `assertSame()`, `assertStringContainsString()` | `vendor/phpunit/phpunit/src/Framework/Assert.php` |
| `Illuminate\Support\Facades\File` | `vendor/laravel/framework/src/Illuminate/Support/Facades/File.php` |

Karena berkasnya tidak ada di indeks, Intelephense menganggap `base_path()` milik
namespace berkas itu sendiri — itulah kenapa pesannya `Tests\Feature\base_path`,
bukan `base_path`. Status bar pada tangkapan layar bahkan menampilkan
`Indexing laravel/framework:12.62.0 … 194/1566 files`: server PHP cerdas itu tahu
versi paketnya, tetapi berkasnya dikecualikan dari indeks.

Bukti bahwa kodenya sendiri sehat: `php -l tests/Feature/UiAccessibilityTest.php`
→ *No syntax errors detected*; `tools/lint-blade.php` → 90 view, 0 galat;
harness PHP `ALL` → 4517 lolos. Tidak satu pun asersi di berkas itu yang gagal
saat benar-benar dijalankan.

### 46.3 Perbaikan

`.vscode/settings.json`:

- `**/vendor/**` **dihapus** dari `intelephense.files.exclude`;
- `"intelephense.environment.includePaths": ["vendor"]` ditambahkan, supaya
  indeks tetap benar walau `vendor/` kelak dipasang di luar akar workspace;
- `files.watcherExclude` dan `search.exclude` **tetap** memuat `vendor`/`build`,
  jadi kecepatan pencarian dan watcher VS Code tidak berubah — yang berubah hanya
  indeks simbol Intelephense.

### 46.4 Langkah di mesin pengguna

1. `git pull --ff-only origin arena/abd2ecb2-simalun-final`
2. `Ctrl+Shift+P` → **Developer: Reload Window**.
3. `Ctrl+Shift+P` → **Intelephense: Index workspace**, lalu tunggu status bar
   ("Indexing …") selesai. Indeks pertama atas `vendor/` memang lebih lama;
   sesudahnya tersimpan di cache.
4. Buka lagi `tests/Feature/UiAccessibilityTest.php`. Ke-116 masalah itu hilang.
5. Bila masih muncul, pastikan dependensi benar-benar terpasang
   (`Test-Path vendor\autoload.php`; kalau `False` → `composer install`).
   `vendor/` yang kosong menghasilkan gejala yang sama persis.

Catatan: setelah vendor terindeks, sisa masalah yang tampil — bila ada — adalah
temuan sungguhan, bukan lagi derau namespace palsu seperti di atas.

## 47. Mengisi katalog dari folder foto — importer, seeder, dan dua jalur masuk

### 47.1 Permintaan

Pengguna ingin katalog diisi sesuai foto miliknya. Pemeriksaan workspace
menunjukkan **tidak ada satu pun foto produk** di sini: 167 berkas di folder
unggahan percakapan semuanya tangkapan layar aplikasi, ditambah logo dan tiga
ilustrasi laundry lama (`public/images/slide1-3.png`) yang jelas bukan papan
Bunga. Karena itu dibangun dulu jalan masuknya — bukan data karangan.

### 47.2 Yang dibangun

| Berkas | Peran |
| --- | --- |
| `app/Support/CatalogImport.php` | bagian murni: pindai folder, tafsir CSV, nama dari berkas, varian, harga, satuan, perkecil foto (GD). Tanpa basis data/Storage sehingga bisa diuji tanpa MySQL. |
| `app/Support/CatalogImporter.php` | mesin impor: rencana + validasi, lalu tulis kategori/produk/varian/galeri dalam transaksi; idempoten. |
| `app/Console/Commands/ImportCatalog.php` | `php artisan simalun:import-catalog <folder> [--template] [--dry-run] [--replace] …` |
| `database/seeders/CatalogSeeder.php` | data contoh dari `database/seeders/foto/`; folder kosong = dilewati dengan pesan. |
| `docs/IMPOR-KATALOG.md` | panduan dua jalur (push ke branch vs impor lokal), format CSV, pemecahan masalah. |

### 47.3 Aturan yang dipegang

1. **Harga tidak dikarang.** Baris tanpa harga ditolak dengan nomor barisnya;
   `--harga=` hanya mengisi baris yang memang belum punya harga.
2. **Idempoten.** Produk dicari berdasarkan (kategori, nama); path tujuan foto
   diturunkan dari nama produk + nama berkas. Impor ulang tidak menggandakan
   apa pun.
3. **Stok tidak diturunkan diam-diam** bila masih ada pesanan yang menahan
   tanggal — sama seperti aturan panel admin.
4. **Foto dikelola aplikasi**, bukan ditautkan ke folder luar: dikecilkan ke
   1600 px (JPEG 82) lalu disimpan di `catalog/photos/` pada disk `public`.
5. **Foto produksi tidak wajib masuk Git.** Jalur B menjalankan importer di
   mesin pengguna; hanya jalur A (foto contoh) yang di-commit.

### 47.4 Bukti

- `php -l` bersih untuk keenam berkas baru.
- Uji murni via php-wasm — **31 lolos / 0 gagal**: tebakan nama berkas,
  kategori dari subfolder, CSV ber-header maupun tanpa header, pemisah `;`,
  harga `Rp 1.250.000` → `1250000`, varian `Merah:#c0392b;Biru:#1f6feb=foto.jpg`,
  template CSV, dan pengecilan foto 2400 px → 1600 px JPEG.
- Harness PHP `ALL` — **4553 lolos / 9 gagal (lingkungan) / 7 dilewati**; angka
  9 dan 7 sama seperti §43/§45, sedangkan asersi bertambah 36 dari tes baru.
- `tools/lint-blade.php` — 90 view, 0 galat sintaks.
- Tes DB `CatalogImportTest` (7 kasus: produk/foto/varian, impor ulang tanpa
  duplikat, dry-run tanpa tulisan, harga kosong ditolak, foto hilang dilaporkan,
  mode tanpa manifest, `--replace`) menunggu dijalankan di mesin pengguna karena
  sandbox tanpa MySQL.

### 47.5 Koreksi tes yang menyertai

- `EditorSetupTest` dulu justru **mewajibkan** `**/vendor/**` dikecualikan dari
  Intelephense. Itu sumber 116 "Problems" palsu (§46), jadi asersinya dibalik:
  vendor harus terindeks, tetapi tetap dikecualikan dari `files.watcherExclude`.
- Teks perintah memakai sapaan "kamu", sesuai aturan `ViewCopyTest`.

## 48. Katalog Berkah Kreatif terisi dari 52 foto — 14 produk, 46 varian warna

### 48.1 Masukan

Pengguna mengunggah 52 foto ke `database/seeders/foto/`
(7 subfolder, 5,6 MB, semuanya 175×298 px) dan meminta katalog diisi *sesuai
warna, kategori, stok acak*. Keputusan yang ia ambil: satu produk per desain
dengan **varian warna**, stok **acak 1–5 per warna**, dan **kedua satuan harga
dipakai** (per hari dan per acara).

### 48.2 Hasil

| Kategori | Produk | Varian | Harga | Satuan |
| --- | --- | --- | --- | --- |
| Convex | 3 | — | 150.000 | per acara |
| Flowerboard | 3 | — | 100.000 | per acara |
| Jumbo | Jumbo Standing Vertikal | 7 | 135.000 | per hari |
| Jumbo | Jumbo Tripod Horizontal | 11 | 135.000 | per hari |
| Akrilik | Akrilik Gantung | 10 | 135.000 | per acara |
| Flowerbox | Flowerbox Gelombang | 6 | 100.000 | per acara |
| Gelombang | Gelombang Pita | 6 | 100.000 | per acara |
| Mirror | Standing Jumbo / Kubah / Petak | 2 / 2 / 2 | 150.000 / 100.000 / 100.000 | per hari / per acara |

- 14 produk, 46 varian warna, **52 foto terpakai tepat satu kali**.
- Harga dibaca dari badge pada nama berkas (`150K` → 150000, dst.), bukan
  dikarang.
- Stok acak 1–5 per warna dengan benih tetap (`20261122`) supaya hasilnya dapat
  diulang; **stok produk = jumlah stok warnanya** (total 174 unit).
- Convex & Flowerboard dibiarkan tanpa varian karena ketiga fotonya memang beda
  bentuk rangka, bukan beda warna.
- Nama warna diambil dari nama berkas (`Pink Fanta`, `Hologram Biru`,
  `Tumbelina`, …), kode warna swatch dipilih mendekati foto.

### 48.3 Yang ditambahkan ke importer

Kolom manifest baru **`stok_varian`** (`2|4`, sejajar dengan urutan varian):

- `CatalogImport::KOLOM` bertambah satu kolom; template CSV ikut menuliskannya.
- `CatalogImporter` membagi stok per warna; setelah varian ditulis, stok produk
  dijumlahkan ulang dari stok warna sehingga angka di kartu katalog sama dengan
  yang bisa disewa.
- Tanpa kolom ini perilaku lama tetap: semua warna mewarisi stok produk.

### 48.4 Bukti

- Validasi manifest lewat php-wasm: 14 baris, 52 foto dipakai persis sekali,
  46 varian, semua path ada, semua warna berformat `#rrggbb`, jumlah
  `stok_varian` selalu sama dengan jumlah varian, stok 1–5, harga cocok dengan
  badge nama berkas, tidak ada nama ganda per kategori — **SEMUA LOLOS**.
- `php -l` bersih untuk importer, perintah, seeder, dan kedua berkas tes.
- Harness PHP `ALL` dan `lint-blade` dijalankan ulang setelah perubahan (lihat
  angka di bagian akhir).

### 48.5 Catatan foto

Foto asli 175×298 px, dan badge harga sudah tercetak di dalam gambar. Keduanya
tidak diubah diam-diam: ukuran asli dipertahankan (importer tidak memperbesar),
sehingga saat pengguna punya berkas resolusi lebih tinggi cukup menaruhnya
dengan nama berkas sama lalu menjalankan `--replace`.

### 48.6 Bug pertama yang ditemukan saat impor sungguhan

Percobaan pertama di mesin pengguna berhenti dengan:

```
Impor katalog gagal: baris 8: tidak ada berkas foto. … baris 15: tidak ada berkas foto.
```

Penyebabnya bukan datanya, melainkan validator: baris yang **seluruh fotonya
terikat warna** memang mengosongkan kolom `berkas` (foto ada di kolom `varian`),
tetapi `rencana()` hanya memeriksa `$row['berkas']`. Delapan baris bervarian
(Jumbo×2, Akrilik, Flowerbox, Gelombang, Mirror×3) ditolak sebelum satu baris pun
ditulis — jadi basis data tetap bersih, tidak ada data separuh jadi.

Perbaikan: sebuah baris dianggap punya foto bila kolom `berkas` **atau** salah
satu variannya menunjuk berkas. Sekalian, foto warna yang hilang kini dilaporkan
di tahap validasi (menyebut nama warnanya) alih-alih hanya menjadi peringatan
saat penulisan.

Bukti: `rencana()` dijalankan langsung atas manifest nyata lewat php-wasm →
**14 baris, 0 galat, 52 foto, 46 varian**; dua tes regresi ditambahkan
(`test_baris_dengan_foto_hanya_di_varian_tetap_diterima`,
`test_foto_warna_yang_hilang_dilaporkan_dengan_nama_warnanya`).

## 49. "Kenapa customer bisa akses role admin?" — ternyata bukan pelanggan, melainkan sesi admin

Laporan awal: sebuah tangkapan layar menampilkan navigasi toko dengan tautan
**Kelola katalog**, **Pesanan sewa**, dan **Buku kas**, lalu disimpulkan pelanggan
bisa masuk area admin.

### 49.1 Yang diperiksa

| Lapisan | Berkas | Hasil |
|---|---|---|
| Rute | `routes/web.php` | Seluruh `/admin/*` di dalam `Route::middleware('role:admin')->prefix('admin')`; rute pelanggan di dalam `role:customer` |
| Alias middleware | `bootstrap/app.php` | `role` → `App\Http\Middleware\RoleMiddleware`, plus `SanitizeInput`, `SecurityHeaders`, `EnsureActiveAccount` pada grup `web` |
| Model | `app/Models/User.php` | `role`, `is_active`, `email_verified_at` **tidak** ada di `$fillable` |
| Registrasi | `Auth\RegisterController` | `$user->role = 'customer'` ditulis eksplisit, bukan dari request |
| Profil | `ProfileController::update` | Hanya memvalidasi `name`, `email`, `phone`, `avatar` |
| Kepemilikan data | receipt, bukti bayar, gambar desain, gambar referensi, alamat, aksi pesanan | Semua memakai `abort_unless`/`abort_if` atas `customer_id` |
| Saran pencarian | `SearchSuggestionController` | Scope `admin` mengembalikan daftar kosong untuk non-admin |
| Akun demo | `database/seeders/UserSeeder.php` | Dibuat hanya di `local`/`testing`; produksi lewat `php artisan user:create` |

Tidak ada satu pun kebocoran di tingkat rute. Sumber tautan yang terlihat di
tangkapan layar adalah `resources/views/catalog/layout.blade.php`, header
etalase, yang mencetak tiga tautan itu **hanya** di dalam
`@if(auth()->user()->role === 'admin')`. Artinya tangkapan layar itu dibuat dari
sesi **admin** (`admin@test.com`), bukan sesi pelanggan — dua akun demo memakai
sandi yang sama, jadi mudah tertukar.

### 49.2 Yang diperbaiki

1. **`RoleMiddleware`:** peran yang salah tetap **dialihkan** ke dasbornya
   sendiri (bukan 403) supaya tautan lama atau tautan dari pesan WhatsApp tidak
   menampilkan halaman galat — tetapi sekarang disertai pesan
   *"Halaman itu khusus admin. Kamu sedang masuk sebagai pelanggan."*, dan
   `$next` tetap tidak dipanggil sehingga controller admin tidak pernah
   tersentuh, termasuk untuk POST/PUT/DELETE. Permintaan JSON/API menjawab
   **403**, karena klien API tidak bisa "dibelokkan" tanpa terlihat berhasil.
   Beberapa peran sekaligus juga didukung (`role:admin,customer`).
2. **Penanda "Mode admin"** di header etalase, dengan `title` berisi email akun
   yang sedang masuk. Siapa pun yang melihat tautan admin jadi tahu ia sedang
   memakai akun admin.
3. **`php artisan access:audit`** — memeriksa seluruh rute: area admin wajib
   `role:admin`, area pelanggan wajib `role:customer`, keduanya wajib `auth`.
   Keluar dengan kode 1 bila ada rute yang lolos.

### 49.3 Bukti

- `tests/Feature/AdminRouteIsolationTest.php` (tanpa basis data): nama rute
  `admin.*`, controller khusus admin, dan `withoutMiddleware` tidak boleh
  muncul di luar grup `role:admin`.
- `tests/Feature/AccessControlTest.php` (dengan basis data): tamu → login,
  pelanggan → dialihkan dari enam halaman admin, pelanggan yang menulis ke area
  admin tidak mengubah data sama sekali, admin → dialihkan dari area pelanggan,
  `role` tidak bisa dinaikkan lewat profil maupun pendaftaran, etalase tidak
  memuat tautan admin untuk tamu dan pelanggan, dan ringkasan pesanan orang lain
  → 403.

### 49.4 Untuk memeriksa di mesin sendiri

```powershell
php artisan access:audit
```

Keluaran yang diharapkan berakhir dengan baris `Aman: setiap rute admin memakai
role:admin, …` dan kode keluar 0. Bila ingin memastikan pembatasan dari sisi
pengguna: masuk sebagai `customer@test.com`, lalu buka `/admin/katalog` —
halaman akan dialihkan ke `/customer/dashboard`.

## 50. Kartu katalog yang tingginya tidak rata

Setelah katalog terisi 14 produk, tiga kartu terlihat jauh lebih panjang:
Mirror Standing Jumbo (2 warna), Flowerbox Gelombang (6), dan Gelombang Pita (6)
berdampingan dengan Jumbo Tripod (11 warna) dan Akrilik Gantung (10).

Penyebabnya dua hal yang saling menumpuk:

1. **Swatch membawa nama warna.** Sebelas tombol bertuliskan "Merah Marun",
   "Dusty Rose", "Champagne", … membungkus menjadi tiga-empat baris; kartu dua
   warna hanya satu baris.
2. **Isi kartu bukan flex.** `margin-top: auto` pada baris jumlah unit + Tambah
   sudah ditulis sejak awal, tetapi tanpa induk flex nilainya tidak berpengaruh.
   Karena kolom grid meregang ke kartu tertinggi, tombol Tambah kartu pendek
   menggantung di tengah dengan ruang kosong di bawahnya.

Perbaikan (CSS + satu kelas di partial):

- `.bk-product-card` dan `.body` menjadi kolom flex dengan `.body { flex: 1 }`,
  sehingga baris jumlah unit + tombol Tambah selalu menempel di dasar kartu dan
  tinggi kartu dalam satu baris grid terlihat sejajar.
- Bila jumlah warna lebih dari enam, partial menambahkan kelas
  `bk-variants--many`. Di dalam kartu, kelas itu menyembunyikan **nama** warna
  secara visual (bukan dari DOM), sehingga sebelas warna cukup dua baris
  bulatan. Nama tetap terbaca oleh pembaca layar, atribut `title`, dan baris
  "Warna: …" di bawah tombol — dan halaman detail tidak terpengaruh karena
  selektornya dibatasi ke `.bk-product-card`.

Bukti: `tests/Feature/CatalogCardLayoutTest.php` (4 asersi, jalan tanpa basis
data) mengunci aturan flex, cakupan selektor, syarat `> 6` warna, dan keberadaan
nama warna di DOM. `tools/lint-blade.php`: 90 view, 0 galat sintaks.

## 51. "Masih dalam pengujian" tercetak untuk semua orang

Sambil memeriksa alur pesanan, ketahuan satu kelas kebocoran teks: kalimat mode
uji dicetak **tanpa syarat** di enam tempat, termasuk dua halaman yang dibuka
pelanggan sungguhan.

| Berkas | Kalimat sebelumnya |
|---|---|
| `rental/unit.blade.php` | "Jangan kirim pembayaran nyata selama pengujian" |
| `rental/checkout.blade.php` | "**Masih dalam pengujian.** Jangan kirim pembayaran nyata." + sisipan "masih dalam pengujian" di kalimat persetujuan ketentuan |
| `roles/customer/dashboard.blade.php` | "Sistem masih dalam pengujian dan belum untuk transaksi nyata." |
| `roles/customer/help.blade.php` | "**Masih dalam pengujian.** Jangan melakukan transaksi atau pembayaran nyata." |
| `roles/admin/dashboard.blade.php` | panel "Mode pengujian" |
| `roles/admin/help.blade.php` | panel "Mode pengujian" |
| `layouts/component/admin/_sidebar.blade.php` | kartu "Mode uji coba" |

Akibatnya, pelanggan yang benar-benar ingin menyewa membaca kalimat yang
membatalkan niatnya — dan persetujuan ketentuan berubah makna karena memuat
"belum merupakan reservasi".

Perbaikan: satu kunci konfigurasi `app.pilot_mode`
(`config/app.php`) yang menyala otomatis di `local`/`testing` dan bisa
dimatikan di produksi lewat `PILOT_MODE=false`. Ketujuh tempat sekarang
mengikuti kunci itu. Kartu sidebar admin tetap menampilkan tombol panduan dan
pratinjau katalog di kedua keadaan; hanya label mode ujinya yang berganti
menjadi "Jejak audit · Semua tindakan admin tercatat".

Bukti: `tests/Feature/DevCopyLeakageTest.php` memindai **seluruh** view, membuang
komentar Blade lebih dulu, lalu menolak kalimat uji yang tidak berada setelah
`config('app.pilot_mode')`. Tes inilah yang menemukan empat kebocoran tambahan
yang tidak saya sadari saat memperbaiki yang pertama.

### 51.1 Gesekan alur pesanan yang masih tersisa (belum dikerjakan)

Diperiksa dari kode, bukan dari tangkapan layar. Sisi **admin** sudah jelas:
enam antrean berurutan di dasbor (`AdminQueues`), dan tiap unit punya satu panel
"Langkah berikutnya" berisi satu tombol utama + alasan bila tombol itu belum
bisa dipakai + jangkar ke bagian yang menghalangi (`admin-next-step.blade.php`).

Sisi **pelanggan** masih menyisakan tiga titik:

1. **"Langkah berikutnya" bisa berisi empat hal sekaligus** di halaman unit
   (ongkos → desain → pembayaran → progres, semuanya dalam satu blok `@else`),
   tanpa urutan atau penanda mana yang harus lebih dulu.
2. **Chip "Menunggu tindakanmu" tidak memuat keadaan "belum bayar".**
   `CustomerActions::CHIPS` hanya mengenal bukti ditolak, ongkos, dan desain;
   padahal mengirim bukti bayar adalah tindakan pelanggan yang paling sering.
   Unit yang belum dibayar karena itu tidak memunculkan penanda apa pun di
   daftar pesanan.
3. **Rating dan "Suka publik" berada di atas daftar unit** pada halaman detail
   pesanan, sehingga pesanan baru dibuka dengan dua kartu yang belum berlaku
   sebelum sampai ke bagian "Rincian dan tindakan tiap papan".

Ketiganya tercatat sebagai pekerjaan berikutnya, bukan perubahan di putaran ini.

## 52. "Admin tidak tahu sudah sampai langkah apa" dan "kenapa suka harus pindah halaman?"

Dua keluhan pemilik usaha setelah memakai panel admin dan tautan apresiasi.

### 52.1 Panel admin: jejak tahap + aksi di tempat

Sebelumnya kartu unit hanya memuat chip **"Tahap 1/5"** tanpa nama tahap, dan
urutan lengkapnya tersembunyi di lipatan *"Riwayat dan perkembangan"* di dasar
kartu. Tombol "Mulai pengerjaan" juga terhalang oleh pratinjau desain yang belum
ada, sehingga admin harus menggulir ke lipatan *"Pratinjau desain"*, mengunggah,
lalu menggulir balik ke atas.

Perubahan:

1. **`rental/_unit_trail.blade.php`** — lima tahap tampil sekaligus di bawah
   judul unit: tahap lewat diberi centang, tahap sekarang diwarnai wine, sisanya
   abu-abu (`aria-current="step"` untuk pembaca layar). Semua dari data, tanpa
   JavaScript.
2. **`rental/_design_upload.blade.php`** — form unggah pratinjau dijadikan
   partial dan dipakai dua tempat: di dalam panel "Langkah berikutnya" (saat
   itulah penghalangnya) dan di lipatan Pratinjau desain (untuk versi
   berikutnya). `$designPrefix` menjaga id kolom tetap unik karena kedua salinan
   bisa tampil di halaman yang sama.

Yang **tidak** diambil: menggabungkan semua unit dalam satu formulir raksasa.
Alasannya teknis sekaligus praktis — satu formulir berarti satu validasi untuk
semua unit, sehingga satu kolom salah menghapus isian unit lain, dan aksi yang
berbeda (konfirmasi, unggah desain, verifikasi bukti) punya izin serta berkas
berbeda. Tujuan "tidak perlu menggulir" dicapai dengan menaruh aksinya di
tempat penghalangnya, bukan dengan menyatukan formulir.

### 52.2 Tautan apresiasi: tamu boleh menekan suka

Halaman `/apresiasi/{token}` dulu hanya menampilkan tombol "Beri suka" untuk
pelanggan yang **sudah masuk**; tamu melihat tombol "Masuk" dan diminta menyimpan
tautannya sendiri. Padahal tautan ini dibagikan lewat WhatsApp kepada orang yang
justru belum tentu punya akun.

Perubahan:

- Tabel baru **`rental_order_guest_likes`** (satu baris per peramban, kunci unik
  `rental_order_id + visitor_key`) — tabel terpisah, bukan membuat `user_id`
  menjadi nullable, karena mengubah kolom berkunci asing berisiko di MySQL
  produksi.
- **`App\Support\OrderAppreciation`** menjadi satu-satunya penghitung suka:
  akun (`rental_order_likes`) + tamu (`rental_order_guest_likes`). Halaman
  pesanan pelanggan memakainya juga, jadi angkanya tidak bisa berbeda.
- Cookie `bk_visitor` (32 heksa, `httpOnly`, `SameSite=Lax`, satu tahun) dibuat
  server saat pertama dibutuhkan; nilai yang tidak cocok pola diabaikan.
- Rute `POST /apresiasi/{token}/suka` **keluar** dari `role:customer` dan
  memakai `throttle:20,1`.

Bukti: `tests/Feature/AppreciationAndAdminFlowTest.php` (8 kasus, tanpa basis
data) dan `tests/Feature/PublicAppreciationTest.php` (5 kasus, dengan basis
data).

## 53. "Panel admin terasa 24 fps" dan stepper pelanggan yang terpotong

### 53.1 Penyebab gulir tersendat

Bukan JavaScript. Yang mahal adalah **efek kaca yang dipasang di area yang
selalu terlihat**:

| Bagian | Sebelum | Biaya |
|---|---|---|
| `.adm-sidebar` | `backdrop-filter: blur(18px) saturate(150%)` | peramban membaca ulang latar di belakang panel tetap setiap bingkai |
| `.adm-sidebar__head` (sticky) | `blur(18px)` | dihitung ulang setiap kali menu digulir |
| `.adm-topbar` (sticky) | `blur(14px)` | konten di bawahnya bergulir → blur dihitung ulang tiap bingkai |
| `.adm-sidebar::before` | `filter: blur(18px)` + animasi 18 detik tanpa henti | permukaan blur besar dibuat ulang terus-menerus |
| `.adm-nav a[aria-current]`, `.adm-side-card`, `.adm-user`, nav bawah | `blur(10–16px)` | empat lapisan kaca tambahan yang menumpuk |
| `[data-adm-reveal]` | `will-change: opacity, transform` di **semua** kartu | puluhan lapisan komposit yang harus dijaga |

Perbaikan: kaca diganti gradien opak pada semua permukaan yang selalu terlihat
(rupa tetap sama), `filter: blur()` pada aura dihapus (gradien radialnya sudah
lembut), dan `will-change` dicabut dari elemen reveal. `backdrop-filter` kini
hanya tersisa pada lapisan modal (`blur 2–3 px`) yang muncul sebentar.

Dijaga `AdminSidebarGlassTest::test_permukaan_yang_selalu_terlihat_tidak_memakai_kaca`
dan `test_reveal_tidak_memaksa_lapisan_komposit_per_elemen`; tes kontras
diperbarui karena latar bilah sisi sekarang opak (#7e0a2b → #300211).

### 53.2 Stepper pelanggan: kata terpotong di ponsel

`.bk-progress__label` memakai `overflow-wrap: anywhere`, sehingga pada lima kolom
selebar ±80 px kata dipatahkan di tengah: "Menungg-u / pengerjaa-n",
"Siap / diserahkan" hingga "Sudah dikembalika-n". Sekarang:

- `overflow-wrap: break-word` + `hyphens: none` — kata hanya dipotong bila
  benar-benar tidak muat;
- di layar ≤ 520 px lima label disembunyikan, diganti satu baris
  **"Tahap 2 dari 5 · Dalam pengerjaan"** (`.bk-progress__now`) yang dirender
  dari data yang sama, diikuti kalimat arahan yang sudah ada.

## 54. Pengingat mode uji yang lolos dari penjaga (22 Nov 2026)

Saat meninjau laman admin, ditemukan tiga tempat yang masih mencetak pengingat
mode uji tanpa `@if(config('app.pilot_mode'))`: catatan di atas antrean
`rental/admin.blade.php`, lencana di `roles/admin/profile.blade.php`, dan footer
`layouts/guest.blade.php`. Ketiganya kini dijaga.

Penyebab lolosnya: `DevCopyLeakageTest::TERLARANG` hanya berisi dua frasa
(`jangan kirim pembayaran nyata`, `masih dalam pengujian`), sedangkan ketiga teks
memakai kata lain. Daftar itu ditambah `mode pengujian`,
`belum untuk transaksi nyata`, dan `mode uji coba`, sehingga kalimat apa pun
yang menyebut mode uji wajib berada di bawah penjaga yang sama.

`php tools/lint-blade.php`: 92 view, 0 galat. `DevCopyLeakageTest`: 10 pernyataan lolos.

## 55. Antrean kerja admin: judul, jalan kembali, urutan mengikuti pekerjaan (22 Nov 2026)

Keluhan: pil antrean tidak punya judul/penjelasan, dan pekerjaan berikutnya
harus dicari dengan menggulir atau menggeser bilah.

Perubahan:

| Sebelum | Sesudah |
| --- | --- |
| Label `ANTREAN KERJA` 10 px bergaya eyebrow + `sesuai alur` | `<h2>` 15 px tebal + penanda "sesuai alur" + satu kalimat penjelas arti angka |
| Tidak ada pil untuk kembali ke daftar penuh | Pil **Semua pesanan** paling kiri, aktif saat tanpa penyaring status |
| Enam pil urut alur, pil nol ikut menempati layar | Pil berisi pekerjaan lebih dulu (tetap urut alur), pil nol dipindah ke belakang setelah pemisah "Kosong saat ini" |
| Tidak ada penanda langkah berikutnya | Pil berisi pertama diberi cincin wine + teks "mulai di sini" |
| Baris pil ikut tergulir | ≥ 900 px: `position: sticky`, `top: calc(var(--adm-topbar) + 8px)`, latar padat `--adm-cream` |

Biaya render: `position: sticky` tanpa `backdrop-filter`, tanpa `filter`, tanpa
`will-change`; latar opak. Aturan yang sama seperti §53.

Tes baru `tests/Feature/AdminQueueHeaderTest.php`: 4 tes / 23 pernyataan.
Suite penuh lewat harness: **4741 lolos, 9 gagal (keterbatasan harness +
`TaglineSourceTest`), 7 dilewati**. `tools/lint-blade.php`: 92 view, 0 galat.

## 56. Denyut penjadwal, verifikasi berkelompok, satu definisi angka (22 Nov 2026)

Tiga butir dari §8.8 `docs/ALUR-PESANAN-USULAN.md` dikerjakan sekaligus.

### 56.1 Denyut penjadwal

| Berkas | Isi |
| --- | --- |
| `app/Support/ScheduleHeartbeat.php` (baru) | Lima tugas: label, penjelasan, jadwal, toleransi (600 dtk / 1200 dtk / 93600 dtk), `record()`, `beat()`, `status()`, `ringkasan()`, `stateFor()`, `ageLabel()` |
| `routes/console.php` | Empat perintah dibungkus `ScheduleHeartbeat::record('<nama>', …)` |
| `app/Console/Commands/PruneNotifications.php` | Idem untuk `rental:prune-notifications` |
| `DashboardController` | `ScheduleHeartbeat::status()` + `ringkasan()` → `$denyutStatus`, `$denyut` |
| `roles/admin/dashboard.blade.php` | Kartu **Tugas otomatis** + pita peringatan (judul menyesuaikan sebab: belum tercatat / gagal / berhenti) |
| `roles/admin/help.blade.php` | Bagian `#penjadwal`: `schedule:work`, Task Scheduler Windows, `schedule:list`, tabel lima tugas dari sumber yang sama |
| `berkah-dashboard.css` | `.dash-denyut*` dengan empat keadaan (`ok`/`late`/`never`/`error`), tanpa `backdrop-filter` |

Denyut ditulis **sesudah** pekerjaan selesai; bila galat, denyut ditulis lebih
dulu beserta pesannya, lalu galat diteruskan. Penyimpanan di cache (TTL 48 jam),
bukan tabel.

### 56.2 Verifikasi bukti bayar berkelompok

- Rute baru `admin.rental.payment.verify-many` (didaftarkan sebelum rute
  berparameter `{payment}`).
- `RentalPaymentController`: `verify()` dan `verifyMany()` sama-sama memakai
  `verifyOne()` — satu aturan, dua pintu. `verifyMany()` memverifikasi per bukti
  di transaksinya sendiri, menangkap `ValidationException`, dan mengumpulkan
  nama + alasan yang dilewati. Rincian juga dikirim sebagai
  `session('bulk_verifikasi')` supaya bertahan setelah toast hilang.
- `rental/_payment_bulk.blade.php` (baru): 12 bukti tertua, kotak centang,
  nominal, sisa tagihan, umur; baris yang nominalnya melebihi sisa tagihan
  `disabled` dengan alasan tertulis.
- `RentalOrderUnit::verifiedNetMap()`: `verifiedNet()` untuk banyak unit dalam
  dua kueri agregat; `verifiedNet()` kini mendelegasikan ke sana sehingga
  rumusnya tidak bercabang.
- `berkah-admin.js`: `pickLists` memilih kotak centang dari jenisnya (bukan
  `name="units[]"`) dan membaca satuan dari `data-adm-pick-noun`
  ("papan" / "bukti").
- `lang/id/validation.php`: `payments`, `payments.*`.

### 56.3 Satu definisi angka

- `AdminQueues`: `rules()`, `chipKeys()`, `query()`, `rule()` (id + jumlah dari
  hasil yang sama, dimemo), `counts()`, `summary()` (`tasks` dan `units` unik),
  `forget()`.
- `DashboardController` tidak lagi menulis kueri antrean; enam angka datang dari
  `AdminQueues::counts()`, `seller_cancelled` dari `rule()`, chip memakai
  `summary()`.
- Judul: "**9 tugas pada 7 unit**" (daftar pesanan) dan "**9 tugas · 7 unit**"
  (dasbor) — dua angka karena satu unit bisa masuk dua antrean.

### 56.4 Tes

Baru: `ScheduleHeartbeatTest` (8 tes / 80 pernyataan), `BulkPaymentVerifyTest`
(6 tes / 43 pernyataan), `AdminQueueNumbersTest` (5 tes / 47 pernyataan).
Diperbarui: `UnitStateTest` membaca urutan dari `AdminQueues::chipKeys()`.

Suite penuh: **4923 lolos, 9 gagal** (semuanya keterbatasan harness +
`TaglineSourceTest`), **7 dilewati**. `tools/lint-blade.php`: 93 view, 0 galat.

### 56.5 Cara memeriksa di mesin pemilik

```powershell
cd "D:\Berkah kreatif\berkah-preview"
git pull --ff-only origin arena/abd2ecb2-simalun-final
php artisan config:clear
```

1. **Dasbor** → kartu "Tugas otomatis" muncul di kolom kanan. Setelah
   `php artisan schedule:work` menyala ±1 menit, semuanya hijau dan pita
   peringatan hilang.
2. **Uji penjadwal mati**: `php artisan cache:clear`, muat ulang dasbor → pita
   merah "Penjadwal belum tercatat berjalan". Jalankan
   `php artisan rental:expire-confirmations` sekali → denyut tugas itu langsung
   hijau tanpa menunggu putaran penjadwal.
3. **Verifikasi berkelompok**: buat dua bukti bayar dari akun pelanggan, buka
   **Pesanan sewa** → centang keduanya → "Verifikasi pilihan". Kartu "Hasil
   verifikasi terakhir" menyebut jumlah berhasil dan alasan yang dilewati.
4. **Angka**: bandingkan chip dasbor dengan judul di daftar pesanan; keduanya
   harus menyebut jumlah tugas dan unit yang sama.

---

## 57. Satu jawaban untuk "sekarang siapa?" — `UnitJourney` (22 Nov 2026)

Lanjutan §54–§56, dan pelaksanaan `docs/ALUR-PESANAN-USULAN.md` butir 2, 3,
5, 6, serta §7.7.

### 57.1 Masalahnya: empat salinan satu jawaban

Pertanyaan "sekarang bola di tangan siapa?" dijawab di empat tempat berbeda:

| Tempat | Bentuk |
| --- | --- |
| `rental/unit.blade.php` | blok `notice` **2.914 karakter**: rantai `@if` yang bisa memuat empat ajakan sekaligus |
| `rental/index.blade.php` | tiga chip "Menunggu tindakanmu" dari `CustomerActions::fromCounts()` |
| `admin-next-step.blade.php` | panel langkah dengan tabel label sendiri (`$nextStepLabels`, `$nextStepHints`) |
| `RentalWhatsApp::state()` | kalimat status untuk pesan WhatsApp |

Keempatnya bisa berbeda tanpa ada yang sadar: pelanggan membaca "Menunggu
tindakanmu" untuk unit yang di panel admin tidak punya tugas, dan pesan WA bisa
bilang "sedang dikerjakan" untuk unit yang sebenarnya menunggu bukti bayar.

### 57.2 Yang dikerjakan

1. **`app/Support/UnitJourney.php`** — 14 aturan berurutan (13 dari usulan,
   dengan ongkos dipisah menjadi "belum ditawar" = admin dan "belum disetujui" =
   pelanggan). Aturan pertama yang cocok menang. Intinya murni
   (`fromFacts()`), jadi diuji tanpa basis data; pembungkusnya (`facts()`)
   memuat relasi lewat `loadMissing`.
2. **Kosakata**: `Menunggu kamu` / `Menunggu admin` / `Selesai` / `Dibatalkan`
   untuk pelanggan, dan `Menunggu pelanggan` / `Giliranmu` / `Selesai` untuk
   admin — lewat `vocabularyFor($actor, $audiens)`. Tahap rinci tetap ada, tetapi
   dicetak stepper ("Tahap N dari 5"), tidak diulang di blok journey.
3. **Halaman unit**: blok 2.914 karakter diganti `@include('rental._journey')`
   (≈1.900 karakter template, satu tombol utama + tautan sekunder). Unit batal
   yang masih boleh membayar terlambat tetap mendapat tombol "Pesan ulang".
4. **Daftar pesanan pelanggan**: satu chip per pesanan dari
   `CustomerActions::chip()` — "Menunggu kamu" hanya bila benar-benar ada satu
   hal yang bisa dikerjakan, "Menunggu admin" bila bola di admin. Warna chip
   mengikuti `data-tone` (kamu / admin / selesai / batal).
5. **Panel admin**: judul dan sebab dibaca dari `UnitJourney`; tabel label lokal
   dihapus, diganti `UnitJourney::PROGRESS_ACTIONS`. Penghalang tombol tetap
   dihitung dari aturan server (`RentalProgressController`), jadi admin tidak
   pernah menekan tombol yang pasti ditolak.
6. **`RentalWhatsApp::state()`** memakai `UnitJourney` (kata benda: keadaan, bukan
   perintah), sehingga isi pesan tidak lagi punya aturan sendiri.
7. **§7.7 diputuskan**: batal saat pengerjaan (DP menutup bahan), pembatalan oleh
   penjual mencatat pengembalian manual, papan lewat tanggal kembali diarahkan
   menghubungi pelanggan lebih dulu, dan panel konfirmasi menyebut sisa unit.
8. **DP minimal**: `DepositPolicy` — 30% dengan lantai Rp 10.000, atau lunas.
   Ditegakkan di `RentalPaymentController::store()` hanya untuk pembayaran
   pertama, dan disebut di form (teks + `min` pada input).
9. **Antrean "hari ini"**: `AdminQueues` aturan `today` + panel `adm-dayqueue` di
   puncak daftar pesanan (tombol cepat hanya untuk langkah yang boleh ditekan),
   filter `?status=today`, dan tautan dari kartu "Hari ini" di dasbor.
10. **Reveal**: jeda berhenti di delapan kartu (`if (index < 8)`), kartu
    kesembilan dan seterusnya memakai `data-adm-reveal-fast` (tanpa jeda).
11. **Kartu papan di halaman pesanan** juga memakai journey: rantai `@if` yang
    bisa memunculkan tiga kalimat sekaligus diganti satu baris
    "Langkah · siapa yang ditunggu · tenggat". Relasi yang dibaca journey
    dimuat sekali di `show()` (tanpa kueri per unit).
12. **Pembayaran pertama** masuk hitungan chip daftar lewat scope baru
    `RentalOrderUnit::awaitingFirstPayment()`; untuk sisa yang tidak bisa
    dibuktikan dari `withCount`, chip memakai kata netral **Sedang berjalan**
    alih-alih menebak "Menunggu admin".

### 57.3 Yang belum dikerjakan (jujur)

- **Urutan bagian di halaman unit** masih seperti dulu (usulan §3.3). Memindahkan
  blok di DOM memerlukan pemecahan halaman menjadi partial yang lebih besar; itu
  pekerjaan tersendiri dan belum diuji di mesin pemilik.
- **Judul notifikasi** belum membaca `UnitJourney`: `RentalNotifications` masih
  memakai kalimat sendiri. Tidak berbahaya (notifikasi hanya menyebut peristiwa),
  tetapi belum satu sumber.
- Daftar pesanan pelanggan tetap memakai `withCount` (lihat catatan di
  `docs/ALUR-PESANAN-USULAN.md` §2), karena memuat unit lengkap untuk 20 kartu
  akan menambah banyak kueri.

### 57.4 Tes

Baru: `UnitJourneyTest` — 27 tes / **189 pernyataan**, tanpa basis data:
14 aturan, kosakata dua audiens, rentang tahap 1–5, tidak ada keadaan tanpa
jawaban, DP minimal, dan pemeriksaan bahwa empat layar benar-benar membaca
`UnitJourney` (bukan salinan).

Diperbarui: `CustomerOrderActionsTest` (chip kini satu per pesanan + tes
`chip()`), `AdminFlowTest` (label tindakan pindah ke `PROGRESS_ACTIONS`),
`AdminQueueNumbersTest` dan `UnitStateTest` (delapan aturan antrean: enam tahap +
pembatalan penjual + hari ini).

Suite penuh: **5134 lolos, 9 gagal, 7 dilewati**. Sembilan kegagalan itu seluruhnya
keterbatasan harness (`Carbon`, `route()`, `Storage`, `Notification`, `artisan()`
tidak dimuat) ditambah `TaglineSourceTest`, yang gagal karena harness mengganti
`config()` dengan nilai bawaan kosong — bukan karena tagline hilang.
`tools/lint-blade.php`: **94 view, 0 galat sintaks**.

### 57.5 Cara memeriksa di mesin pemilik

```powershell
cd "D:\Berkah kreatif\berkah-preview"
git pull --ff-only origin arena/abd2ecb2-simalun-final
php artisan simalun:check-migrations   # harus "Basis data sudah sesuai dengan kode."
php artisan migrate                    # kalau perintah di atas menyebut migrasi tertinggal
php artisan config:clear
php artisan view:clear
php artisan schedule:work
```

`migrate` di sini hanya **menambah** tabel/kolom yang belum ada; data uji tidak
disentuh. Jangan pakai `migrate:fresh` kalau datanya mau dipertahankan.

### 57.6 Kalau satu halaman 500 tepat setelah `git pull`

Gejala: `SQLSTATE[42S02]: Base table or view not found: … Table
'…rental_order_guest_likes' doesn't exist`, halaman pesanan pelanggan gagal
padahal isinya sehat. Penyebabnya bukan kode halaman itu, melainkan **basis data
tertinggal satu migrasi**: kode ditarik, `php artisan migrate` belum dijalankan.

Dua perbaikan, keduanya sudah ada:

1. **Perbaikan sebenarnya**: `php artisan migrate`. Migrasi
   `2026_11_23_090000_create_rental_order_guest_likes_table` hanya membuat satu
   tabel baru untuk suka dari pengunjung tanpa akun.
2. **Pagar di kode**: `OrderAppreciation` memeriksa `Schema::hasTable()` sekali
   per proses. Bila tabelnya belum ada, suka tamu diabaikan (angka suka akun
   tetap benar), halaman tetap terbuka, dan `storage/logs/laravel.log` mencatat
   satu peringatan berisi perintah perbaikannya. Pola ini sama dengan
   `LegacyOrderReferences::hasLegacyColumn()` yang sudah dipakai sejak putaran 41.

Untuk memeriksa seluruh basis data sekaligus: `php artisan simalun:check-migrations`
(mengembalikan kode keluar 1 bila ada migrasi atau tabel yang tertinggal).

1. **Halaman unit pelanggan** → blok paling atas hanya memuat satu pil
   ("Menunggu kamu" atau "Menunggu admin"), satu kalimat kerja, satu tombol.
   Stepper di atasnya tetap menyebut "Tahap N dari 5".
2. **Daftar pesanan pelanggan** → tiap kartu punya satu chip. Pesanan yang
   menunggu admin berwarna netral dan berkata "Menunggu admin" — tidak ada
   tombol yang tidak ada.
3. **Daftar pesanan admin** → panel **Hari ini** di puncak (bila ada pekerjaan
   bertanggal). Tombol cepat hanya muncul untuk unit yang boleh ditandai.
   Coba `?status=today`.
4. **Panel konfirmasi** → buka satu pesanan berstatus menunggu; panelnya
   menyebut "Sisa unit untuk … termasuk unit ini".
5. **DP minimal** → buka unit yang belum dibayar, isi nominal Rp 1.000 → ditolak
   dengan pesan "Pembayaran pertama minimal Rp …".
6. **Batal saat dikerjakan** → unit `progress = production` kini punya bagian
   "Batalkan unit ini" dengan peringatan bahwa DP menutup bahan.
7. **Animasi** → gulir daftar 20 pesanan; kartu kesembilan dan seterusnya muncul
   tanpa jeda tambahan.

### 57.7 Ubah jadwal tanpa membatalkan pesanan + pembaruan tanpa muat ulang (putaran 57)

Dua hal dikerjakan bersamaan karena keduanya menjawab keluhan yang sama:
**pelanggan dan admin tidak boleh menebak keadaan terbaru.**

#### A. Ubah jadwal (§7.3)

Sebelumnya, acara yang bergeser hanya bisa diselesaikan dengan membatalkan unit
(DP hangus) lalu memesan ulang — mahal, dan nomor pesanan berubah.

Sekarang:

| Hal | Perilaku |
|---|---|
| Siapa boleh mengajukan | Pelanggan pemilik pesanan, untuk unit `confirmed` dengan progres `waiting`/`production` (belum diserahkan) |
| Yang dibuat | Satu baris `rental_unit_schedule_requests` berstatus `pending` |
| Tanggal unit | **Tidak berubah** sampai admin menyetujui |
| Nomor pesanan & DP | Tidak disentuh sama sekali |
| Ketersediaan | Diperiksa **dua kali**: saat diajukan (`availableForUnit()`), dan lagi saat disetujui — stok bisa habis di antaranya |
| Pengajuan ganda | Ditolak selama masih ada satu yang `pending` |
| Tanggal sama | Ditolak dengan pesan di kolom tanggal mulai |
| Acara di luar rentang | Ditolak di kolom tanggal acara |
| Penolakan | Wajib beralasan (`note`), tanggal tidak berubah |
| Persetujuan | Hanya tiga kolom tanggal unit yang berubah + catatan riwayat "Jadwal diubah dari … menjadi …" |
| Menarik pengajuan | Pelanggan boleh menarik sendiri selama masih `pending` (salah ketik tidak mengunci) |

Tabel baru: `rental_unit_schedule_requests` (migrasi
`2026_12_03_200000_…`), dengan indeks `['rental_order_unit_id', 'status']` —
indeks itu yang membuat pertanyaan "ada pengajuan menunggu?" murah sekaligus
menegaskan bentuk datanya.

**Kalau migrasinya belum jalan**, fitur ini tidak menjatuhkan halaman lain.
`RentalUnitScheduleRequest::tersedia()` memeriksa `Schema::hasTable()` sekali
per proses; selama tabelnya belum ada: bagian ubah jadwal tidak tampil, panel
keputusan admin tidak muncul, antrean "Ubah jadwal" berangka 0, dan
`UnitJourney` melewati relasi itu. Pola yang sama dipakai
`OrderAppreciation::hasGuestTable()` sejak putaran 56.

Di layar:

- **Halaman unit pelanggan** → bagian **Ubah jadwal** (`#jadwal-{id}`) memuat
  jadwal yang sedang berlaku, formulir tiga tanggal + alasan, dan — selama
  menunggu — kalimat "jadwal lama tetap dipakai" beserta tombol menarik
  pengajuan. Tautan bagian di atas halaman ikut menyebutnya.
- **Panel admin** → blok keputusan di puncak kartu unit: tanggal yang diajukan,
  alasan pelanggan, tombol **Setujui** (catatan opsional) dan **Tolak** (alasan
  wajib).
- **`UnitJourney`** → aturan baru bernomor 3, **sebelum** ongkos: tanggal
  menentukan ongkos dan jadwal kerja, jadi keputusan jadwal didahulukan.
- **Antrean admin** → `schedule` ("Ubah jadwal") ikut dipantau di dasbor dan
  bisa disaring lewat daftar pesanan, tetapi **bukan** pil alur: keputusan ini
  menyela alur, bukan satu tahap di dalamnya.

#### B. Bagian yang sedang berlaku: naik dan terbuka (§3.3)

Halaman unit punya tujuh lipatan (`<details>`). Sebelumnya semuanya tertutup,
sehingga pelanggan yang datang untuk satu hal — misalnya membayar — harus
menebak lipatan mana yang berisi hal itu.

Sekarang satu bagian **terbuka** dan **naik ke urutan pertama** pada navigasi
lompat di atas halaman. Bagian mana ditentukan oleh `UnitJourney`: langkah
berikutnya menunjuk bagiannya sendiri (`schedule_decide` → Ubah jadwal,
`transport_*` → Ongkos, `design_*` → Desain, `payment_*` → Pembayaran,
`hand_over`/`mark_return` → Perkembangan, `rating` → Rating, sisanya → Jadwal &
ucapan). Daftar navigasi disusun dari satu array yang sama, jadi navigasi dan
lipatan tidak mungkin berbeda pendapat.

Bagian **Batalkan unit** sengaja tidak pernah terbuka sendiri: itu tindakan
merusak, bukan langkah yang dianjurkan.

#### C. Judul/langkah notifikasi dari satu sumber

`RentalNotifications` tidak lagi membiarkan pemanggil menulis sendiri kalimat
"langkah berikutnya". Setelah pesan peristiwa tersusun, layanan menambahkan satu
kalimat penutup dari `UnitJourney` (untuk pelanggan: `customerLabel()`; untuk
admin: `label`). Judul tetap menyebut **peristiwa** — itu yang benar untuk
sebuah kabar — tetapi kalimat penutupnya tidak mungkin lagi menyuruh langkah
yang sudah selesai.

#### D. Pembaruan tanpa muat ulang halaman

**Mekanisme yang dipilih: penjajakan berkala (polling) 20 detik, bukan
SSE/WebSocket.** Hosting produksi hanya PHP biasa: tanpa proses pekerja tetap,
tanpa Redis, dan setiap koneksi menganggur akan diputus oleh server web.
Penjajakan JSON kecil tetap bekerja di sana, hemat, dan cukup cepat untuk
kebutuhan kabar pesanan.

Tiga bagian yang bergerak sendiri:

1. **Lonceng** (`GET /notifikasi/terkini`) — angka belum dibaca di navigasi
   pelanggan (header + busur) dan **topbar admin** (dulu tidak ada angkanya sama
   sekali), plus pita kabar (`toast`) berisi judul, isi, dan tautan. Daftar
   notifikasi juga menerima baris baru di puncak tanpa memuat ulang; barisnya
   memakai partial yang sama dengan baris server (`_realtime_item`), jadi tidak
   ada dua rupa untuk kabar yang sama.
2. **Halaman unit pelanggan** (`GET /sewa/unit/{unit}/ringkas`) — blok
   "langkah berikutnya" dan kalimat tanggal diganti bila sidik jari unit
   berubah.
3. **Detail pesanan admin** (`GET /admin/sewa/unit/{unit}/ringkas`) — stepper
   lima tahap dan panel tindakan dihitung ulang di server, lalu diganti.

Aturan yang dipegang supaya tidak terasa seperti halaman yang berkedip:

- **Tidak ada muat ulang paksa.** Yang diganti hanya potongan yang berubah,
  dengan animasi pudar 280 ms; `prefers-reduced-motion` mematikannya.
- **Isian yang sedang diketik tidak pernah hilang.** Bila panel tindakan
  difokus atau ada kolom yang sudah diisi, penggantian ditunda dan pengguna
  diberi tahu lewat pita kecil.
- **Hemat dan sopan.** Berhenti saat tab disembunyikan, menyapa lagi saat tab
  aktif/fokus/online, satu permintaan sekaligus per unit, dan berhenti saat
  formulir dikirim (dilanjutkan 8 detik kemudian).
- **Tidak menandai kabar sebagai dibaca.** Membaca daftar bukan tindakan;
  lonceng yang menghapus angkanya sendiri akan menyembunyikan kabar yang belum
  dibuka.

Batas yang jujur: yang bergerak sendiri adalah **lonceng, langkah berikutnya,
tanggal, stepper, dan panel tindakan admin**. Isi bagian lain (mis. daftar
pembayaran) masih diperbarui saat halaman dimuat ulang — tetapi setiap
perubahannya selalu disertai kabar di lonceng, jadi tidak ada perubahan yang
tanpa pemberitahuan.

#### E. Satu jebakan yang tertangkap setelah rilis: `@json` dan koma

`@json($array)` **bukan** pengganti `json_encode($array)` yang polos: Laravel
memecah isinya pada setiap koma (`compileJson` memisahkan argumen dan opsi
flag). Array yang ditulis langsung di dalamnya — apalagi multi-baris — karena
itu dikompilasi menjadi PHP tak seimbang, dan halaman gagal dengan
`ParseError: Unclosed '[' on line … does not match ')'`. Itu yang terjadi pada
`GET /customer/notifications` sesaat setelah putaran ini dipasang.

Perbaikannya: konfigurasi disusun di blok `@php` (`$rtConfig = [...]`) lalu
dicetak `json_encode($rtConfig, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | …)` —
bebas masalah, dan flag `HEX` menetralkan `<`, `&`, serta kutip sehingga aman
di dalam `<script type="application/json">`.

Penjaga: `ChangeScheduleAndRealtimeTest::test_json_blade_tidak_diberi_koma`
memindai seluruh `resources/views` dan menandai setiap `@json(…)` yang memuat
koma — termasuk koma di dalam array, karena `compileJson` tidak peduli
kedalaman.

#### F. Jebakan kedua: variabel dipakai sebelum diisi

`GET /sewa/{order}/unit/{unit}` sempat gagal dengan `Undefined variable
$bagianAktif`. Penyebabnya urutan di dalam satu berkas: blok navigasi lompat
(di atas) memakai `$bagianAktif` untuk menyusun daftar bagian, sedangkan nilai
itu dihitung dari `$journey` di blok `@php` yang letaknya **di bawah** artikel.
Blade menjalankan berkas dari atas ke bawah — urutan penulisan adalah urutan
eksekusi.

Perbaikannya: perhitungan `$journey` dan `$bagianAktif` dipindah ke atas,
sebelum navigasi. Penjaganya bukan `lint-blade` (itu hanya memeriksa sintaks),
melainkan dua tes:

- `test_variabel_halaman_unit_diisi_sebelum_dipakai` — memastikan posisi
  `$journey` dan `$bagianAktif` benar-benar **sebelum** pemakaiannya, bukan
  hanya ada.
- pemindaian yang sama dijalankan manual untuk semua partial yang berubah
  (`_journey`, `admin-next-step`, `unit/_schedule`, `unit/_dates`, `_realtime`,
  `_realtime_item`, `admin-detail`, `_topbar`) — tidak ada lagi variabel yang
  dipakai sebelum diisi.

#### G. Tes

- `tests/Feature/ChangeScheduleAndRealtimeTest.php` — 168 pernyataan, tanpa
  basis data: skema, model, dua pemeriksaan ketersediaan, larangan menyentuh DP,
  aturan journey baru, keputusan admin, penarikan, sidik jari, penjaga skrip
  (tab tersembunyi, isian aktif, tanpa muat ulang), dan pemasangan lapisan di
  kedua kerangka.
- `tests/Feature/ChangeScheduleFlowTest.php` — ujung ke ujung dengan basis data:
  pengajuan tidak memindahkan tanggal, persetujuan memindahkan tiga tanggal
  tanpa mengubah status/DP, penolakan wajib beralasan, penarikan hanya pemilik.
- Suite sumber: **5354 lulus / 9 gagal / 7 dilewati** (sembilan kegagalan itu
  lingkungan tanpa `vendor/` — kelas Laravel yang tidak ada di harness, bukan
  kode aplikasi). `lint-blade`: 98 view bersih.

#### H. Cara memeriksa di mesin pemilik

```powershell
cd "D:\Berkah kreatif\berkah-preview"
git pull --ff-only origin arena/abd2ecb2-simalun-final
php artisan simalun:check-migrations
php artisan migrate
php artisan config:clear
php artisan view:clear
```

Lalu, dengan dua jendela peramban (admin + pelanggan):

1. **Ubah jadwal** — buka unit terkonfirmasi sebagai pelanggan, buka bagian
   **Ubah jadwal**, ajukan tanggal baru + alasan. Halaman *tidak* berubah
   tanggalnya; muncul "Menunggu keputusan admin".
2. **Kabar langsung** — tanpa memuat ulang, lonceng admin bertambah dalam ±20
   detik dan pita kabar muncul.
3. **Keputusan admin** — buka pesanan yang sama sebagai admin: blok keputusan
   ada di puncak kartu unit. Setujui dengan catatan. Halaman pelanggan yang
   masih terbuka mengganti tanggalnya sendiri dan menampilkan pita
   "Pesananmu diperbarui".
4. **Tolak** — ajukan lagi, lalu tolak tanpa alasan: formulir menolak. Isi
   alasan: tanggal lama tetap, pengajuan baru bisa dibuat.
5. **Uji isian** — mulai mengetik di catatan admin, lalu picu perubahan dari
   jendela pelanggan: panel tidak diganti, muncul pita "sedang kamu isi".
6. **Hemat** — pindahkan tab ke latar belakang 1 menit; tidak ada permintaan
   berulang di tab Network sampai tab kembali aktif.

### 57.8 Pemeriksaan menyeluruh sesudahnya — 15 temuan, semuanya diperbaiki

Permintaannya: "jangan ada halaman yang error, jangan ada logika yang miss".
`lint-blade` tidak bisa menjawab itu — ia hanya memeriksa sintaks, tidak melihat
variabel yang belum diisi, `@json` berkoma, kelas yang tidak ada, atau tabel
yang belum dimigrasi. Jadi pemeriksaan dilakukan dengan **membaca silang**, dan
setiap temuan diuji.

#### A. Yang diperiksa lebih dulu (bukan halaman, tapi dasar halamannya)

| Pemeriksaan | Hasil |
|---|---|
| 144 nama rute vs pemakaian `route()` di view + pengendali | 1 sisa palsu: literal `'...'` di komentar `_topbar` |
| Setiap `@include`/`view()` menunjuk berkas yang ada | bersih (dijaga `RouteCacheTest`) |
| Setiap `use App\…;` menunjuk kelas yang ada | **1 galat nyata** — temuan 1 di bawah |
| Setiap panggilan statis `App\…::metode()` ada metodenya | bersih |
| Setiap metode model yang dipanggil view ada | bersih |
| Kunci `$journey['…']` yang dipakai view ada di builder | bersih (10 kunci) |
| Variabel dipakai-sebelum-diisi di seluruh view | 8 kandidat, semuanya palsu (parameter closure, `@foreach` key, blok komentar) |

#### B. Temuan dan perbaikannya

| # | Temuan | Perbaikan |
|---|---|---|
| 1 | `RealtimeController` mengimpor `App\Services\UnitPaymentState`, kelasnya ada di `App\Support` → **setiap penjajakan 500** (diam-diam, karena JS menelan galat) | impor dibetulkan; real-time benar-benar hidup |
| 2 | Syarat "boleh ubah jadwal" ditulis tiga kali dengan isi berbeda (`['waiting','production']` vs hanya `status`) | satu tempat: `RentalOrderUnit::bolehUbahJadwal()`; empat pemakai |
| 3 | `approveSchedule()` mengunci unit sebelum produk, `confirm()` sebaliknya → risiko deadlock | urutan kunci disamakan (produk dulu) |
| 4 | Tanggal unit masih bisa berpindah setelah papan diserahkan | ditolak dengan pesan jelas, termasuk pengajuan yang telanjur menunggu |
| 5 | `UnitJourney` menawarkan `schedule_decide` untuk unit yang sudah selesai | dipaksa `null` setelah serah terima/kembali |
| 6 | `withdrawSchedule()` membaca `$permintaan->unit` **setelah** `delete()` | dibaca sebelum, notifikasi dijaga |
| 7 | `requestSchedule()` tanpa penjaga tabel → 500 bila migrasi tertinggal | `abort_unless(tersedia(), 404)` |
| 8 | Sidik jari real-time tidak memuat nominal ongkos, pratinjau desain, pembayaran, `updated_at` | diperluas; perubahan uang kini memicu pembaruan |
| 9 | Isi yang diganti real-time **tidak terlihat**: `[data-adm-reveal]` mulai dari opacity 0 | `swap()` menambahkan `is-in` |
| 10 | Pita "sedang kamu isi" berulang tiap 20 detik; pita ganda di kotak masuk | sekali per keadaan; di kotak masuk cukup baris baru |
| 11 | `fetch` tanpa batas waktu → penanda "sedang menjajaki" bisa macet selamanya | `AbortController` 12 detik |
| 12 | Pita "ada pembaruan lain" belum ada, padahal hanya sebagian halaman yang bergerak sendiri | `div.bk-live-strip` + tombol "Segarkan tampilan" (satu-satunya muat ulang, dipicu klik) |
| 13 | Pita itu bisa menghapus pita unit lain (simpul global), dan tidak muncul pada perubahan pertama | simpul lokal per kartu; tahap awal dibaca dari `data-live-key` di DOM |
| 14 | `DashboardController` membaca `$angkaAntrean['schedule']` yang tidak ada di `counts()` → **selalu 0**; antrean jadwal juga tak bisa disaring | `AdminQueues::countOf()`; chip di kepala daftar + opsi saringan `schedule` |
| 15 | Baris notifikasi ditulis **dua kali** (halaman admin/pelanggan vs partial real-time) → rupa baris baru bisa berbeda dari baris lama | satu partial `_realtime_item` dipakai keduanya; pemformat waktu dikirim pemanggil |

Tambahan kecil yang ikut: penolakan jadwal yang baru (≤7 hari) membuka
lipatannya sendiri supaya tidak tersembunyi; panel keputusan admin menyebut
bahwa biaya sewa **tidak** dihitung ulang saat tanggal berpindah.

Dua **jalan buntu** yang ikut ditutup: (a) admin tidak lagi ditawari tombol
"Setujui jadwal baru" untuk unit yang sudah diserahkan — hanya tombol tolak,
karena menyetujui pasti berujung galat; (b) pelanggan yang pengajuannya
telanjur menggantung di unit selesai/dibatalkan diberi keterangan terus terang
plus tombol "Tarik pengajuan ini", bukan kalimat "menunggu keputusan admin"
yang tidak akan pernah datang.

#### C. Tes yang menjaga temuan itu

- `ChangeScheduleAndRealtimeTest` — 171 pernyataan: penjaga `data-live-key`,
  pita per kartu (`kotak.parentNode.removeChild(kotak)`), satu partial notifikasi,
  `countOf()`, `bolehUbahJadwal()`, dan larangan muat ulang otomatis.
- `NotificationViewTest` kini membaca **partial + halaman** sebagai satu sumber,
  jadi pemindahan markup tidak melemahkan penjaganya.
- `ChangeScheduleFlowTest` (basis data) tetap: pengajuan tidak memindahkan
  tanggal; persetujuan memindahkan tiga tanggal tanpa menyentuh status/DP.

#### D. Batas yang jujur

- Harness tanpa `vendor/` tetap memberi **9 kegagalan lingkungan** (kelas
  Laravel tidak ada di sana). Itu bukan kode aplikasi; angkanya tidak berubah.
- Tes yang butuh basis data (`ChangeScheduleFlowTest`, `NotificationViewTest`,
  `RentalNotificationTest`) harus dijalankan pemilik dengan
  `php artisan test` — harness di sini melewatinya.
- Tidak ada peramban otomatis di lingkungan ini. Perilaku skrip diperiksa
  statis (penanda, urutan, larangan) plus daftar periksa manual di §57.7.H —
  bukan diklaim "sudah dicoba di peramban".

#### E. Cara memeriksa

```powershell
cd "D:\Berkah kreatif\berkah-preview"
git pull --ff-only origin arena/abd2ecb2-simalun-final
php artisan simalun:check-migrations
php artisan migrate
php artisan config:clear
php artisan view:clear
php artisan test
```

Yang paling cepat menangkap galat nyata: buka satu halaman unit sebagai
pelanggan **dan** panel admin di jendela sebelah, lalu lihat tab Network —
`/realtime/unit/<id>` harus `200` (bukan `500`), dan isinya berubah saat admin
menyetujui sesuatu.


### 57.9 — Pemilih warna dan galat saat menjalankan tes

- Katalog dan detail memiliki formulir lain sebelum formulir keranjang: pada
  pelanggan yang masuk ada formulir suka, sedangkan detail juga memiliki
  formulir periksa tanggal. Skrip warna dulu mengambil formulir pertama,
  sehingga cincin dan foto bisa berubah tetapi `variant_id` keranjang tetap
  warna awal. Formulir keranjang kini ditandai `data-bk-cart-form`, dan hanya
  input di formulir itu yang diperbarui.
- Pratinjau katalog di beranda disisipkan setelah pemilih diinisialisasi.
  Skrip warna sekarang mendengarkan `bk:content-updated` dan menyiapkan kartu
  baru tanpa memasang handler dua kali. Tombol panah melewati warna habis.
  Warna yang stoknya habis memang tetap dinonaktifkan.
- `tests/js/catalog-variants.test.mjs` menguji pilihan, formulir berbeda,
  kartu dinamis, batas jumlah, foto dan navigasi keyboard di DOM simulasi;
  `ProductVariantTest` menjaga tanda pada kedua view. Jalankan `npm ci` lalu
  `npm run test:variants`. Ini bukan pengujian visual di browser sungguhan.
- Filter konfigurasi pada `_realtime.blade.php` ditulis ulang menjadi closure
  biasa untuk memudahkan pemeriksaan editor; hasil kompilasi Blade dicek
  sintaks PHP. Peringatan editor PHP2014 sendiri tidak membuktikan ada galat
  saat Laravel menjalankan Blade.
- Pesan `Allowed memory size ... HtmlErrorRenderer.php` saat `php artisan test`
  menunjukkan proses kehabisan memori **ketika menampilkan galat**, bukan
  penyebab pertama. Lingkungan audit ini tidak memiliki `vendor/` dan basis
  data Laravel, sehingga tidak dapat mereproduksi tes penuh atau memastikan
  penyebab pesan tersebut. Untuk memperoleh kegagalan pertama di PowerShell:

  ```powershell
  php -d memory_limit=512M vendor/bin/phpunit --stop-on-failure --stop-on-error
  ```

  Batas 512 MB hanya sementara untuk proses tes ini, bukan perubahan server
  dan bukan bukti bahwa akar masalah sudah selesai. Catat nama tes dan pesan
  kesalahan pertama; samarkan data pribadi atau kredensial sebelum berbagi.
- Koreksi putaran sebelumnya: pernyataan bahwa endpoint real-time **sudah
  200** terlalu jauh; impor kelas memang diperbaiki, tetapi status HTTP belum
  diuji pada aplikasi yang berjalan. Uji Network di mesin pengembang tetap
  diperlukan.

### 57.10 — Nama rute real-time detail admin

Laporan PHPUnit pada mesin pengguna menunjukkan `RouteNotFoundException` di
`admin-detail.blade.php`: rute ditulis `realtime.admin-unit`, padahal berada di
kelompok `->name('admin.')` sehingga nama Laravel yang benar adalah
`admin.realtime.admin-unit`. View diperbaiki tanpa mengubah URL atau akses.
Tes lama hanya mencari teks nama pendek dan tidak memahami cakupan grup;
`RouteReferenceTest` kini memeriksa `Route::has()` pada registri rute Laravel
sebenarnya. `AdminNextStepTest` juga memeriksa render detail, URL JSON admin,
dan penolakan akses bagi pelanggan. Tes basis data ini belum dijalankan di
lingkungan audit tanpa vendor Laravel.

Koreksi pemeriksaan sebelumnya: hasil statis "0 rute bermasalah" keliru
untuk kasus ini. Alamat polling admin yang benar berbentuk
`/admin/sewa/unit/{unit}/ringkas`; alamat pelanggan
`/sewa/unit/{unit}/ringkas`, bukan `/realtime/unit/<id>`.

### 57.11 — JSON section yang kosong dan sidik jari real-time

Laporan pengguna memperlihatkan detail admin berhasil dirender tetapi
`bk-realtime-config` berisi `"units":[]`. `@section('realtime_units', json_encode(...))`
adalah section inline: `startSection()` Laravel men-escape tanda kutip JSON
menjadi entitas HTML. Akibatnya `json_decode` gagal, baik pada detail admin
maupun unit pelanggan. Kedua view kini memakai section blok dengan JSON mentah
berflag `JSON_HEX_*`; partial tetap memvalidasi data dan membuat ulang JSON yang
aman untuk elemen `<script>`. Tidak ada muat ulang otomatis.

Ditemukan juga kesalahan terpisah pada `RealtimeController::versi`: Laravel
`optional(...)` mengembalikan objek `Optional`, yang tidak dapat dikonversi
ke string, termasuk saat nilai null. Tiga nilai status/jumlah pratinjau dan
pembayaran kini dibaca dengan nullsafe dan default string kosong.

Penjaga baru memeriksa konfigurasi JSON yang benar-benar dirender pada detail
admin (dua unit) dan pelanggan, endpoint, pembatasan akses, serta perubahan
sidik jari setelah perubahan status pratinjau dan pembayaran. Uji berbasis
Laravel/basis data belum bisa dijalankan di lingkungan ini tanpa `vendor/`.
Sebagai pemeriksaan terpisah, BladeCompiler dan trait section Laravel diuji
secara terisolasi: masalah inline lama berhasil direproduksi dan JSON section
baru untuk kedua halaman berhasil dibaca; ini bukan tes HTTP maupun browser.

### 57.12 — Alasan unit batal tidak dapat dilanjutkan

Hasil `AdminNextStepTest` dari mesin pengguna menunjukkan unit yang tanggalnya
sudah lewat tidak menampilkan alasan, meskipun tombol lanjut memang tersembunyi.
Panel kini menampilkan `Batas melanjutkan sudah terlewati` dan memakai batas
waktu yang sama dengan `resume()`: akhir hari penerimaan untuk pembatalan biasa,
dan H+1 pukul 12.00 WIB untuk `payment_timeout`.

Panel juga tidak lagi menawarkan tombol yang pasti ditolak apabila DP sudah
hangus, status sebelumnya tidak dapat dilanjutkan, atau unit yang sebelumnya
menunggu konfirmasi sudah melewati tenggat. Masing-masing diberi alasan.
Pengendali menjaga tenggat konfirmasi yang tidak tersedia agar tidak menjadi
null-dereference; stok dan pembayaran tetap diperiksa ulang oleh server.

`AdminNextStepTest` menjaga alasan, penolakan server untuk keadaan tersebut,
dan batas tepat pukul 12.00 WIB. Tes ini membutuhkan Laravel dan basis data:
belum dijalankan di lingkungan audit tanpa `vendor/`. Kompilasi Blade dan
pemeriksaan sintaks PHP pada berkas terkait berhasil di sini.

### 57.13 — Peringatan editor pada komentar real-time

Pengguna melaporkan PHP2014 di `_realtime.blade.php` baris 27. Baris yang
terlapor merupakan komentar PHP yang memuat contoh direktif dengan placeholder
tiga titik, bukan ekspresi yang dieksekusi. Hasil kompilasi Blade diperiksa
ulang dengan `php -l` dan tidak memiliki galat sintaks; 14 tes
`AdminNextStepTest` juga dilaporkan lulus di mesin pengguna (78 assertion).

Contoh dalam komentar ditulis ulang menjadi penjelasan tanpa sintaks direktif
atau placeholder agar tidak membingungkan parser editor. Tes sumber mencegah
contoh yang sama kembali. Language server VS Code milik pengguna tidak tersedia
di lingkungan audit, sehingga hilangnya peringatan perlu dikonfirmasi setelah
pull dan reload editor; pemeriksaan server atau tes tidak membuktikan perilaku
language server tersebut.

### 57.14 — Penghitungan foto pada tes impor katalog

Pengguna menjalankan suite hingga `CatalogImportTest` dan menemukan perbandingan
foto `3` terhadap harapan `2`. Manifest tes memuat dua produk: produk pertama
satu foto, produk kedua dua foto. Ringkasan `foto` memang menghitung foto yang
baru disimpan, bukan jumlah produk; harapan tes diperbaiki menjadi tiga dan
kini memeriksa jumlah record serta keberadaan ketiga file pada disk palsu.
Tidak ada perubahan logika impor untuk temuan ini.

Tes juga menerima peringatan penyalinan apa adanya ketika optimasi gambar tidak
tersedia; bila optimasi berhasil, peringatan tetap harus kosong. Rencana impor
manifest yang sama diperiksa secara terisolasi: dua produk dan tiga foto
(1 + 2); sintaks PHP tes bersih. Tes Laravel dengan basis data belum dapat
dijalankan di lingkungan audit tanpa `vendor/`.

### 57.15 — Benturan nama foto tanpa manifest

Pengguna menjalankan suite dan menemukan kegagalan tes impor tanpa manifest.
Fixture memakai `papan-wisuda-01.png` dan `papan-wisuda-02.png` pada kategori
sama; aturan penamaan yang didokumentasikan membuang nomor akhir, sehingga
keduanya menjadi “Papan Wisuda”. Validasi benar menolak nama ganda sebelum
penulisan: menebak nama atau menggabungkan foto otomatis bisa memperbarui
produk yang salah dan merusak sifat impor ulang.

Fixture tes satu-foto-satu-produk kini menggunakan nama berbeda, dan memeriksa
impor ulang. Tes terpisah memastikan nama bertabrakan ditolak tanpa menulis
produk, kategori, foto, atau berkas. Pesan galat diperbaiki: pengguna dapat
memilih nama berbeda dalam CSV atau menggabungkan foto pada satu baris;
dokumentasi juga menjelaskan pilihan ini dan risiko menimpa CSV. Tes rencana
mandiri mencakup mode dengan dan tanpa manifest serta nama yang tidak bentrok.

Tes rencana mandiri lulus pada harness tanpa Laravel; tes database dan suite
penuh masih harus dijalankan di lingkungan pengguna. Belum ada perubahan
aturan penamaan atau migrasi data katalog yang ada.

### 57.16 — Interpolasi variabel pada tes bagian unit

Pengguna menemukan `Undefined variable $bagianAktif` dalam
`ChangeScheduleAndRealtimeTest`, bukan pada view. Tes lama memakai teks Blade
dalam string PHP berkutip ganda sehingga PHP menginterpolasi variabel yang
seharusnya diperiksa secara literal. Lebih jauh, pola negatif lama tidak
benar-benar memeriksa tag pembatalan. Diganti dengan pemeriksaan literal pada
pembuka `<details>` pembatalan yang hanya terbuka jika ada galat `cancel`.

Kesalahan lama berhasil direproduksi saat peringatan PHP dijadikan exception.
Tes terkait lulus dalam harness yang menerapkan perlakuan tersebut; pemindaian
string berinterpolasi di tes fitur dilakukan untuk meninjau pola serupa.
Harness sebelumnya tidak setara PHPUnit Laravel: ia tidak mengubah peringatan
menjadi exception, sehingga keliru melaporkan tes lama lulus. Tes Laravel penuh
masih perlu dijalankan di mesin pengguna.

### 57.17 — Memo antrean melewati batas permintaan

Pada suite pengguna, `RentalAdminSearchTest` menemukan dasbor menghitung satu
unit pending padahal fixture memiliki dua, serta tidak menunjukkan pembatalan
penjual. Hasil ini konsisten dengan memo `AdminQueues` yang bersifat static:
PHPUnit menjalankan beberapa tes dan permintaan dalam proses yang sama, sehingga
angka dari permintaan sebelumnya dapat terbawa meskipun data sudah berubah.

Middleware grup web kini mengosongkan memo sebelum dan sesudah setiap
permintaan, termasuk saat terjadi exception. Memo tetap menghindari kueri ulang
di dalam satu permintaan; tindakan yang mengubah data dan membaca antrean lagi
dalam permintaan yang sama tetap harus memanggil `AdminQueues::forget()`.
Pembaca antrean di luar HTTP (misalnya pekerjaan/command mendatang) juga wajib
mengatur invalidasi sendiri; saat audit tidak ada pembaca antrean non-HTTP di
aplikasi. Memo static ini tidak dirancang untuk permintaan yang benar-benar
berjalan bersamaan dalam satu proses, misalnya coroutine yang berbagi state.

Tes integrasi baru menanam memo lama sebelum request pertama, kemudian mengubah
jumlah pending dan pembatalan penjual di antara permintaan daftar dan dasbor.
Pemeriksaan terisolasi middleware lulus untuk awal, akhir, dan exception; lint
PHP dan tes sumber `AdminQueueNumbersTest` pada harness ketat juga lulus.
Lingkungan audit tidak memiliki vendor Laravel atau driver basis data yang
diperlukan: tes HTTP/database dan suite PHPUnit asli belum dijalankan di sini,
sehingga diagnosis dan perbaikan masih perlu dikonfirmasi di mesin pengguna.

### 57.18 — Ekspektasi pembatalan pelanggan saat pengerjaan

Suite pengguna melewati kasus antrean dan berhenti pada
`RentalCustomerControlsTest`: tes mengharapkan pembatalan unit berprogres
`production` ditolak. Ekspektasi itu tertinggal dari keputusan §7.7: pelanggan
boleh membatalkan saat pengerjaan, dengan catatan bahwa DP dipakai menutup
bahan dan tenaga; setelah papan selesai (`ready`), diserahkan, atau dikembalikan,
pembatalan mandiri ditolak. Pengendali dan formulir sudah mengikuti aturan ini,
jadi perilaku produksi tidak diubah hanya untuk meluluskan tes lama.

Tes lama kini memeriksa penolakan pembatalan ulang. Tes baru memeriksa
pembatalan saat pengerjaan: pesan, status dan tanggung jawab, catatan peristiwa,
stok yang dilepas, serta pembayaran tetap tercatat tanpa pengembalian otomatis.
Tes lain memeriksa penolakan untuk `ready`, `handed_over`, dan `returned` tanpa
mengubah status atau membuat peristiwa. Pengembalian dana tetap ditindaklanjuti
manual, bukan diuji sebagai transaksi otomatis yang tidak ada.

Sintaks PHP tes dan pemeriksaan statis `UnitJourneyTest` pada harness ketat
berhasil (201 pernyataan). Harness tersebut bukan Laravel/HTTP; vendor Laravel
tidak tersedia di lingkungan audit, sehingga tes database baru dan suite asli
masih perlu dijalankan di mesin pengguna. Run pengguna sebelumnya mencapai
686 tes dengan satu kegagalan ini sebelum dihentikan.

### 57.19 — Fixture pembayaran pertama di bawah batas DP

Suite pengguna mencapai `RentalPaymentTest`: tes privasi bukti dan pencatatan
kas mengirim Rp 20.000 sebagai pembayaran pertama dari tagihan Rp 100.000.
Sejak aturan DP §7.7, pembayaran pertama minimal 30% dengan lantai Rp 10.000,
kecuali pelunasan penuh; penolakan Rp 20.000 karena itu sesuai aturan yang ada.
Fixture tes tersebut dinaikkan ke batas Rp 30.000 dan pemeriksaan pencatatan
kas tetap memeriksa nominal yang sama serta mencegah pencatatan ganda.

Tes integrasi tambahan mencakup Rp 29.999 ditolak tanpa menyisakan record atau
berkas bukti, Rp 30.000 diterima, cicilan berikutnya Rp 1 diterima, dan tagihan
Rp 5.000 boleh langsung dilunasi. Pemeriksaan pemakaian endpoint di tes lain
menemukan nilai yang lebih kecil pada tes penolakan ongkos yang belum disetujui
atau bukti tidak lengkap, bukan ekspektasi pembayaran pertama yang berhasil.
Perilaku kode produksi tidak diubah.

Lint PHP dan pemeriksaan aturan DP di `UnitJourneyTest` pada harness ketat
lulus (201 pernyataan untuk kelas tersebut). Harness bukan Laravel/HTTP dan
vendor Laravel tidak tersedia di lingkungan audit; tes database baru dan suite
asli belum dijalankan di sini. Pengguna sebelumnya menjalankan 742 tes sampai
kegagalan ini; hasil itu belum membuktikan sisa suite lulus.

### 57.20 — Tes panduan unit dan tautan perkembangan

Suite pengguna mencapai `RentalUnitDetailTest` dan berhenti pada teks lama
“Menunggu konfirmasi admin. Tanggal sudah ditahan”. Blok `UnitJourney` kini
memisahkan judul dan penjelasan dalam elemen HTML berbeda; beberapa ekspektasi
berikutnya di tes yang sama juga memakai kalimat dan pola ajakan sebelum alur
menjadi satu langkah prioritas. Tes diperbarui untuk memeriksa kunci, judul,
penjelasan dan tindakan yang sesuai di tahap konfirmasi, ongkos, pratinjau,
revisi, verifikasi pembayaran, pengerjaan, dan pembatalan. Tes juga menjaga
bahwa revisi desain lebih dulu ditampilkan meskipun bukti menunggu pemeriksaan.

Saat meninjau HTML, ditemukan cacat terpisah: navigasi “Perkembangan” menunjuk
`#progress-{id}` sementara lipatannya bernama `unit-progress-{id}`. Pemetaan
navigasi diperbaiki; tes fitur kini memeriksa bahwa semua target navigasi benar-
benar ada, termasuk ketika perkembangan merupakan bagian aktif.

Kompilasi Blade dan lint PHP berhasil. Pemeriksaan terisolasi terhadap navigasi
Blade memeriksa tujuh nama target dan penanda aktif; harness ketat untuk
`UnitJourneyTest` (201 pernyataan) dan `ChangeScheduleAndRealtimeTest` (179)
juga lulus. Ini bukan pengujian peramban atau HTTP Laravel asli: dependensi
Laravel tidak tersedia di lingkungan audit, sehingga tes integrasi dan sisa
suite perlu dikonfirmasi di mesin pengguna. Run pengguna terakhir berhenti pada
770 tes dan satu kegagalan; hasil untuk sisa suite belum diketahui.

### 57.21 — Status WhatsApp mengikuti prioritas perjalanan unit

Suite pengguna mencapai `RentalWhatsAppLinkTest` dan berhenti pada harapan
“menunggu verifikasi bukti pembayaran”. Fixture memiliki bukti tertunda tetapi
belum memiliki pratinjau desain; `UnitJourney` memprioritaskan pengunggahan
pratinjau, sehingga pesan “menunggu pratinjau desain dari admin” yang terlihat
di HTML sesuai aturan saat ini. Tes kini memeriksa kedua keadaan: sebelum
pratinjau ada dan setelah pratinjau disetujui, ketika verifikasi bukti menjadi
langkah utama. Pengujian nomor tidak valid tetap dipertahankan.

Pemeriksaan pemetaan juga menemukan langkah `schedule_decide` belum dikenal
`RentalWhatsApp::state`, sehingga tautan chat tentang pengajuan ubah jadwal
hanya menyebut “dalam proses”. Pemetaan ditambahkan agar kedua arah chat
menyebut bahwa perubahan jadwal menunggu keputusan admin. Tes fitur baru
memeriksa tautan dan panduan di halaman pelanggan dan admin; tes aturan murni
menjaga prioritas dan pemetaannya.

Lint PHP dan `UnitJourneyTest` pada harness ketat berhasil (203 pernyataan).
Harness bukan Laravel/HTTP; vendor Laravel tidak tersedia di lingkungan audit,
maka tes fitur database dan sisa suite belum dijalankan di sini. Run pengguna
terakhir berhenti setelah 788 tes pada kegagalan yang dilaporkan.

### 57.22 — Batas memori `php artisan test`

Pengguna melaporkan PHPUnit langsung selesai: **1.089 tes, 8.535 assertion,
138 MB** dengan `php -d memory_limit=512M vendor/bin/phpunit`. Setelah menjalankan
`php artisan test`, muncul galat alokasi di `FinfoMimeTypeDetector.php` dengan
batas 128 MB. Angka 138 MB yang terukur sudah melebihi batas 128 MB; baris
FileInfo adalah tempat alokasi gagal, bukan bukti bahwa FileInfo adalah sumber
kebocoran. Nama tes terakhir dan profil akumulasi memori run Artisan tidak
tersedia, jadi penyebab detail penggunaan memori belum dipastikan.

Source Collision versi yang terkunci diperiksa: `artisan test` memulai proses
PHPUnit baru menggunakan `PHP_BINARY` tanpa meneruskan opsi `-d` dari proses
induk. `phpunit.xml` kini memakai bootstrap khusus tes yang menaikkan batas
proses PHPUnit menjadi minimal 512 MB, sama dengan run pengguna yang berhasil;
nilai lebih tinggi dan `-1` tidak diturunkan. Tidak mengubah konfigurasi PHP
server atau Artisan lain. Bila pengaturan `ini_set` tidak tersedia, bootstrap
memberi peringatan. Batas ini bukan bukti bahwa penggunaan memori sudah optimal
atau bahwa run Artisan pasti lulus di setiap mesin.

Untuk mengurangi alokasi GD yang tidak diperlukan, fixture tes batas jumlah
foto kini memakai gambar kecil: aturan yang diuji adalah jumlah dan penyimpanan
JPG/PNG, bukan dimensi. Tes ukuran file dan tes lain dengan gambar lebih besar
tetap ada. Pemeriksaan terisolasi PHP berhasil untuk batas 128M → 512M,
512M → 512M, 1G → 1G, dan -1 → -1; XML lolos validasi skema PHPUnit 11 dan
sintaks PHP bersih. Suite Laravel dan `php artisan test` belum dapat dijalankan
di lingkungan audit tanpa vendor; keberhasilan perubahan perlu dikonfirmasi di
mesin pengguna. Bila tetap gagal, perlu nama tes terakhir dan keluaran lengkap
untuk melanjutkan diagnosis, bukan sekadar menaikkan batas lagi.

**Konfirmasi pengguna:** setelah perbaikan di `a94a529`, pengguna melaporkan
`php artisan test` selesai dengan **1.091 tes lulus, 8.541 assertion**, dalam
28,05 detik, tanpa galat memori pada keluaran yang diberikan. Ini memverifikasi
suite pada mesin pengguna, bukan pengujian peramban atau pengukuran penggunaan
memori produksi; penyebab rinci akumulasi memori tetap belum diprofilkan.

### 57.23 — Audit dependensi dan jadwal

Pengguna melaporkan `npm audit` 12 temuan (1 rendah, 1 sedang, 8 tinggi,
2 kritis) dan `composer audit` 55 advisory pada 13 paket. Keterpaparan tiap
advisory bergantung penggunaan dan konfigurasi; jumlah tersebut bukan bukti
bahwa semuanya dapat dieksploitasi pada aplikasi ini. Sebaliknya, tidak ada
alasan menyatakan aplikasi aman sebelum dependensi PHP diperbarui dan diuji.

Lockfile npm diperbarui dengan `npm audit fix --ignore-scripts --package-lock-only`
tanpa `--force` dan tanpa mengubah rentang di `package.json`. Setelah `npm ci
--ignore-scripts`, `npm audit` dan `npm audit --omit=dev` melaporkan 0 temuan;
`npm run test:variants` lulus 3 tes dan `npm run build` lulus (Vite 7.3.8).
Ini hasil audit saat dijalankan, bukan jaminan bebas kerentanan di masa depan;
tes jsdom dan build bukan pengujian peramban nyata.

Lockfile Composer belum diubah: lingkungan audit tidak memiliki PHP/Composer
native atau akses ke Packagist, sehingga penyelesaian dependensi, audit ulang,
dan suite Laravel dengan versi baru belum dapat diverifikasi di sini. Temuan
Composer tetap menjadi penghambat sebelum produksi. Hasil 1.091 tes sebelumnya
berlaku untuk dependensi lama, bukan untuk hasil pembaruan yang belum dilakukan.

`php artisan schedule:list` pengguna memperlihatkan lima pekerjaan terdaftar,
tetapi tidak membuktikan adanya runner atau keberhasilan eksekusi. Setelah
lingkungan target siap, konfigurasi scheduler perlu menjalankan `schedule:run`
setiap menit dan memeriksa denyut/log serta cache bersama untuk `onOneServer()`.
Beberapa pekerjaan dapat mengubah data dan mengirim pemberitahuan; jangan
menjalankannya untuk percobaan pada database nyata tanpa persetujuan.

**Tindak lanjut Composer:** pengguna memperbarui lockfile dan mendorong commit
`4060355`. Peninjauan perubahan menunjukkan, antara lain, Laravel 12.62.0 →
12.75.0, dompdf 3.1.5 → 3.1.6 dan Guzzle 7.11.1 → 7.17.2; `composer.json`
tidak berubah. Pengguna melaporkan `composer audit --locked` tanpa advisory,
`composer check-platform-reqs` seluruhnya lulus pada PHP 8.5.11, dan
`php artisan test` setelah pembaruan lulus **1.091 tes, 8.541 assertion** dalam
27,78 detik. Audit dan suite tersebut tidak dijalankan ulang di lingkungan audit
ini, dan bukan pengujian peramban nyata.

Persyaratan PHP perlu diperiksa pada lingkungan target: meskipun `composer.json`
menyatakan `^8.2`, lockfile saat ini memuat OpenSpout 5.7.2 yang mensyaratkan
PHP 8.4 atau 8.5, serta komponen Symfony yang mensyaratkan minimal 8.4.1.
Karena itu PHP 8.2 atau 8.3 tidak cukup untuk memasang lockfile ini; jalankan
`composer check-platform-reqs` pada lingkungan target dan gunakan versi PHP
yang memenuhi seluruh dependensi. Audit bersih tidak menjamin keamanan aplikasi
atau menggantikan penyiapan dan pengujian produksi lainnya.


### 57.24 — Pesan callback Google pada halaman masuk

Penguji melaporkan pemilih Google sudah muncul setelah perbaikan URI, namun
pemilihan akun berakhir di halaman masuk tanpa pesan yang terlihat. Penyebab
login gagal belum diketahui. Sebelumnya pesan callback disimpan sebagai error
`identifier` dan dirender di bawah kolom email/HP, bukan sebagai peringatan
Google; kode itu saja tidak membuktikan penyebab pesan tidak muncul di browser.

Pesan callback Google dipisahkan dan ditampilkan sebagai alert di atas formulir;
state tidak cocok memperoleh petunjuk memulai ulang tanpa melewati validasi
state. Kegagalan callback lain hanya mencatat kelas exception, tanpa pesan yang
bisa mengandung data OAuth. Tes regresi ditambahkan untuk tampilan penolakan,
state tidak cocok, dan kegagalan umum. Pemeriksaan PHP lint dan diff dilakukan;
tes Laravel dan OAuth/browser nyata belum dijalankan di lingkungan ini. Bila
sesi tidak bertahan, pesan flash pun dapat hilang dan membutuhkan diagnosis
terpisah; belum ada bukti bahwa perubahan ini menyelesaikan penyebab login.


### 57.25 — Diagnosis HTTP callback Google tanpa rahasia

Penguji melaporkan `GuzzleHttp\Exception\RequestException` setelah memilih
akun. Jenis ini saja tidak membuktikan penyebabnya: respons HTTP maupun
kegagalan transport dapat menimbulkan exception tersebut. Log callback kini
mencatat kelas exception, kode status HTTP (jika ada) dan errno cURL (jika ada),
tanpa pesan exception, URL, request, respons atau token. Penanganan state dan
verifikasi TLS tidak dilonggarkan. Tes mock memeriksa data yang dicatat;
pemeriksaan sintaks dilakukan, tetapi tes Laravel dan OAuth nyata belum dapat
dijalankan di lingkungan ini. Hasil pengguna dan perbaikan penyebab dasar
masih menunggu diagnosis lebih lanjut.


### 57.26 — Panduan black-box pemula dan keterangan DP

Peninjauan statis untuk panduan pengguna menemukan ketidaksesuaian: ketentuan di
checkout dan pusat bantuan menyatakan DP tanpa minimum, sedangkan
`DepositPolicy` dan `RentalPaymentController::store` menerapkan minimum pada
pembayaran pertama per unit: 30% dengan lantai Rp10.000, dibatasi total tagihan;
nominal berikutnya tidak memiliki minimum DP dan dibatasi sisa. Ini berpotensi
menyesatkan pelanggan sebelum membuat pesanan. Dua halaman kini menjelaskan
aturan yang sudah diterapkan, menggunakan konstanta `DepositPolicy` untuk angka.
Tidak ada perubahan perhitungan ataupun penambahan reload otomatis.

Panduan pemula `docs/PANDUAN-BLACKBOX-PEMULA.md` memuat 38 kasus, peran,
halaman, langkah, hasil harapan, dan isian aktual, termasuk reset kata sandi,
Google, pengelolaan dasar dan uji konsistensi keterangan DP. Rute panel pada
panduan awal diperbaiki menjadi `/admin/dashboard`. Kasus refund, impor,
scheduler, keamanan menyeluruh dan backup masih perlu rencana tambahan. Login
Google dan penerimaan email reset dilaporkan berhasil oleh pengguna; langkah
lengkap BB-27 dan BB-30 belum dikonfirmasi dan tidak dinyatakan lulus.

Validasi yang dijalankan di lingkungan ini: PHP WASM lint untuk kedua file tes,
pemeriksaan `DepositPolicy::minimum` untuk total Rp5.000, Rp20.000, dan
Rp100.000 (berturut-turut Rp5.000, Rp10.000, dan Rp30.000), serta konsistensi
38 ID, laman, hasil dan rekap pada panduan. Tes regresi tampilan ditambahkan,
namun Laravel/PHPUnit dan browser tidak dijalankan di lingkungan ini.

### 57.27 — Penjelasan suka publik pada detail pesanan

- Audit statis menemukan teks pada detail pesanan yang menyebut hanya pelanggan masuk dapat memberi atau membatalkan suka. Halaman apresiasi dan controller sudah menyediakan suka tamu, sehingga penjelasan tersebut menyesatkan pemilik tautan.
- Penjelasan diperbarui agar menyebut pengunjung bertautan dapat memberi atau membatalkan suka tanpa masuk. Assertion feature test ditambahkan untuk detail pesanan pemilik dengan tautan aktif.
- Validasi di lingkungan ini: pemeriksaan statis; Laravel/PHPUnit dan browser belum dijalankan untuk perubahan ini. Uji BB-48 pada lingkungan terisolasi tetap diperlukan (nomor lama; lihat peta penomoran pada panduan terpadu).

### 57.28 — Persiapan pembersihan data uji dan identitas akun terhapus

- Pemeriksaan kode menemukan bahwa purge menghapus catatan pemakaian voucher sewa tanpa mengurangi `used_count`; kuota dapat tetap terpakai meskipun riwayatnya hilang. Perintah sekarang mengurangi hitungan sesuai baris sewa dalam transaksi dan berhenti bila data tidak konsisten.
- Opsi notifikasi sekarang menyasar tipe notifikasi pesanan sewa, termasuk ketika tidak ada pesanan; notifikasi lain tidak dihapus. Catatan kas manual dan audit tetap di luar cakupan. Berkas fisik di storage tidak dihapus.
- Perintah interaktif khusus local/testing disiapkan untuk melepaskan identitas satu pelanggan yang sudah soft-delete tanpa menghapus baris akunnya. Pengguna masih harus memverifikasi database uji, memiliki cadangan, dan mengonfirmasi di terminal; `APP_ENV` sendiri bukan bukti isolasi database.
- Tes fitur ditambahkan, dan keempat berkas PHP yang berubah diperiksa sintaksnya menggunakan PHP WASM. PHPUnit/Laravel, database pengguna, browser dan OAuth nyata belum diuji pada perubahan ini; tidak ada perintah pembersihan yang dijalankan.
