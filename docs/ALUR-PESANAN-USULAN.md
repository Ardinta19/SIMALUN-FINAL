# Usulan Alur Pesanan — satu keadaan, satu tombol, satu bahasa

Dokumen diskusi (belum dikerjakan). Tujuannya menjawab satu pertanyaan: **kenapa
pelanggan dan admin masih harus menebak, dan bagaimana menghilangkannya tanpa
menambah layar baru.**

Status: usulan putaran 54. Ditulis setelah menelusuri kode, bukan tangkapan layar.

---

## 1. Akar masalahnya: lima sumbu yang harus disatukan sendiri oleh pengguna

Satu unit pesanan hari ini punya **lima keadaan yang berjalan sendiri-sendiri**:

| Sumbu | Nilai | Contoh pertanyaan yang muncul |
|---|---|---|
| `status` | `pending` → `confirmed` → `cancelled` | "Sudah dikonfirmasi belum?" |
| `progress` | `waiting` → `production` → `ready` → `handed_over` → `returned` | "Papanku sedang dikerjakan atau belum?" |
| Pembayaran | belum ada · bukti menunggu · terverifikasi · ditolak · tenggat lewat | "Aku masih harus bayar berapa?" |
| Desain | belum ada · menunggu respons · revisi · disetujui · override | "Aku harus setujui desain dulu ya?" |
| Ongkos | tidak perlu · belum ditawar · menunggu persetujuan · disetujui | "Ongkirnya sudah masuk tagihan?" |

Tidak ada satu tempat yang menjawab **"sekarang siapa yang harus bergerak?"**.
Yang ada: `AdminQueues` menyatukan sebagian untuk admin, `CustomerActions`
menyatukan sebagian untuk pelanggan — dan keduanya **tidak** mencakup semua
keadaan. Bukti nyata:

- `CustomerActions::CHIPS` hanya memuat *bukti ditolak*, *ongkos menunggu
  persetujuan*, *desain menunggu tinjauan*. **"Belum bayar" tidak ada**, padahal
  itu tindakan pelanggan yang paling sering.
- Halaman unit pelanggan mencetak satu blok "Langkah berikutnya" yang bisa berisi
  empat paragraf sekaligus tanpa urutan.
- Admin punya enam chip antrean manual; tidak satu pun berbunyi "siap diserahkan
  hari ini" (itu hanya ada di lembar harian).
- Halaman detail pesanan membuka dengan "Rating" dan "Suka publik" yang belum
  berlaku, sebelum unit dan tindakannya.

Akibatnya kosakata berbeda di tiap layar: daftar pesanan memakai nama status,
halaman unit memakai nama progres, notifikasi memakai judul langkah. Pengguna
harus menerjemahkan sendiri.

---

## 2. Usulan inti: satu kelas `UnitJourney`

Satu kelas yang menjawab tiga hal untuk setiap unit, **berurutan dan pasti**:

```
actor   : customer | admin | none
label   : satu kalimat kerja        ("Unggah pratinjau desain")
why     : alasan singkat            ("Pelanggan belum punya pratinjau")
deadline: tenggat terdekat, bila ada
```

Aturan penilaian (berhenti di yang pertama cocok — tidak pernah ada dua jawaban):

| # | Keadaan | actor | Label |
|---|---|---|---|
| 1 | `status = cancelled` | none | "Dibatalkan" (+ tombol lanjutkan/pesan ulang bila masih boleh) |
| 2 | `status = pending` | **admin** | "Konfirmasi unit" |
| 3 | ongkos wajib & belum disetujui pelanggan | **customer** | "Setujui ongkos" |
| 4 | ada pratinjau berstatus `pending` | **customer** | "Tinjau pratinjau desain" |
| 5 | desain belum ada / revisi & `progress = waiting` | **admin** | "Unggah pratinjau desain" |
| 6 | bukti pembayaran ditolak | **customer** | "Kirim ulang bukti" |
| 7 | ada bukti menunggu pemeriksaan | **admin** | "Verifikasi bukti bayar" |
| 8 | tagihan belum tertutup & masih boleh kirim | **customer** | "Kirim bukti bayar · sisa Rp X" |
| 9 | `progress = waiting` & desain disetujui | **admin** | "Mulai pengerjaan" |
| 10 | `progress = production` | **admin** | "Tandai siap diserahkan" |
| 11 | `progress = ready` & lunas | **admin** | "Tandai sudah diserahkan" |
| 12 | `progress = handed_over` (lewat `ends_on`) | **admin** | "Tandai sudah dikembalikan" |
| 13 | `progress = returned` | **customer** | "Beri rating" (sekali saja) |

