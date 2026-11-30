# Putaran 57 — Pencarian yang jujur dan konsisten

## Yang berubah

**Pencarian etalase (`/`) dan daftar pesanan pelanggan (`/pesanan`)** kini punya satu
komponen yang sama (`.bk-search`):

- **3 pencarian terakhir** tersimpan di perangkat (`localStorage`, kunci
  `bk-search-recent:<ruang>`), ditampilkan saat kotak pencarian difokuskan dalam keadaan
  kosong. Tiga, bukan sepuluh: daftar panjang justru menambah beban.
- **Saran saat mengetik**, jeda 220 ms, minimal 2 huruf, lewat `GET /cari/saran`.
  Panah atas/bawah, Enter memilih, Escape menutup — bisa dipakai tanpa mouse.
- **Toleransi salah ketik.** `ucapa` tetap menemukan "Papan Ucapan Bunga". Koreksi hanya
  dilakukan bila hasil persis **0**, dan hasilnya diberitahukan terang-terangan
  ("Menampilkan hasil untuk …"), bukan diam-diam.
- **Cakupan ditulis, bukan ditebak.** Di bawah kotak tertulis *"Mencari di: nama papan dan
  kategori. Tanggal hanya menyaring ketersediaan."* dan untuk pesanan *"Mencari di:
  pesananmu sendiri…"*.
- **Keadaan kosong memberi jalan keluar.** Kata kunci → hapus kata kunci / lihat semua /
  tanya admin. Tanggal → hapus filter tanggal. Katalog kosong → tanya ketersediaan.
  Pesanan: kata kunci → hapus kata kunci / lihat katalog; status → lihat semua.
- **Filter sesudah pencarian.** Kata kunci dan kategori berada di baris pertama; tanggal
  di bawahnya.

## Berkas

| Berkas | Isi |
| --- | --- |
| `app/Support/SearchText.php` (baru) | `normalisasi()`, `jarak()`, `toleransi()`, `cocok()`, `koreksi()` |
| `app/Http/Controllers/SearchSuggestionController.php` (baru) | endpoint saran, `Cache-Control: private, no-store`, throttle 60/menit |
| `public/js/berkah-search.js` (baru) | riwayat, saran, papan tombol; tanpa `innerHTML` |
| `public/css/berkah-experience.css` | blok `.bk-search*` |
| `public/css/berkah-theme.css` | override mode gelap memakai `--theme-*` |
| `RentalCatalogController`, `RentalOrderController` | pencarian + `$koreksi` |
| `catalog/index.blade.php`, `rental/index.blade.php` | komponen, notice koreksi, keadaan kosong |

## Batas yang dijaga

- Saran pesanan **hanya** milik pengguna yang sedang masuk; tamu dan pelanggan lain
  menerima daftar kosong (ada tesnya).
- Papan nonaktif tidak pernah muncul di saran maupun hasil.
- Tanpa `innerHTML`: teks saran selalu masuk sebagai teks.
- Tidak ada `npm install` / `npm run build`; aset tetap berkas statis.

## Uji

Tes baru:

- `tests/Unit/SearchTextTest.php` — normalisasi, koreksi satu huruf, penolakan kata yang
  terlalu pendek/jauh, pencocokan potongan kata.
- `tests/Feature/SearchExperienceTest.php` — saran katalog hanya papan aktif, koreksi
  ditawarkan saat 0 hasil, saran pesanan tidak bocor ke pelanggan lain/tamu, halaman
  terkoreksi menyebut hasilnya, keadaan kosong menyebut jalan keluar dan cakupan, skrip
  dimuat dan membatasi tiga riwayat.

Diperbarui: `RentalCustomerSearchTest` mengikuti teks keadaan kosong yang baru.

Tambahan untuk admin di `SearchExperienceTest`: saran admin hanya terbuka untuk admin
(tamu dan pelanggan kosong), saran mengenali referensi/nama penerima/nama pelanggan,
serta keadaan kosong admin menyebut cakupan dan menawarkan jalan keluar.

## Pencarian laman admin

- Cakupan ketiga `/cari/saran?scope=admin` — **hanya** untuk `role=admin`; tamu dan
  pelanggan menerima daftar kosong, bukan kebocoran atau pesan galat yang menandakan
  data itu ada. Saran mencakup nomor referensi, nama/telepon pelanggan, nama penerima,
  dan nama papan — sama persis dengan yang dicocokkan daftar pesanan.
- Kolom `#adm-order-q` mendapat panel saran bergaya admin (`.adm-suggest*`), tiga
  pencarian terakhir, dan papan tombol panah/Enter/Escape. Semua warna memakai token
  `--adm-*`, jadi tema gelap ikut meredup tanpa aturan ganda.
- Di bawah kolom tertulis cakupannya: *"Mencari di: nomor referensi, nama atau telepon
  pelanggan, nama penerima, dan nama papan."*
- Keadaan kosong daftar admin kini tiga cabang, bukan satu kalimat umum: kata kunci
  (dengan tombol **Hapus kata kunci** yang mempertahankan filter lain), filter
  status/tanggal (**Longgarkan filter**), dan daftar yang memang belum berisi apa pun
  (**Buka katalog**).

## Rapian tampilan checkout

Permintaan pengguna: **rapikan tampilannya saja** — jadi tidak ada kolom, langkah,
nama isian, atau perilaku yang diubah. Semua di `public/css/berkah-experience.css`,
satu blok bertanda "Rapian tampilan checkout".

1. **`[hidden]` benar-benar menyembunyikan.** `.btn` dan `.bk-co-link` menetapkan
   `display:inline-flex`, yang mengalahkan aturan bawaan peramban untuk atribut
   `hidden`. Akibatnya "Salin detail dari unit sebelumnya" dan "Pakai tanggal yang
   sama" tampil sebelum waktunya — tombol yang belum berfungsi, tepat di tengah
   formulir. Sekarang `.bk-co [hidden]` dan `.checkout-form [hidden]` disembunyikan,
   dan JavaScript tetap bisa memunculkannya karena ia melepas atributnya.
2. **Satu geometri kartu.** Radius 26/24/22/20 → 22 untuk semua kartu; jarak antar
   kartu 14/16 → 16; padding memakai satu `clamp()` yang sama. Tepi kartu kini
   sebaris.
3. **Kolom isian seragam.** Semua isian teks, pilihan, dan tanggal setinggi 48 px,
   radius 12 px, selebar kolomnya. Dua tanggal dalam satu baris kini benar-benar
   mengisi setengah baris masing-masing. Kolom jumlah item tambahan sengaja tetap
   76 px — angka tunggal yang melebar penuh terlihat seperti formulir baru.
4. **Tombol utama tidak menggantung.** Tombol kirim selalu selebar kartu kesiapan
   (dulu menyempit 260 px di layar lebar), dan di ponsel tombol Lanjut/Kembali
   melebar penuh dengan **Lanjut di atas** agar terjangkau jempol.
5. **Tinggi kartu kemajuan** tidak lagi menyisakan 6 px kosong di bawah langkah
   tahapan.

## Belum selesai di putaran ini

- Halaman masuk: sudah diperiksa, kolom isiannya sudah kotak ber-radius dan satu
  kolom — tidak ada yang perlu diganti.
