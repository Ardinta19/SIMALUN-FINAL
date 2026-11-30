# AUDIT 58 — Konsistensi lintas halaman (putaran 62)

Permintaannya: periksa **semua** halaman (guest, auth, customer, pemesanan/checkout,
admin), jaga konsistensi tipografi, spasi, dan pengalaman; jangan ada detail yang
terlewat. Dokumen ini mencatat apa yang diperiksa, apa yang **rusak dan sudah
diperbaiki** pada putaran ini, dan apa yang memang sudah ada sebelumnya sehingga
tidak perlu dikerjakan ulang.

Semua temuan di bawah berasal dari kode dan dari tiga tangkapan layar dasbor
admin 375 px yang dikirim pengguna.

---

## 1. Temuan yang diperbaiki putaran ini

### 1.1 CTA utama tidak terbaca — bug lintas **seluruh** panel admin

Tangkapan layar memperlihatkan tombol wine dengan label yang nyaris hilang
(hanya bayangan lebih gelap di atas wine). Penyebabnya bukan warna tombol,
melainkan **pertarungan kekhususan CSS**:

```css
.adm-app a       { color: var(--adm-link); } /* (0,1,1) */
.adm-btn         { color: #fff; }            /* (0,1,0) — selalu kalah */
```

Setiap `<a class="adm-btn">` — yaitu hampir semua aksi utama di panel
(“1 unit menunggu”, “Simpan”, “Tambah transaksi”, …) — mewarisi warna tautan
wine, lalu dicat di atas latar wine. Kontras efektifnya ± 1,1 : 1. Tautan lompat
`.adm-skip` kena bug yang sama, sehingga pengguna papan ketik pun tidak melihat
tombol “Langsung ke isi”.

Perbaikan: semua varian tombol berbasis tautan dinyatakan ulang pada kekhususan
yang lebih tinggi (`.adm-app a.adm-btn`, `--ghost`, `--quiet`, `.adm-skip`),
lengkap dengan komentar alasannya. Dikunci tes baru di `AdminSurfaceTest`.

### 1.2 Label tombol dan chip patah baris

- `.adm-btn` belum punya `white-space`, sehingga label panjang (“1 unit
  menunggu”) terpotong/pecah di ponsel. Kini satu baris + rata tengah.
- `.adm-chip` pecah menjadi **tiga** baris di petak stok (“1 / dari / 6”).
  Kini `white-space: nowrap`.
- Label petak “PAPAN SEDANG KELUAR” tidak muat satu baris pada 144 px; teksnya
  dipendekkan menjadi “Papan keluar” dan jarak huruf dirapatkan di ≤ 520 px.
  (“Selisih hari ini” tetap, sekarang muat satu baris.)

### 1.3 HUD pantau di ponsel terlalu sesak

Lima angka + tombol dalam 375 px membuat teks terpotong di tengah kata dan
tombol “Buka tugas” mendesak tepi kanan. Kini di ≤ 700 px:

- hanya tiga angka yang **butuh tindakan** yang tampil — Tugas, Serah, Kembali;
  uang masuk/keluar sudah terbaca di petak tepat di atasnya;
- latar HUD dibuat pekat (sebelumnya 92 % tembus pandang sehingga angka kartu
  di belakangnya ikut terbaca samar);
- tinggi baris minimum 44 px, label 12 px (`--adm-fs-2xs`), tanpa gulir
  mendatar sehingga tidak ada kata yang terpotong;
- label “Serah terima” → “Serah” khusus di HUD (angkanya sama).

### 1.4 Topbar ponsel menembus pandang

Kartu yang menggulir di bawah topbar sempat terbaca samar di belakang remah
roti, membuat layar terlihat kotor. Di ≤ 560 px latar topbar dibuat 97 % pekat.

### 1.5 Aksi utama mengambil ruang yang ia butuhkan

Di ≤ 560 px dua tombol kepala halaman dipaksa 44 % : 44 %. Sekarang tombol
`--primary` mengambil sisa baris dan tombol pendamping menyusut — label panjang
tetap utuh, hierarki tetap jelas.

### 1.6 Keterangan yang mengulang hal yang sudah jelas

“Tekan nama antrean untuk menyaring daftar.” disembunyikan di ≤ 520 px: chip-nya
sudah berbentuk tombol dan sudah bertanda `aria-pressed`.

### 1.7 Petak tidak lagi memudar berlebihan

Animasi keluar petak metrik diturunkan (`opacity` .8 → .92, geser 12 → 8 px) dan
kepala halaman .5 → .62, supaya kartu yang masih separuh terlihat di bawah
topbar tidak tampak “mati”.

