# Audit putaran 57 — seluruh halaman

Diminta: **periksa semua halaman sampai tidak ada detail yang terlewat**, mulai
guest, auth, customer, pemesanan/checkout, admin, sebelum melanjutkan pekerjaan
laman admin. Dokumen ini catatan periksa yang bisa diulang, bukan klaim.

Tiga cara pemeriksaan yang saya pakai:

1. **Tes otomatis** — 339 tes (sandbox) / 700-an di mesin pengguna. Yang relevan
   disebut namanya di tiap baris.
2. **Pemeriksaan berkas** — skrip yang menghitung atribut, kelas, nilai CSS, dan
   token warna di semua view/CSS, lalu membandingkan dengan patokan.
3. **Pindai `modern-web-guidance`** — 7 temuan, semuanya diputuskan
   (lihat `docs/MODERN-WEB-SCAN.md`).

Yang **tidak bisa** saya lakukan: melihat halaman. Sandbox tidak punya peramban.
Karena itu tiap baris bertanda 👁 butuh konfirmasi mata.

## Peta halaman

| Kelompok | Berkas view | Sudah disentuh putaran 57 |
| --- | --- | --- |
| Guest / etalase | `catalog/index`, `catalog/show`, `catalog/cart`, `rental/public-like`, `errors/*` | pencarian, kartu, CTA |
| Auth | `auth/login`, `auth/register`, `auth/forgot-password`, `auth/confirm-password`, `auth/verify-email` | diperiksa, tidak diubah |
| Customer | `rental/index`, `rental/show`, `rental/unit`, `roles/customer/*` | kartu pesanan, dasbor, pencarian |
| Checkout | `rental/checkout`, `rental/payment-*`, `rental/receipt` | geometri kartu, tombol, `[hidden]` |
| Admin | `rental/admin*`, `roles/admin/*`, `catalog/admin` | pencarian + saran |

## Checklist