Kelas ini menjadi **satu-satunya** sumber untuk: isi antrean admin, chip di daftar
pesanan, panel "Langkah berikutnya" di halaman unit, judul notifikasi, dan angka
di dasbor. Tidak ada lagi dua tempat yang bisa berbeda.

---

## 3. Yang berubah di layar

### 3.1 Kosakata pelanggan: siapa yang ditunggu, bukan istilah basis data

Pelanggan tidak perlu tahu `payment_review_hold`. Tiga kata cukup:

| Tampilan | Arti |
|---|---|
| **Menunggu kamu** | ada satu hal yang hanya bisa dilakukan pelanggan |
| **Menunggu admin** | bola di tangan admin; pelanggan tidak perlu berbuat apa pun |
| **Selesai / Dibatalkan** | tidak ada tindakan lagi |

Istilah rinci (menunggu konfirmasi, dalam pengerjaan, …) tetap dipakai — tetapi
sebagai **tahap** ("Tahap 2 dari 5 · Dalam pengerjaan"), bukan sebagai pengganti
jawaban "sekarang siapa".

### 3.2 Satu layar = satu tombol utama

Di halaman unit, blok teratas hanya memuat:

```
[ Menunggu kamu ]  Tahap 1 dari 5 · Menunggu pengerjaan
Tinjau pratinjau desain
Pelanggan belum menyetujui versi 1. Batas respons 24/11/2026 14.00 WIB.
[ Setujui desain ]  [ Minta revisi ]
```

Tombol lain turun jadi tautan sekunder. Sekarang, blok yang sama bisa memuat
empat ajakan sekaligus sehingga tidak ada yang terasa sebagai "langkah".

### 3.3 Bagian yang sedang berlaku ada di atas (dan terbuka)

Halaman unit pelanggan **disusun ulang di server** mengikuti `UnitJourney`:

| Urutan sekarang (tetap) | Urutan usulan |
|---|---|
| Langkah berikutnya (4 paragraf) → Jadwal → Ongkos → Perkembangan → Pembayaran → Desain → Rating | Ringkasan langkah → **bagian yang sedang berlaku** (terbuka) → Jadwal → bagian lain (tertutup) → **Setelah selesai** (rating & suka, hanya saat selesai) |

Penting: urutan diubah **di DOM**, bukan dengan `order` CSS. Kalau hanya CSS,
urutan Tab dan pembaca layar tetap lama — pengguna papan ketik justru tersesat.
Caranya: potong tiap bagian jadi partial, lalu render berurutan dari daftar yang
dihitung `UnitJourney`.

### 3.4 Jangan tampilkan yang belum berlaku

- "Rating pesanan" dan "Suka publik" digabung menjadi satu bagian **Setelah
  selesai** yang **tidak dirender** selama unit belum kembali/dibatalkan.
  Sekarang keduanya muncul di atas unit dengan kalimat "belum bisa".
- Chip status di daftar pesanan memakai `UnitJourney`: satu chip per pesanan
  ("Menunggu kamu · 1 papan"), bukan tiga pil hitungan status.

### 3.5 Admin: satu antrean berurutan, bukan enam chip

`AdminQueues` sekarang enam baris manual: menunggu konfirmasi, perlu desain,
perlu ongkos, bukti pembayaran, tinjau manual, lewat kembali. Usulan: antrean
dihitung dari `UnitJourney` dengan `actor = admin`, **diurut tenggat terdekat**,
dan setiap baris membawa tombol aksinya sendiri:

```
1. Konfirmasi · BK-261130-001 · papan jumbo 1 · batas 24 jam
2. Unggah pratinjau · BK-261130-002 · acara 3 hari lagi
3. Verifikasi bukti · BK-261129-004 · Rp 75.000 · 2 jam lalu
4. Serah terima hari ini · BK-261130-001 · lunas
```

Yang hilang: admin tidak perlu lagi menebak mana yang lebih dulu, dan antrean
"hari ini" (serah terima/kembali) tidak lagi terpisah di lembar harian.

---

## 4. Urutan pengerjaan dan dampaknya

