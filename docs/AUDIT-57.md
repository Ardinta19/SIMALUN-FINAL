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