| Prinsip | Status | Bukti |
| --- | --- | --- |
| Konsistensi tipografi | ✅ | `TypographyScaleTest` (4 tes): satu skala untuk dua peran, tidak ada teks < 12 px, view memakai token |
| Whitespace & padding samping | ✅ | `.wrap` 20–40 px; kartu `clamp(16px, 2.6vw→3.4cqi, 22px)`; diukur, bukan ditebak |
| Radius seimbang | ✅ | Kartu 22 px, hero 26 px, kontrol 12 px, pil 999 px. Dijaga `OrderPageAppearanceTest` + `DashboardAppearanceTest` |
| Padding samping tombol | ✅ | `.btn` 12/18 px; varian `secondary` sama; tombol ikon 44 px |
| Pemenggalan label tombol | ✅ **baru** | `text-wrap: balance` pada judul & `.btn`; paragraf `pretty`. Tidak ada lagi "Lihat semua / papan" |
| Perataan vertikal formulir | ✅ | `ResponsiveLayoutTest::kolom formulir admin sejajar dari label` |
| Kotak isian, bukan garis bawah | ✅ | Diperiksa skrip: tidak ada aturan `input/select/textarea` yang hanya memakai `border-bottom` |
| Ikon dikenal | ✅ | `IconSystemTest` (5 tes): glyph dari Lucide, tanpa emoji |
| Jumlah kolom mínimo | ✅ | Formulir utama 3–6 kolom. `register` 9 kendali tetapi dipecah tiga langkah, dan tiap langkah kini punya judul terlihat ("Data diri", "Akun dan kata sandi", "Alamat dan persetujuan") — dijaga `DarkThemeCalmTest::judul_setiap_langkah_pendaftaran_terlihat` |
| Formulir satu kolom | ✅ | `.stack`, `.auth-form`, `.bk-co-panel` satu kolom; dua kolom hanya untuk pasangan tanggal |
| Kolom pencarian | ✅ | `UiDefaultsTest::kolom pencarian memakai type search` + `SearchExperienceTest` |
| CTA utama menonjol | ✅ | Satu `.btn` utama per layar; sisanya `secondary`. Diperiksa manual per view |
| CTA akurat & terjangkau | ✅ | Semua `.btn`/`.bk-co-link` ≥ 44 px; `ResponsiveLayoutTest::kendali sentuh` |
| Kartu bisa diklik | ✅ | `OrderPageAppearanceTest::seluruh kartu pesanan bisa diklik`; kartu katalog lewat tautan gambar + nama |
| Tautan terlihat bisa diklik | ✅ | Garis bawah `text-decoration` (bukan `border-bottom`) di semua tautan isi |
| 5 elemen terpenting menonjol | ✅ | Hero → kartu utama → daftar → aside; urutan diperiksa per halaman |
| Kata pendorong aksi | ✅ | `ViewCopyTest` + tinjauan salinan ("Kirim pesanan", "Hapus kata kunci") |
| Jangan berlebihan popup | ✅ | Hanya **2** `<dialog>` di seluruh situs: lembar filter dan dialog tema |
| Teks mudah dipindai | ✅ | Kicker + judul + satu kalimat; paragraf panjang dipendekkan; `text-wrap: pretty` |
| Kurangi langkah | ✅ | Checkout bertahap (3 tab per papan), filter dalam satu lembar |
| "Lainnya" untuk formulir panjang | ✅ | Ada di checkout (kode voucher, ketentuan) dan di `register` lewat tiga langkah |
| Token/toggle untuk daftar panjang | ✅ | `.bk-order-cards` + paginasi; daftar admin memakai kolom antrean |
| 3 pencarian terakhir | ✅ | `SearchExperienceTest` (3 ruang: katalog, pesanan, admin) |
| Saran saat mengetik | ✅ | `GET /cari/saran`, jeda 220 ms, minimal 2 huruf |
| Toleransi salah ketik | ✅ | `SearchText` + `SearchExperienceTest`; `SearchTextTest` (5 tes) |
| Keadaan kosong memberi jalan keluar | ✅ | Tiga cabang di katalog, pesanan, dan admin |
| Filter sesudah pencarian | ✅ | Kata kunci di baris pertama, filter di bawahnya |
| Menulis di mana mencari | ✅ | "Mencari di: …" di tiga kotak pencarian |
| Animasi & rasa hidup | ✅ | GSAP + Lenis lokal, reveal, count-up, tilt, radial, `MotionAssetsTest` |
| Kedalaman ruang & cahaya | ✅ | Bayangan berlapis pada kartu, kaca pada header, gradien hero |
| Respons instan | ✅ | `:active` scale, `data-bk-press`, filter langsung berlaku (admin) |
| Data yang bernyawa | ✅ | Skeleton pemuatan katalog di dasbor, angka progres, lencana notifikasi |
| Gestur | ✅ | Busur radial (sentuh), tarik-tutup lembar, tilt kartu |
| Loading animation untuk teks | ✅ | Skeleton baris pada pratinjau katalog, `is-loading` pada tombol kirim |
| Batasi gulir | ✅ | Aside lengket dengan gulir sendiri; lembar filter `85dvh` |
| Mask/penuntun isian | ✅ | `inputmode`, `autocomplete`, `placeholder` "Contoh: …" (`FormPlaceholderTest`) |
| Sapaan manusiawi | ✅ | "kamu", `UiDefaultsTest::sapaan seragam kamu` |
| Potong kata kerja mubazir | ✅ | Salinan diperiksa; tidak ada "Silakan klik di sini" |
| Prioritas & sorotan informasi | ✅ | Harga, status, tenggat memakai bobot berbeda |
| Mudah ditekan & dijangkau | ✅ | Sasaran 44 px, aksi utama di kolom kanan/bawah |
| Huruf sederhana | ✅ | Plus Jakarta Sans, dihosting sendiri (`UiKitTest`) |
| Saturasi rendah (gelap) | ✅ **baru** | Aksen isi diturunkan ~10%: `--theme-brand #a81f45→#a12648` (69%→62%), `--theme-brand-strong #c12f57→#ba365a` (61%→55%), teks aksen `#f2a1b4→#eea5b6`, `--theme-danger-ink→#fbb7be`, `--theme-warning-ink→#eac483`. Lightness tetap, jadi kontras putih justru naik 6,69→6,83. Dijaga `DarkThemeCalmTest` (4 tes) |
| Akhir pengalaman ditutup rapi | ✅ | Catatan penutup, pita kontak, tombol kirim/akhir yang jelas |
| Beban kognitif | ✅ | Pengelompokan kartu, satu keputusan per layar di checkout |
| Tema gelap utuh | ✅ | `UiKitTest` (30+ tes kontras); bug kartu progres dasbor diperbaiki |
| Konsistensi antar-halaman | ✅ | Lebar 1120 px, radius 22/26, garis `#ecdcd6` di etalase, pesanan, checkout, dasbor |