| Tahap | Isi | Dampak | Perkiraan |
|---|---|---|---|
| **P1** | `UnitJourney` + ganti chip daftar pesanan + satu tombol utama di halaman unit | pelanggan selalu tahu harus apa; "belum bayar" akhirnya muncul | 1 putaran |
| **P2** | Susun ulang bagian halaman unit (DOM) + pindahkan Rating/Suka ke "Setelah selesai" | tidak perlu menggulir; halaman pesanan tidak dibuka dengan hal yang belum berlaku | 1 putaran |
| **P3** | Antrean admin tunggal berurutan + notifikasi memakai label yang sama | admin berhenti menebak urutan; satu kosakata di semua kanal | 1 putaran |
| P4 | Payment gateway, ringkasan mingguan, filter katalog di sesi | kenyamanan, bukan kejelasan | nanti |

Semua tahap **tidak menambah tabel dan tidak mengubah data** — hanya cara
membaca keadaan yang sudah ada. Risiko utama bukan teknis, melainkan perubahan
kebiasaan: beberapa label yang sekarang dikenal akan berganti nama.

---

## 5. Yang perlu kamu putuskan sebelum saya mulai

1. **Kosakata "Menunggu kamu / Menunggu admin"** — setuju dipakai menggantikan
   kata status di sisi pelanggan? (Admin tetap memakai istilah rinci.)
2. **DP minimal** — sekarang pelanggan boleh mengirim nominal berapa pun (min
   Rp 1). Kalau nanti ada gateway, aturan DP harus ditetapkan lebih dulu
   (mis. 50%). Mau ditetapkan sekarang atau setelah gateway?
3. **Baris "hari ini" di antrean admin** — perlu ditampilkan sebagai antrean
   tersendiri (serah terima/pengembalian hari ini), atau cukup ditandai di baris
   yang sudah ada?

---

## 6. Catatan performa (untuk pertanyaan "sudah smooth?")

Yang sudah dibuang di putaran 53 adalah penyebab yang **terukur**: `backdrop-filter`
pada bilah sisi/topbar/nav bawah (23 → 3, sisanya hanya modal), `filter: blur()`
pada aura yang beranimasi tanpa henti, dan `will-change` pada setiap kartu reveal.

Angka fps tidak bisa saya ukur dari sini (tidak ada peramban). Dua kandidat sisa
bila masih terasa tersendat:

1. animasi masuk bertahap 65 ms per kartu pada daftar panjang — bisa diganti satu
   fade singkat, atau dimatikan setelah kunjungan pertama;
2. tabel/daftar panjang tanpa batas — bisa memakai pagination yang sudah ada di
   halaman pesanan.

---

## 7. Tambahan di luar P1–P3 (hasil pembacaan kode)

Diurutkan menurut risiko yang ditanggung pemilik usaha, bukan menurut kerapian.

### 7.1 Keandalan: penjadwal yang tidak berjalan = data yang menggantung

Semua pembatalan otomatis dan pengingat bergantung pada **penjadwal Laravel**:

| Perintah | Jadwal | Kalau tidak berjalan |
|---|---|---|
| `rental:expire-confirmations` | tiap menit | unit `pending` tidak pernah batal; tanggal terus ditahan; pelanggan menunggu admin selamanya |
| `rental:expire-payments` | tiap menit | tenggat pelunasan & pengembalian DP tidak diproses |
| `rental:remind` | tiap 5 menit | pengingat bukti, H-1, toleransi, desain, ongkos, kembali tidak terkirim |

Di mesin pengembangan (Windows) penjadwal hampir pasti tidak menyala, dan di
hosting bersama `cron` sering lupa dipasang. Karena kegagalannya **tidak
menimbulkan galat** — situs tetap tampak normal — ini tidak akan ketahuan sampai
ada pelanggan yang menunggu.

Usulan: perintah `php artisan simalun:doctor` yang memeriksa dan mencetak
centang/silang untuk: `storage:link`, folder `storage/app/local` bisa ditulis,
penjadwal pernah berjalan (tabel `schedule_heartbeat` atau entri cache
`rental:remind` terakhir), `APP_ENV`/`APP_DEBUG`, `APP_URL` https, jumlah unit
yang telanjur lewat tenggat, dan tabel migrasi yang belum dijalankan. Hasilnya
juga ditampilkan sebagai satu kartu "Kesehatan sistem" di panel admin.

### 7.2 Pelanggan: umpan balik setelah menekan tombol

Sekarang setelah mengirim bukti/desain, halaman kembali ke atas (`back()`), dan
pesan sukses muncul di paling atas halaman — sementara formulirnya ada di bawah.
Pelanggan tidak melihat konfirmasi tanpa menggulir.

Usulan:
- `back()` diganti `redirect()->to(route(...).'#pembayaran')` (jangkar bagian
  terkait) + `role="status"` berisi "Bukti terkirim. Menunggu verifikasi admin."
