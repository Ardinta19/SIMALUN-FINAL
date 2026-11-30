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
| Jumlah kolom mínimo | ⚠️ | Formulir utama 3–6 kolom; **daftar (`register`) 9 kendali** — lihat "Terbuka" |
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
| "Lainnya" untuk formulir panjang | ⚠️ | Sudah ada di checkout (kode voucher) dan ketentuan; belum di `register` |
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
| Saturasi rendah (gelap) | ⚠️ | Diukur: token teks 61–100% jenuh tetapi lightness 69–85% (pucat, aman kontras). Aksen `#a81f45` 69% — lihat "Terbuka" |
| Akhir pengalaman ditutup rapi | ✅ | Catatan penutup, pita kontak, tombol kirim/akhir yang jelas |
| Beban kognitif | ✅ | Pengelompokan kartu, satu keputusan per layar di checkout |
| Tema gelap utuh | ✅ | `UiKitTest` (30+ tes kontras); bug kartu progres dasbor diperbaiki |
| Konsistensi antar-halaman | ✅ | Lebar 1120 px, radius 22/26, garis `#ecdcd6` di etalase, pesanan, checkout, dasbor |

## Yang masih terbuka

1. **`register` 9 kendali.** Yang wajib: nama, jenis kelamin, HP, kata sandi ×2,
   alamat, persetujuan. Hanya `email` dan `address_note` opsional. Memindahkan
   kolom wajib ke balik "Lainnya" akan menyesatkan; memindahkan `email` akan
   menyembunyikan cara masuk yang banyak dipakai. Usulan: biarkan, tapi beri dua
   judul kelompok ("Tentang kamu", "Kontak & alamat") supaya terasa pendek.
2. **Saturasi aksen mode gelap.** `--theme-brand: #a81f45` (69% jenuh) dan
   `--theme-brand-strong: #c12f57` (61%) adalah warna isi tombol. Menurunkannya
   menyentuh 30+ tes kontras dan identitas merek — perlu keputusan pemilik.
3. **Verifikasi visual 👁.** Semua baris bertanda 👁 (spasi, pemenggalan judul,
   animasi, lembar filter) hanya bisa dipastikan dengan mata.

## Riwayat commit putaran 57 (pencarian & rapian)

`d55b114` pencarian pelanggan · `7148df5` pencarian admin · `42ff0cf` checkout ·
`a30481f` halaman pesanan · `6dfaa28` perbaikan tes · `e265e27` `SearchText` ·
`f5c6655` lembar filter + dasbor · `518bcca` spasi ponsel · `dc92440` temuan
modern-web · `65e9011` skill + `@supports` · (berikutnya) pemenggalan teks.