## Yang masih terbuka

1. **Verifikasi visual 👁.** Spasi, pemenggalan judul, dan animasi hanya bisa
   dipastikan dengan mata. Rencana: seluruh laman admin diselesaikan dulu, baru
   halaman diperiksa berurutan sekali jalan, lalu diperbaiki satu per satu.
2. **Keputusan pemilik atas warna aksen** boleh berubah lagi setelah dilihat;
   nilai sekarang hanya turun 10%, jadi mudah dikembalikan.

Sudah ditutup:

- ~~`register` 9 kendali~~ → dipecah tiga langkah yang kini berjudul.
- ~~Saturasi aksen mode gelap~~ → diturunkan 10% dengan kontras teruji.


## Panel admin (putaran 57)

Admin dikerjakan setelah halaman lain dinyatakan aman. Pemeriksaan awal:
15 halaman, 1 `<h1>` per halaman, **nol** `<dialog>` (semua lipatan memakai
`<details>`), semua `type="number"` sudah ber-`inputmode`, dan semua isian
kosong punya `placeholder` "Contoh: …" — jadi tidak ada yang perlu ditambah di
sana. Yang ditemukan justru tiga ketidakkonsistenan diam-diam:

| Temuan | Akibat | Perbaikan |
| --- | --- | --- |
| Radius ditulis sebagai angka lepas (8/10/11/12/14/18/24 px) padahal token `--adm-r-*` ada | Tombol dan kolom isian dua piksel berbeda, tidak pernah benar-benar sebangun | 77 nilai ditokenkan; `--fc-radius` ikut 14 px |
| 131 `font-size` lepas (`.75rem` 9×, `.82rem` 3×, `.78rem` 3×, …) | Skala 12–17 px tidak pernah dipakai habis | Semua ke token; skala bertambah `--adm-fs-xl` (20 px) dan `--adm-fs-2xl` (24 px) |
| 53 heksa terang di aturan keadaan (chip status, tahap, hitungan) | Di tema gelap chip tetap krem dan menyala; tinta `#7b1f37`/`#6b4b55` nyaris hilang di atas kartu hitam | Semua ke token `--adm-*`; 10 pasangan warna diuji 4,5:1 di dua tema |
| Tombol aksi baris 38 px, chip saran 32 px | Hanya nyaman untuk kursor | `@media (pointer: coarse)` menaikkan semuanya ke 44 px |
| Judul kartu pesanan bukan tautan | Satu-satunya jalan masuk: tombol kecil di kanan bawah | `h2` kartu menaut ke detail; kartu **tidak** ditutup tautan teregang karena chip tugas punya alamat sendiri |
| Sidebar ponsel hanya bisa ditutup lewat tombol | Tidak ada gerak yang wajar untuk menutup panel kiri | Geser ke kiri: panel mengikuti jari, lepas 35% lebar atau 60 px cepat, mati saat `prefers-reduced-motion` |