---

## 2. Yang sudah ada dan tidak perlu diulang

Diperiksa dengan membaca kode, bukan dengan asumsi. Daftar ini menjawab butir
checklist pengguna satu per satu.

| Butir | Kondisi | Bukti |
|---|---|---|
| 3 pencarian terakhir | ada, `localStorage`, muncul saat kotak kosong | `public/js/berkah-search.js` (kunci `bk-search-recent:`), `berkah-admin.js` §9 |
| Saran saat mengetik | ada, per cakupan (katalog / pesanan / admin), dengan batas hak akses | `SearchSuggestionController`, atribut `data-bk-search-*` di katalog, pesanan, admin |
| Memaklumi salah ketik | ada: panel menampilkan “Mungkin maksudmu: …”, halaman menampilkan kalimat koreksi + hasil | `SearchText::koreksi()`; `catalog/index.blade.php` |
| Hasil kosong diberi jalan keluar | ada: saran tanggal, “Hapus filter tanggal”, tautan tanya admin | `catalog/index.blade.php` baris 95–106 |
| Menunjukkan di mana pencarian bekerja | ada: “Mencari di: nama papan dan kategori …” di bawah kotak | `catalog/index.blade.php`, `rental/index.blade.php` |
| Filter setelah pencarian | ada, chip filter menyusul hasil/urutan | `berkah-controls.css` `.bk-filter*` |
| Kartu bisa diklik | ada, seluruh kartu dibungkus tautan + `:focus-visible` | `.adm-app a.adm-card`, `a.dash-kpi` |
| Keadaan memuat | ada, tombol berubah `is-loading` dengan cincin berputar | `berkah-admin.js`, `.adm-btn.is-loading` |
| Input mask / pemandu isian | ada: `inputmode`, `pattern`, batas panjang pada telepon & OTP | 40 titik pemakaian di view |
| Formulir satu kolom | ada, semua form admin & checkout satu kolom di ≤ 700 px | `berkah-admin.css` §23, `berkah-controls.css` |
| Kotak, bukan garis bawah | ada, seluruh isian memakai kotak radius `--adm-r-sm` | `berkah-controls.css` |
| Ikon dikenal | satu set ikon internal (`_icon`), tanpa emoji acak | `layouts/component/_icon.blade.php` |
| Warna gelap tidak terlalu pekat | saturasi aksen mode gelap sudah diturunkan ±10 % | `berkah-theme.css`, `DarkThemeCalmTest` |
| Hormat “kurangi gerak” | 10 dari 13 berkas CSS punya `prefers-reduced-motion`; dasbor mematikan aurora & geser | `AdminDashboardLayoutTest` |
| Kontras teks | ada tes pasangan warna otomatis | `ContrastAuditTest` |
| Tombol besar & mudah dijangkau | ≥ 44 px pada `pointer: coarse`; aksi utama di kepala/aksi bawah | `berkah-admin.css`, `AdminDashboardLayoutTest` |

Catatan jujur: butir “add other option to avoid very long forms” hanya berlaku
pada formulir panjang yang benar-benar ada (mis. status penanganan di detail
pesanan sudah punya pilihan “Lainnya / perlu penanganan manual”). Katalog,
checkout, dan voucher tidak punya daftar pilihan sepanjang itu, jadi tidak
ditambahkan pilihan buatan.

---

## 3. Yang belum bisa dibuktikan dari sini

1. Rasa gerak dan gulir di perangkat nyata (Lenis + scroll-driven animation).
2. Kontras hasil render di peramban pengguna, termasuk mode gelap.
3. Perilaku papan ketik maya saat fokus ke isian di ponsel (viewport menyusut).

Skrip suite di sandbox: **364 lulus, 0 gagal, 354 dilewati**. Yang dilewati
adalah tes yang butuh basis data/aplikasi penuh (`App\Models\*` tidak tersedia di
sandbox) — bukan tes yang gagal.

---

## 4. Urutan yang disarankan berikutnya

1. **Telusuri 15 halaman admin satu per satu** dengan pratinjau statis +
   pemilih lebar (375 / 768 / penuh) dan tema gelap, seperti putaran ini.
2. **Customer + checkout**: satu putaran khusus konsistensi (spasi, radius,
   hierarki tombol, keadaan kosong).
3. **Guest + auth**: halaman masuk/daftar/lupa sandi — satu putaran.
4. Baru kembali ke penambahan gerak/fisika yang lebih berani di panel admin,
   karena tanpa tata letak yang rapi gerak hanya menutupi masalah.

---

## 5. Putaran 63 — penyempurnaan dasbor (halaman ini dituntaskan lebih dulu)