- Setelah kembali, **fokus** dipindahkan ke judul bagian itu (`tabindex="-1"`) —
  pengguna papan ketik dan pembaca layar tahu perubahan terjadi di mana.
- Tombol dinonaktifkan saat dikirim (sekarang sudah ada `data-bk-press`, perlu
  dipastikan berlaku untuk unggahan berkas yang lambat).

### 7.3 Ubah tanggal tanpa membatalkan pesanan

Sekarang jadwal hanya bisa diperbaiki selama `confirmed + waiting + belum ada
pembayaran`. Setelah itu pelanggan harus menghubungi admin, dan satu-satunya
jalan di sistem adalah batal (DP hangus) lalu pesan ulang. Untuk acara yang
bergeser — kejadian biasa — ini mahal.

Usulan: aksi **"Ajukan ubah jadwal"** kapan pun unit belum diserahkan. Ia
membuat tugas admin ("Setujui ubah jadwal"), memeriksa ketersediaan tanggal
baru, dan bila disetujui hanya dua kolom tanggal yang berubah. Nomor pesanan
tetap, riwayat tercatat, dan DP tidak hangus.

### 7.4 Admin lapangan: satu lembar kerja, bukan enam layar

Admin mengerjakan hari-H dari ponsel: papan mana yang diantar, mana yang
diambil, mana yang kembali, uang mana yang masuk. Sekarang bahan itu tersebar di
lembar harian, lembar kembali, daftar pesanan, dan buku kas.

Usulan: satu halaman **"Hari ini"** berisi baris per unit dengan tiga kotak
centang yang masing-masing **memetakan ke satu transisi** (siap → diserahkan →
kembali). Mencetak lembar ini sudah ada; yang ditambah adalah *menjalankan*
transisinya dari layar yang sama, tanpa membuka detail.

### 7.5 Riwayat yang satu, bukan empat

Saat ini riwayat tersebar: progres unit, pembayaran, pratinjau desain, penawaran
ongkos — masing-masing di lipatan sendiri. Ketika pelanggan bertanya "kok
tagihanku berubah?", jawabannya ada di tiga tempat.

Usulan: satu daftar **"Riwayat"** berurutan waktu yang menggabungkan keempat
sumber (data sudah ada: `RentalUnitProgressEvent`, `RentalPayment`,
`RentalDesignPreview`, `RentalTransportQuoteEvent`). Bisa dipakai pelanggan
(tanpa catatan internal) dan admin (dengan catatan internal).

### 7.6 Bahasa dan angka: satu glosarium, satu pemformat

- Istilah sekarang bercampur: "papan", "unit", "item", "produk"; "serah
  terima" vs "diserahkan"; "kembali" vs "dikembalikan". Usulan
  `docs/GLOSARIUM.md` berisi istilah baku + padanan yang dilarang, dan satu tes
  yang memeriksa kata terlarang di view.
- Waktu ditulis ulang di puluhan tempat (`->timezone('Asia/Jakarta')->format(...)`).
  Usulan satu helper `Waktu::lokal($carbon)` + aturan baku: **cap waktu disimpan
  UTC, tanggal acara disimpan sebagai tanggal WIB**. Ini mencegah bug tenggat
  yang hanya muncul menjelang tengah malam.

### 7.7 Aturan yang belum tertulis (perlu keputusanmu)

| Keadaan | Sekarang | Perlu diputuskan |
|---|---|---|
| Pelanggan minta batal ketika papan sudah dikerjakan | tidak bisa (tombol hanya saat `waiting`) | boleh atau tidak? siapa menanggung bahan? |
| Admin ingin batal karena stok habis | ada `seller_cancelled` | pengembalian DP otomatis atau manual? |
| Acara lewat tetapi papan belum kembali | `return_overdue` + penutupan otomatis harian | siapa yang menghubungi pelanggan lebih dulu? |
| Dua pelanggan mengonfirmasi unit terakhir di tanggal sama | dicek saat konfirmasi | tampilkan sisa unit di panel konfirmasi? |

### 7.8 Yang **tidak** saya sarankan

- Menambah status baru di basis data. Lima sumbu sekarang sudah cukup; yang
  kurang adalah penyatuannya, bukan statusnya.
- Wizard bertahap untuk checkout. Satu halaman dengan tab (yang sudah ada) lebih
  cepat; menambah langkah hanya menambah halaman perantara.
- Gamifikasi/poin. Belum ada masalah yang diselesaikannya.