Yang **sengaja tidak diubah**:

- Tombol simpan di dalam lipatan (`Simpan nama`, `Simpan warna`) tetap gaya
  hantu. Enam tombol wine solid berderet di satu kartu akan mengaburkan mana
  aksi utama halaman.
- Dua sistem tombol (`.btn` warisan katalog dan `.adm-btn`) tetap ada, tetapi
  keduanya digayakan oleh satu aturan yang sama (`.adm-btn, .adm-app .btn`),
  jadi tampil identik. Mengganti markup 40+ tombol hanya menambah risiko tanpa
  perubahan yang terlihat.
- `border-radius` 4 px dan 6 px yang tersisa dipakai cincin fokus dan kotak
  centang kecil; radius besar di elemen sekecil itu justru terlihat aneh.

Penjaga baru: `AdminPolishTest` (10 tes), `TypographyScaleTest` (skala admin
diperluas).


## Kontras: audit menyeluruh (putaran 58)

Pemicu: tangkapan layar dasbor admin di mode gelap. Warnanya diukur piksel per
piksel, lalu dicocokkan dengan token yang ada:

| Elemen | Warna di tangkapan | Kontras | Sekarang |
| --- | --- | --- | --- |
| Nomor pesanan (UUID) | `#4c3943` | **1,5:1** | `.adm-ref` → `--adm-ink-2`, 8,4:1, dipotong 16 karakter + `title` |
| Angka "1" di Perlu tindakanmu | `#f2a1b4` sendirian di barisnya | 8,2:1 tapi salah peran | `--adm-ink` (14,3:1) dan sebaris dengan kalimatnya |
| Catatan batas konfirmasi | `#d0b9c0` | 6,9:1 | `--adm-ink-2`, 8,4:1 |
| Tiga baris "0 unit" | tampil walau kosong | — | disaring; bila kosong muncul satu kalimat |

Tiga akar masalahnya:

1. `.adm-attention__text` memakai `display: grid`, jadi teks inline
   `<strong>1</strong> unit menunggu konfirmasi` pecah menjadi dua item grid —
   angka menggantung sendirian di baris pertama. Diperbaiki dengan pembungkus
   `.adm-attention__line`.
2. Nomor pesanan adalah penanda, bukan petunjuk; ia dicetak dengan tinta paling
   samar sekaligus 36 karakter. Sekarang tinta jelas + dipotong.
3. Baris berangka nol tidak memberi informasi apa pun; tiga baris "0 unit"
   membuat mata memindai tiga baris untuk menyimpulkan "tidak ada apa-apa".

Audit menyeluruh berikutnya menemukan dua lagi di luar dasbor:

- bintang penilaian kosong memakai `--theme-line` (**2,0:1**) → `--theme-ink-lt`
  dengan opasitas 55% (3,06:1, memenuhi 3:1 untuk grafik);
- harga add-on memakai `--theme-brand-strong` sebagai tinta (3,5:1 di gelap) →
  `--bk-wine` (8,5:1).

Penjaga baru `ContrastAuditTest` (8 tes) membaca token langsung dari CSS:
setiap token yang dipakai sebagai `color:` wajib lolos 4,5:1 di **kedua** tema,
garis dan tint tidak boleh dipakai sebagai tinta, dan info penting dasbor
dikunci ke tinta jelas. Ini yang seharusnya menangkap kasus `--adm-line` sebagai
warna teks tanpa perlu ada yang melihat layar.

Panduan yang dipakai: `modern-web-guidance` → `color` (4,5:1 teks, 3:1 grafik,
`prefers-contrast`, mode kontras paksa). Ditambahkan juga pemetaan token ke
warna sistem pada `@media (forced-colors: active)`.

## Riwayat commit putaran 57 (pencarian & rapian)