Permintaan berikutnya: naikkan level **dasbor** sampai tidak ada detail yang
terlewat, baru pindah ke guest+auth, customer+checkout, lalu kembali ke admin.
Bagian ini mencatat detail yang ditutup pada putaran tersebut.

### 5.1 CTA menyebut tindakan, bukan keadaan

Sebelumnya: “1 unit menunggu”. Itu status — admin masih harus menebak apa yang
terjadi setelah ditekan. Sekarang: **“Tangani 1 unit”**, dan saat antrean kosong
tombolnya berbunyi **“Cek antrean pesanan”** (tidak pernah “Tangani 0 unit”).

### 5.2 Satu kalimat, satu rentang

Baris bantuan di bawah grafik menyebut total **tujuh hari** lalu “hari terbaik”
yang dihitung dari **30 hari** — dua rentang dalam satu kalimat, dan totalnya pun
sudah terbaca di grafik serta label aksesibilitasnya. Kini tinggal satu kalimat:
“Hari terbaik 30 hari: 18/11 · Rp 1.600.000”, dan hilang sama sekali bila belum
ada pemasukan.

### 5.3 Catatan hanya muncul saat relevan

“Pembatalan karena penjual mencakup seluruh riwayat…” dulu selalu tampil,
termasuk saat tidak ada satu pun pembatalan. Sekarang dirender hanya bila baris
`seller_cancelled` memang ada (`$adaBatalPenjual`).

### 5.4 Keadaan “semua beres” punya jalan keluar

Kartu antrean yang kosong dulu hanya berisi satu kalimat. Sekarang ditutup
tombol “Lihat semua pesanan”, supaya halaman tidak berhenti di situ.

### 5.5 Penutup halaman yang solid

Catatan “Mode pengujian” mendapat baris penutup: tautan **“Buka panduan admin”**.
Dasbor adalah halaman terakhir yang dibaca sebelum panel ditutup; baris terakhir
sebaiknya memberi jalan keluar, bukan hanya peringatan.

### 5.6 Cahaya mengikuti kursor (kedalaman ruang)

Empat petak metrik mendapat sorot radial tipis yang mengikuti penunjuk
(`--mx`/`--my`, satu pembaruan per bingkai lewat `requestAnimationFrame`).
Hanya `opacity` yang dianimasikan; di perangkat sentuh dan saat “kurangi gerak”
aktif efek ini dimatikan seluruhnya. Ini satu-satunya sorot di halaman — angka
tetap raja.

### 5.7 Ponsel: empat pintasan jadi 2 × 2

Empat pintasan bertumpuk memakan ± 200 px hanya untuk tautan pendek. Dua kolom
memangkas separuhnya tanpa menyembunyikan tujuan; keterangan kecil di bawah
judul tetap tampil (ia membawa angka seperti “1 belum dibaca”), dipangkas satu
baris dengan elipsis.

### 5.8 Umpan balik tekan di semua kartu

`.dash-queue__link`, `.dash-jump`, `.dash-order`, `.dash-today__cell`, dan chip
saring kini menyusut sedikit saat ditekan — satu-satunya tanda “tekanan diterima”
di perangkat sentuh, karena hover tidak pernah muncul di sana. Semua transfor-
masi dimatikan pada `prefers-reduced-motion`.

### 5.9 Rincian kecil yang ditutup

| Detail | Sebelum | Sesudah |
|---|---|---|
| Grafik interaktif (React) | wadah `.adm-bars` tanpa peran/nama | `role="group"` + “Grafik arus kas 7 hari, 7 batang” yang ikut berubah saat rentang diganti |
| Label tombol | bisa patah dua baris | satu baris (`nowrap`); varian `--block` tetap boleh membungkus |
| Chip | “1 / dari / 6” tiga baris | satu baris |
| HUD ≤ 345 px | tiga angka + tombol berdesakan | “Serah” dilepas lebih dulu (angkanya ada di kartu “Hari ini”) |
| Aurora tema gelap | wine terang = kabut neon | opasitas 0,30 / 0,22 / 0,18 |
| Label “Papan sedang keluar” | dua baris | “Papan keluar”, satu baris |

### 5.10 Yang sengaia **tidak** diubah

- Urutan blok dan ambang `@container` (820/640/520) hasil putaran sebelumnya.
- Tidak ada kueri baru di view; semua angka tetap dari pengendali.
- Tidak ada popup baru, tidak ada skeleton palsu: grafik tetap dirender server
  sehingga isinya tidak pernah kosong saat JavaScript lambat.

Suite sandbox setelah putaran ini: **365 lulus, 0 gagal, 354 dilewati**.