`d55b114` pencarian pelanggan · `7148df5` pencarian admin · `42ff0cf` checkout ·
`a30481f` halaman pesanan · `6dfaa28` perbaikan tes · `e265e27` `SearchText` ·
`f5c6655` lembar filter + dasbor · `518bcca` spasi ponsel · `dc92440` temuan
modern-web · `65e9011` skill + `@supports` · `96c1146` pemenggalan teks · `7eb9f09` judul langkah + saturasi gelap · lalu admin: `d07c32f` kartu/radius/sentuh, `33d3e27` warna keadaan, `c06879a` skala tipe + geser sidebar · `89597d6` kontras dasbor + `ContrastAuditTest`.

## Dasbor: tata letak ulang + redesain (putaran 59)

**Masalahnya bukan kurang data.** `DashboardController@admin` sudah mengirim 30
hari arus kas, pemasukan/pengeluaran hari & bulan, antrean dua arah, tenggat
terdekat, stok terpakai, acara hari ini, voucher aktif, dan notifikasi belum
dibaca. Yang salah adalah **bentuk halamannya**: tujuh kartu besar bertumpuk,
masing-masing selebar layar, dengan satu kartu berisi satu angka. Admin harus
menggulir tiga layar untuk menjawab dua pertanyaan yang selalu muncul saat panel
dibuka — "hari ini uangnya bagaimana" dan "apa yang harus kukerjakan sekarang".

### Bentuk baru: lima blok, satu layar pembuka

| # | Blok | Isi | Tinggi kira-kira |
|---|---|---|---|
| 1 | Kepala | sapaan, tanggal, tombol Buku kas + jumlah unit menunggu | 88 px |
| 2 | Petak metrik (4) | uang masuk, pengeluaran, selisih, stok terpakai — semuanya tautan | 118 px |
| 3 | Grafik ‖ antrean | arus kas 30 hari + ringkasan ‖ "Perlu tindakanmu" yang bisa disaring | ± 330 px |
| 4 | Hari ini ‖ menunggu pelanggan | tiga angka kegiatan hari ini ‖ tiga antrean milik pelanggan | ± 170 px |
| 5 | Pesanan terbaru ‖ pintasan | lima pesanan ‖ buku kas, jadwal, voucher, notifikasi + catatan mode uji | ± 200 px |

Yang dihapus: kartu "Uang hari ini" selebar setengah layar (angka pindah ke petak
metrik, rincian tetap ada di buku kas), kartu busur setengah lingkaran raksasa
(busur diperkecil ke 56 px di dalam petak stok), dan tiga kartu angka yang
mengulang isi antrean.

### Yang membuatnya terasa hidup, bukan berdenyut

1. **Sakelar rentang 7/14/30 hari + sorot batang** (pulau React yang sudah ada;
   markup Blade tetap jadi tampilan dasar bila satu pustaka gagal dimuat).
2. **Chip saring antrean**: setiap jenis tugas punya chip berisi jumlahnya.
   Menyorot chip menandai barisnya, menekannya menyembunyikan baris lain,
   menekan lagi (atau `Escape`) mengembalikan semua. Status dibacakan lewat
   `role="status"`, jadi perubahan tidak hanya terlihat.
3. **Garis tren 30 hari** di tiap petak metrik, digambar di server (SVG
   polyline) lalu dianimasikan sekali saat masuk layar. Petak selisih memakai
   skala bertanda supaya hari minus tidak menempel di dasar grafik.
4. **Angka berjalan** (`countUp`) untuk semua nilai rupiah dan persen, hanya bila
   GSAP tersedia dan pengguna tidak meminta gerak dikurangi.
5. **Kartu menempel**: antrean tugas tetap terlihat saat halaman digulir, jadi
   tugas berikutnya bisa ditekan tanpa kembali ke atas.

Tidak ada popup baru, tidak ada fitur bisnis baru, dan tidak ada permintaan
jaringan tambahan: 30 hari arus kas tetap satu atribut `data-adm-days`.

### Berkas

| Berkas | Perubahan |
|---|---|
| `resources/views/roles/admin/dashboard.blade.php` | disusun ulang; angka turunan dihitung di `@php`, bukan kueri baru |
| `public/css/berkah-dashboard.css` | **baru** — hanya dimuat dasbor; token `--adm-*`, container query, forced-colors |
| `public/js/adm-dashboard.js` | tambah penyaring antrean; countUp berlaku untuk semua petak |

`berkah-admin.css` tidak disentuh, jadi halaman admin lain tidak ikut berubah dan
tidak ada halaman yang mengunduh CSS yang tidak dipakainya.

### Kontrak lama yang tetap dijaga

- Teks & rute: `Uang hari ini`, `Pengeluaran`, `Selisih hari ini`,
  `admin.rental.cashbook.index`, `Grafik batang arus kas tujuh hari`,
  `Lihat angka tiap hari`, `<caption class="bk-sr-only">`, `adm-bars`,
  `adm-gauge`, `--arc:{{ $pemakaianPersen }}`, `{{ $papanKeluar }} dari {{ $stokTotal }}`,
  `Pemakaian stok hari ini`, `Hari ini`, `adm-today`,
  `admin.rental.schedule.daily-sheet`, `papan dipakai acara`,
  `Menunggu pelanggan`, `batas konfirmasi terdekat … WIB`, `menunggu sejak`,
  `Tidak ada unit yang menunggu persetujuan pelanggan saat ini.`
- Markup yang dikunci tes: `class="adm-ref adm-block"` + `Str::limit($refPenuh, 16, '…')`,
  `<span class="adm-attention__line">`, `fn (array $baris) => $baris['count'] > 0`,
  `@forelse($menungguPelanggan as $baris)`, `adm-grid adm-grid--2`
  (tanpa `adm-grid--split`), `data-adm-nilai`, `data-adm-persen`,
  `data-adm-days='@json($arusBulanan)'`.
- Urutan skrip dasbor (React → ReactDOM → htm → SplitText → skrip dasbor, semua
  `defer`, tanpa CDN) tidak berubah.

### Pemeriksaan yang dijalankan di sandbox

`node /tmp/wasm-php/... php-wasm.js /tmp/phpstub/run.php` →
**357 lulus, 0 gagal, 354 dilewati** (sama dengan sebelum perubahan; yang
dilewati tetap tes yang butuh aplikasi/DB). Blade diubah ke PHP lalu
`php -l` → tanpa galat sintaks; `node --check public/js/adm-dashboard.js` → bersih.

### Yang harus dilihat mata di mesin pengguna

1. `php artisan serve` → masuk sebagai admin → buka dasbor.
2. Tema **terang** dan **gelap**: petak metrik, garis tren, chip aktif, dan
   sorotan baris harus tetap terbaca (chip aktif memakai `--adm-wine-soft`).
3. Jendela 360 px: petak jadi satu kolom, antrean tidak menempel lagi, chip
   naik ke 44 px (perangkat sentuh).
4. Papan ketik: `Tab` ke chip → baris tersorot; `Enter` menyaring; `Escape`
   mengembalikan semua; fokus tetap terlihat (`outline` 3 px).
5. Aktifkan "kurangi gerak" di sistem: tidak ada angka berjalan, garis tren
   langsung tampil, tidak ada pergeseran kartu saat disorot.
6. Mode kontras paksa (Windows): batas petak, batas segmen bilah, dan chip
   memakai warna sistem; tidak ada informasi yang hanya bergantung pada warna.
7. Gulir: antrean tugas menempel di kanan sampai baris grafik selesai.

## Dasbor: penyesuaian ponsel & tablet (putaran 60)

Tangkapan layar pengguna menunjukkan masalahnya jelas: di 375 px keempat petak
metrik turun menjadi satu kolom, jadi layar pertama hanya memuat tiga angka —
antrean, grafik, dan "Hari ini" baru muncul setelah menggulir jauh. Tata letak
desktop memang sudah rapi; yang belum adalah versi sempitnya.

### Yang berubah

| Masalah di ponsel | Perbaikan |
|---|---|
| 4 petak menumpuk 1 kolom (≈ 560 px tinggi) | tetap **2×2**; tinggi petak turun ke ± 96 px, garis tren 46 × 18 px |
| Urutan mengikuti desktop | di ≤ 820 px wadah dua-kolom dibuka (`display: contents`) dan blok diurutkan ulang: **antrean tugas → grafik → Hari ini → menunggu pelanggan → pesanan → pintasan** |
| Kartu penuh padding 18 px | 13 px + radius `--adm-r-md`; jarak antarb lok 12 px |
| Busur stok 56 px memakan tempat | busur disembunyikan di ≤ 520 px; angka persen + "x dari y" papan tetap tampil |
| "Hari ini" jadi 3 kartu bertumpuk | tetap **3 kolom**; hanya petunjuk panjang ("Buka lembar serah terima…") yang disembunyikan |
| Catatan petak panjang | kalimat dipendekkan: "Belum ada pemasukan kemarin", "Belum ada papan aktif" |
| Kalimat penjelas di kepala 2 baris | klausa "— pantau unit sewa…" disembunyikan di ≤ 520 px; tanggal tetap |
| Grafik 132 px | 104 px di ponsel |
| Sasaran sentuh | chip 44 px (sudah), ditambah baris pintasan/pesanan/petak "Hari ini" ≥ 44 px di `pointer: coarse` |

Ambang ditentukan lebar **wadah** (`@container dash`), bukan lebar jendela:
dengan sidebar 252 px, laptop 1024 px hanya menyisakan ± 712 px isi — pada
kondisi itu dasbor ikut memakai tumpukan satu kolom supaya antrean tidak
menyempit jadi 245 px.

Tidak ada data yang dihapus demi ruang: yang dipangkas hanya pengulangan
petunjuk dan padding. Angka, tautan, dan aksi tetap sama di semua lebar.

### Perlu dilihat di mesin pengguna

1. Ponsel 375 px: empat petak terlihat tanpa menggulir, "Perlu tindakanmu"
   muncul tepat setelahnya, "Hari ini" tiga angka sejajar.
2. Tablet potret 768 px: satu kolom rapi dengan urutan yang sama.
3. Laptop 1024 px dan desktop 1440 px: kembali dua kolom (grafik + antrean).
4. Perangkat sentuh: chip saring, baris pintasan, dan petak "Hari ini" minimal
   44 px; tidak ada yang perlu ditekan dua kali.

## Dasbor: gulir bergerak & HUD pantau (putaran 61)

Permintaannya jelas: halaman terasa datar dan "mati" saat digulir. Yang
ditambahkan bukan hiasan acak, tetapi tiga lapisan gerak yang semuanya
dijalankan mesin yang sama — **CSS Scroll-Driven Animations** — sehingga
tidak ada pendengar `scroll`, tidak ada `requestAnimationFrame` baru, dan
tidak ada pustaka tambahan. Polanya mengikuti **Modern Web Guidance**
(`parallax-scroll-effects`, `scrollytelling`, `scroll-entry-exit-effects`).

### Tiga lapisan

| Lapisan | Perilaku | Biaya |
|---|---|---|
| **Aurora** `.dash-atmos` | tiga bulatan gradien di belakang dasbor; mengapung pelan (24 s) dan bergeser dengan kecepatan berbeda selama 640 px pertama gulir | `position:absolute` + `z-index:-1`, `pointer-events:none`, `contain:paint`; hanya `translate`/`opacity` |
| **Kedalaman petak** | petak metrik dan kepala halaman mundur 12–26 px sambil memudar saat keluar layar (`view(block)`, `animation-range: exit`) | satu animasi kompositor per elemen; tidak menyentuh tata letak |
| **HUD pantau** `.dash-hud` | begitu petak metrik lewat, bilah ringkasan (masuk, keluar, tugas, serah terima, kembali + tombol "Buka tugas") menempel di bawah topbar; lepas lagi saat akhir dasbor terlihat | `position:fixed` di luar alur, `IntersectionObserver` (dua pengamat), tanpa animasi per frame |

### Kenapa HUD, bukan `position: sticky` panjang

Bagian yang "dipin" sejati (satu bagian tertahan di layar sementara isinya
berganti) tidak dipakai di dasbor: tiap petak di sini adalah data hidup yang
harus tetap bisa digulir, dan pin akan menahan antrean kerja di balik layar
tinggi pada ponsel. Yang dipertahankan justru inti manfaatnya — angka penting
tetap terbaca sementara pengguna menelusuri grafik dan pesanan — lewat HUD
yang menempel dan otomatis lepas. Antrean di kanan tetap memakai `sticky`
seperti sebelumnya.

### Rincian yang menentukan

- **Gerbang dukungan**: `@supports ((animation-timeline: scroll()) and (animation-range: 0% 100%))` dan `… view() … exit` — kunci `animation-range` wajib ikut diperiksa karena peramban yang mendukung `animation-timeline` belum tentu mendukung `animation-range`; tanpa itu animasi akan berjalan dengan rentang salah.
- **Aurora tanpa fallback JS**: ia murni dekoratif (`aria-hidden`), jadi di peramban lama ia diam di tempat — halaman tetap utuh, tidak ada skrip pemadam yang perlu dijalankan.
- **`animation-timeline` ditulis setelah** shorthand `animation` pada setiap blok, sesuai urutan yang diminta panduan (kalau dibalik, shorthand akan mengembalikannya ke `auto`).
- **Sorot grafik**: wadah `.adm-bars` kini membawa `data-sorot`; saat satu hari disorot, batang lain meredup ke `opacity:.34` sementara hari terpilih tetap penuh lewat `:has(.adm-bars__hit[data-aktif="true"])`. Tanpa ini, semua batang ikut meredup dan sorotan justru hilang.
- **Reveal dipercepat** dari 420 ms → 260 ms dengan jeda 40 ms; dasbor dibuka puluhan kali sehari.
- **Tanpa transform pada induk elemen fixed**: `.dash-board` hanya memakai `isolation: isolate` (bukan `filter`), jadi `.dash-hud` benar-benar menempel pada viewport.
- **`prefers-reduced-motion: reduce`** mematikan aurora, geser garis tren, dan animasi kepala/petak; HUD tetap muncul tetapi tanpa transisi geser.
- **HUD tak terlihat pembaca layar & tak masuk urutan Tab** (`aria-hidden`, CTA `tabindex="-1"`) karena angkanya hanya salinan kartu di atas; `data-lenis-prevent` menjaga daftar HUD tetap bisa digeser mendatar di perangkat sentuh.

### Perlu dilihat di mesin pengguna

1. Gulir dasbor dari atas: aurora bergeser pelan, petak metrik mundur halus, lalu HUD muncul menempel di bawah topbar.
2. Sorot satu batang grafik: batang lain meredup, hari terpilih tetap penuh, keterangan di bawah berganti.
3. HUD hilang sendiri saat dasar dasbor terlihat; tidak ada lompatan tata letak.
4. Ponsel: HUD tetap satu baris dan bisa digeser mendatar; tanpa geser berlebih.
5. Aktifkan "kurangi gerak" di sistem: tidak ada aurora bergerak, tidak ada geser; isi tetap lengkap.
6. Peramban tanpa scroll-driven animation (mis. Firefox lama): halaman tampil normal, hanya tanpa gerak.
