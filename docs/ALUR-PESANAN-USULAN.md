# Usulan Alur Pesanan — satu keadaan, satu tombol, satu bahasa

Dokumen diskusi (belum dikerjakan). Tujuannya menjawab satu pertanyaan: **kenapa
pelanggan dan admin masih harus menebak, dan bagaimana menghilangkannya tanpa
menambah layar baru.**

Status: usulan putaran 54, **dikerjakan putaran 56**. Ditulis setelah menelusuri
kode, bukan tangkapan layar.

Bagian 2, 3.1–3.5, dan 7.7 sudah menjadi kode. Bagian 3.3 (urutan bagian diubah
di DOM) **belum** dikerjakan: urutan halaman unit masih seperti dulu, karena
memindahkan blok di DOM memerlukan pemecahan halaman menjadi partial yang lebih
besar dan itu belum diuji di lingkungan tanpa basis data. Yang sudah berubah:
blok "Langkah berikutnya" sekarang satu blok `UnitJourney`, bukan rantai `@if`
2.900 karakter.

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
| 1 | `status = cancelled` | none | "Dibatalkan" (+ bukti terlambat / pesan ulang bila masih boleh) |
| 2 | `status = pending` | **admin** | "Konfirmasi unit" |
| 3 | ongkos wajib & **belum ditawar** | **admin** | "Kirim penawaran ongkos" |
| 4 | ongkos sudah ditawar, belum disetujui | **customer** | "Setujui ongkos" |
| 5 | ada pratinjau berstatus `pending` | **customer** | "Tinjau pratinjau desain" |
| 6 | desain belum ada / revisi & `progress = waiting` | **admin** | "Unggah pratinjau desain" / "Unggah pratinjau revisi" |
| 7 | bukti pembayaran ditolak | **customer** | "Kirim ulang bukti bayar" |
| 8 | ada bukti menunggu pemeriksaan | **admin** | "Verifikasi bukti bayar" |
| 9 | tagihan belum tertutup & masih boleh kirim | **customer** | "Kirim bukti bayar" (sisa + DP minimal di kalimat sebab) |
| 10 | `progress = waiting` & desain disetujui | **admin** | "Mulai pengerjaan" |
| 11 | `progress = production` | **admin** | "Tandai siap diserahkan" |
| 12 | `progress = ready` | **admin** | "Tandai sudah diserahkan" (sebabnya menyebut tagihan bila belum lunas) |
| 13 | `progress = handed_over` | **admin** | "Tandai sudah dikembalikan" (+ "Lewat N hari" & ajakan menghubungi pelanggan) |
| 14 | `progress = returned` | **customer** | "Beri rating" (sekali saja), lalu "Selesai" |

Perubahan dari usulan: **ongkos dipisah menjadi dua baris** (3 dan 4). Usulan
awal menggabungkannya, dan akibatnya unit yang ongkosnya belum ditawar menyuruh
pelanggan "menyetujui" sesuatu yang belum ada — sekaligus menyembunyikan tugas
admin itu dari panel. Pemisahan ini juga membuat panel admin punya tombol yang
benar ("Kirim penawaran ongkos"), bukan tombol mati.

Kelas ini menjadi **satu-satunya** sumber untuk: blok "Langkah berikutnya" di
halaman unit, chip di daftar pesanan (lewat `CustomerActions::chip()`), panel
"Langkah berikutnya" di halaman pesanan admin, label tombol pengerjaan
(`PROGRESS_ACTIONS`), dan kalimat status di pesan WhatsApp
(`RentalWhatsApp::state()`).

Satu hal yang tidak bisa diseragamkan begitu saja: **kata gantinya**. Di halaman
pelanggan, `actor = customer` berarti "Menunggu kamu"; di halaman admin, unit
yang sama berarti "Menunggu pelanggan". Karena itu ada dua peta kosakata
(`VOCABULARY` dan `VOCABULARY_ADMIN`) dengan satu fungsi pemilih
`vocabularyFor($actor, $audiens)`, bukan dua kelas.

Satu keadaan lagi yang perlu disebut terus terang: **dua pihak bisa bergerak
sekaligus**. Unit dengan desain disetujui dan tagihan belum lunas punya dua
langkah yang sama-sama sah — pelanggan membayar, admin mulai mengerjakan
(pengerjaan hanya mensyaratkan desain disetujui). Journey memilih satu (uang,
karena itu yang menahan serah terima) dan panel admin menambahkan satu kalimat:
"Pengerjaan tidak menunggu pelunasan: tombol Mulai pengerjaan di bawah sudah
bisa dipakai sekarang."

Catatan jujur tentang batasnya: daftar pesanan pelanggan **tidak** memanggil
`UnitJourney::for()` per unit. Halaman itu hanya memuat tiga kolom unit (id, nama,
varian) supaya 20 kartu tetap ringan, sedangkan penilaian journey memerlukan
pembayaran, pratinjau, dan tanggal. Karena itu chip daftar memakai angka
`withCount` yang sudah ada (`CustomerActions::chip()`), dengan kosakata dan
urutan yang diambil dari `UnitJourney`. Chip bisa lebih ringkas daripada halaman
unit; ia tidak bisa *berbeda arti*.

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

Hal yang sama berlaku untuk judul: label `fromFacts()` adalah **kalimat kerja**
("Unggah pratinjau desain") karena itu yang dibutuhkan panel admin. Di halaman
pelanggan, `UnitJourney::customerLabel()` mengubahnya menjadi kalimat menunggu
("Menunggu pratinjau desain") — pelanggan tidak pernah disuruh mengerjakan tugas
admin, tetapi aturannya tetap satu.

Satu kata tambahan dipakai **hanya di daftar pesanan**: **Sedang berjalan**.
Chip daftar dihitung dari `withCount` (satu kueri untuk 20 kartu), dan dengan
angka itu saja tidak selalu bisa dibuktikan siapa yang ditunggu — misalnya unit
yang sudah dikonfirmasi, sudah mencicil sebagian, dan belum lunas. Menulis
"Menunggu admin" di situ akan mengulang bug yang sedang diperbaiki; "Sedang
berjalan" selalu benar, dan halaman pesanan menyebut langkah tepatnya.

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

### 3.6 Dua perubahan kecil yang terasa sepanjang hari

**Antrean "hari ini" sebagai panel, bukan pil.** Daftar pesanan admin sekarang
membuka dengan panel `Hari ini`: unit yang harus diserahkan atau diterima
kembali hari ini (atau sudah lewat), urut dari yang paling terlambat, lengkap
dengan tombol cepat "Tandai diserahkan"/"Tandai kembali" **hanya bila** langkah
itu memang sudah boleh ditekan menurut `UnitJourney`. Selebihnya panel menyebut
apa yang masih ditunggu. Tombol cepat untuk unit yang belum lunas justru
menghasilkan galat; itu jenis tombol yang membuat admin berhenti memercayai
tombol.

**Reveal dibatasi delapan kartu.** Animasi masuk dulu memakai jeda bertingkat
sampai 12 kartu (`Math.min(index, 12)` = 780 ms untuk kartu terakhir). Pada daftar
20 pesanan, kartu di bawah terasa "menyusul" jauh setelah halaman selesai
digambar. Sekarang jeda berhenti di kartu kedelapan, dan kartu kesembilan dan
seterusnya muncul tanpa jeda tambahan (`data-adm-reveal-fast`).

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

### 7.3 Ubah tanggal tanpa membatalkan pesanan — **sudah dikerjakan (putaran 57)**

Sekarang jadwal hanya bisa diperbaiki selama `confirmed + waiting + belum ada
pembayaran`. Setelah itu pelanggan harus menghubungi admin, dan satu-satunya
jalan di sistem adalah batal (DP hangus) lalu pesan ulang. Untuk acara yang
bergeser — kejadian biasa — ini mahal.

Usulan: aksi **"Ajukan ubah jadwal"** kapan pun unit belum diserahkan. Ia
membuat tugas admin ("Setujui ubah jadwal"), memeriksa ketersediaan tanggal
baru, dan bila disetujui hanya dua kolom tanggal yang berubah. Nomor pesanan
tetap, riwayat tercatat, dan DP tidak hangus.

**Hasilnya (putaran 57):** tabel `rental_unit_schedule_requests`, tiga aksi
(`requestSchedule`, `approveSchedule`, `rejectSchedule`) plus penarikan oleh
pelanggan, bagian **Ubah jadwal** di halaman unit, blok keputusan di panel
admin, aturan `schedule_decide` di `UnitJourney` (sebelum ongkos), dan antrean
"Ubah jadwal" di dasbor admin. Ketersediaan diperiksa dua kali — saat diajukan
dan saat disetujui. Rincian + cara memeriksa: `docs/AUDIT-59.md` §57.7.

Batasnya tegas dan diuji: setelah papan **diserahkan** (`handed_over`) atau
**kembali** (`returned`), tanggal adalah catatan sejarah. Formulir tidak muncul,
pengendali menolak dengan pesan yang jelas, dan persetujuan yang telanjur
menunggu pun ditolak — supaya ongkos, tagihan, dan laporan bulan itu tetap
cocok. Aturannya tinggal di satu tempat (`RentalOrderUnit::bolehUbahJadwal()`)
sehingga pengendali, bagian halaman, dan navigasi tidak bisa berbeda pendapat.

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

### 7.7 Aturan yang dulu belum tertulis — **sudah diputuskan dan dikerjakan**

| Keadaan | Keputusan | Kode |
|---|---|---|
| Pelanggan minta batal ketika papan sudah dikerjakan | **Boleh** selama `progress = waiting` **atau** `production`. Saat pengerjaan berjalan, DP dipakai menutup bahan dan tenaga; sisanya di atas DP ditindaklanjuti admin. Papan yang sudah `ready`/`handed_over` tidak bisa dibatalkan sendiri — alasannya disebut, bukan "tidak bisa". | `RentalOrderController::cancelByCustomer()`, `rental/unit.blade.php` bagian "Batalkan unit ini" |
| Admin ingin batal karena stok habis | Pengembalian dana **manual**, tetapi tidak boleh tanpa jejak: nominal terverifikasi dicatat di peristiwa pembatalan ("… perlu dikembalikan manual oleh admin"), pelanggan menerima pesan bahwa uangnya akan kembali, dan unit masuk antrean `seller_cancelled`. | `RentalOrderController::cancel()` |
| Acara lewat tetapi papan belum kembali | **Admin menghubungi pelanggan lebih dulu.** Kalimat sebab di panel admin menyebut "Lewat N hari … hubungi pelanggan lebih dulu", dan panelnya menyediakan tautan WhatsApp ke pelanggan. Penutupan otomatis harian tetap berjalan. | `UnitJourney` aturan 13, `admin-next-step.blade.php` |
| Dua pelanggan mengonfirmasi unit terakhir di tanggal sama | **Ya**, panel konfirmasi menyebut sisa unit untuk tanggal itu ("Sisa unit untuk 10/12/2026–11/12/2026: 2 termasuk unit ini"), dihitung lewat `RentalAvailability::minimumAvailable()` — sumber yang sama dengan penjaga konfirmasi. Bila sisanya 0, panel memberi tahu bahwa konfirmasi akan ditolak. | `admin-next-step.blade.php` |
| Seberapa kecil pembayaran pertama boleh | **DP minimal 30% dengan lantai Rp 10.000**, atau lunas sekaligus. Cicilan kedua dan seterusnya bebas. Sebelumnya `amount` hanya `min:1`, sehingga Rp 1 bisa mengunci tanggal. | `App\Support\DepositPolicy`, `RentalPaymentController::store()` |
| Di mana pekerjaan "hari ini" dilihat | Antrean tersendiri (`?status=today` + panel di puncak daftar pesanan), bukan pil ketujuh: penjumlahan pil tidak boleh menghitung unit yang sama dua kali. | `AdminQueues::today()`, `todaySplit()` |

### 7.8 Yang **tidak** saya sarankan

- Menambah status baru di basis data. Lima sumbu sekarang sudah cukup; yang
  kurang adalah penyatuannya, bukan statusnya.
- Wizard bertahap untuk checkout. Satu halaman dengan tab (yang sudah ada) lebih
  cepat; menambah langkah hanya menambah halaman perantara.
- Gamifikasi/poin. Belum ada masalah yang diselesaikannya.

---

## 8. Laman admin: apa yang sudah baik, dan apa yang masih bocor

Diperiksa 22 November 2026 sebelum menyentuh kode, karena pertanyaannya
"laman admin sepertinya juga perlu kita perbaiki ya?". Jawaban singkatnya:
**tidak perlu dirombak.** Daftar pesanan dan dasbor admin sudah lebih matang
daripada sisi pelanggan. Yang tersisa empat hal kecil-tapi-berbahaya, satu di
antaranya bug yang sudah diperbaiki di putaran ini.

### 8.1 Yang sudah baik — jangan diutak-atik tanpa alasan

| Bagian | Bukti |
| --- | --- |
| Antrean kerja di puncak daftar pesanan | 6 pil berurutan sesuai alur, masing-masing berangka dan ber-`title` penjelas; `?status=` yang sama dipakai chip, filter, dan tautan tugas |
| Tugas per kartu pesanan | `adm-tasklist` menyebut 3 tugas teratas dengan jangkar langsung ke bagian yang harus diklik, bukan menyuruh admin mencari |
| Tahap pengerjaan per unit | `adm-stages` di kartu, urut `RentalLabels::PROGRESS_STEPS`, sisanya diringkas "+n tahap lain" |
| Daftar kosong | Tiga keadaan berbeda (kata kunci tidak ketemu / filter terlalu sempit / belum ada pesanan), masing-masing dengan satu tindakan lanjut |
| Pencarian | Kotak saran dari `search.suggest?scope=admin` + kalimat "Mencari di: …" supaya cakupan tidak ditebak |
| Halaman | `paginate(20)` + `withQueryString()` — filter tidak hilang saat pindah halaman |
| Buku kas | Perbandingan periode sebelumnya, tautan "buka periode ini", unduh CSV periode terpilih |
| Jejak audit | Filter kata kunci, aktor, modul, dan rentang tanggal; rentang terbalik ditukar otomatis dan diberi tahu; dikelompokkan per hari WIB |
| Menu | `AdminNav` satu sumber untuk sidebar, bilah bawah, dan lembar "Lainnya" |

### 8.2 Bug yang ditemukan dan sudah diperbaiki

Pengingat "Mode pengujian" masih dicetak **tanpa penjaga `config('app.pilot_mode')`**
di tiga tempat, padahal dasbor, panduan, dan sidebar sudah dijaga:

1. `rental/admin.blade.php` — catatan di atas antrean ("Pemesanan dan pembayaran belum lengkap");
2. `roles/admin/profile.blade.php` — lencana "Mode pengujian" di bawah nama admin;
3. `layouts/guest.blade.php` — footer halaman masuk/daftar ("Mode pengujian — belum untuk transaksi nyata").

Akibatnya, di hari pemilik mematikan mode uji, sebagian layar tetap bilang
"jangan untuk transaksi nyata" — dan itu justru membuat pemilik ragu memakai
sistem yang sudah siap. Tes `DevCopyLeakageTest` tidak menangkapnya karena
daftar kalimat terlarangnya hanya berisi dua frasa ("jangan kirim pembayaran
nyata", "masih dalam pengujian"); ketiga teks di atas memakai kata lain.
Sekarang daftarnya ditambah "mode pengujian", "belum untuk transaksi nyata",
dan "mode uji coba", dan ketiga view sudah dijaga.

### 8.3 Risiko paling senyap: penjadwal yang mati

Tiga perintah (`rental:expire-confirmations`, `rental:expire-payments`,
`rental:remind`) hanya berjalan bila `php artisan schedule:work` hidup. Di
mesin pemilik itu satu terminal terpisah yang ikut tertutup saat laptop
restart. Kalau mati, tidak ada layar yang berubah: konfirmasi kedaluwarsa tidak
dibatalkan, pelunasan tidak jatuh tempo, pengingat tidak terkirim. Data terlihat
normal padahal sudah salah — persis jenis kegagalan yang paling mahal.

Usulan (kecil, ±40 baris): tiap perintah menulis `Cache::put('rental:denyut:<nama>', now(), 3600)`.
Dasbor menampilkan satu kartu "Otomatis" berisi tiga baris + waktu terakhir;
bila lebih dari 10 menit, berubah merah dengan satu kalimat: "Penjadwal tidak
berjalan — buka terminal lalu jalankan `php artisan schedule:work`". Tanpa
tabel baru, tanpa cron baru.

### 8.4 Verifikasi berbayar satu per satu

Sekarang memeriksa 8 bukti bayar = 8 kali buka halaman detail, 8 kali isi
formulir. Untuk toko yang menerima 5–15 pesanan sehari, ini biaya waktu paling
nyata di panel admin.

Usulan: kotak centang per unit pada daftar "Bukti pembayaran", bilah lengket
"Verifikasi 7 terpilih", lalu satu aksi server yang **tetap memvalidasi per
unit** (kunci baris, cek status `pending`, cek tenggat, cek tinjauan manual) dan
melaporkan hasil per butir: "6 diverifikasi, 1 dilewati — batas waktu lewat".
Aturan yang tidak boleh dilanggar: **tidak boleh semua-atau-tidak-sama-sekali**;
satu unit gagal tidak membatalkan yang lain. Ini juga alasan tidak memakai satu
`<form>` besar (rute dan validasi tiap aksi berbeda).

### 8.5 Angka "menunggu tindakan" dihitung dua kali

`AdminQueues::counts()` menghitung 6 antrean untuk daftar pesanan;
`DashboardController` menghitung ulang aturan yang sama dengan tangan (13
penghitung). Hari ini hasilnya cocok karena kuerinya disalin persis — tetapi
aturan yang sama kini hidup di dua berkas, dan satu penyuntingan di salah
satunya cukup untuk membuat dasbor bilang 5 sementara chip bilang 7. Admin yang
melihat dua angka berbeda akan berhenti percaya pada keduanya.

Dua langkah kecil:
1. Dasbor memakai `AdminQueues::counts()` untuk enam angka yang sama.
2. Judul "{{ n }} hal menunggu tindakanmu" dihitung **per unit unik**, bukan
   jumlah keenam pil — satu unit bisa masuk "Menunggu konfirmasi" dan "Perlu
   ongkos" sekaligus, jadi penjumlahan pil selalu lebih besar daripada jumlah
   unit. Tulis: "9 tugas pada 7 unit".

### 8.6 Halaman detail: koreksi dugaan saya

Saya sempat menulis bahwa halaman detail belum punya panel "langkah
berikutnya". **Itu keliru** — `resources/views/rental/admin-next-step.blade.php`
sudah dipakai di puncak setiap kartu unit (baris 99 `admin-detail.blade.php`,
sejak putaran 43), lengkap dengan satu kalimat keadaan, satu tombol utama, dan
alasan bila tombol belum bisa dipakai. Yang belum ada hanyalah penyatuannya
dengan `UnitJourney` (§3), supaya admin dan pelanggan membaca aturan yang
identik. Jadi butir ini turun dari "perlu dibuat" menjadi "perlu disamakan".

### 8.7 Sisa soal kelancaran

`data-adm-reveal` memberi jeda 65 ms per kartu. Dengan 20 kartu, kartu terakhir
baru muncul 1,3 detik setelah halaman siap — di daftar panjang ini terasa
seperti halaman yang berat, padahal bukan. Usulan: jeda hanya untuk 8 kartu
pertama, sisanya langsung tampil. Ini tidak bisa saya ukur dari sini (tidak ada
peramban di sandbox); yang bisa dipastikan hanya bahwa penyebab terukur
sebelumnya — kaca, blur, dan `will-change` — sudah dibuang.

### 8.8 Urutan yang saya sarankan

| # | Pekerjaan | Alasan | Status |
| --- | --- | --- | --- |
| 1 | Penjaga mode uji (3 view + tes) | pengingat uji tidak boleh muncul setelah mode uji dimatikan | selesai §8.2 |
| 2 | Denyut penjadwal + kartu "Tugas otomatis" | mencegah data salah tanpa gejala | selesai §8.10 |
| 3 | Verifikasi massal | memotong waktu harian paling besar | selesai §8.11 |
| 4 | Satu sumber angka + judul "9 tugas pada 7 unit" | menjaga kepercayaan pada angka | selesai §8.12 |
| 5 | Menyamakan panel "langkah berikutnya" dengan `UnitJourney` | menyambung P3 sisi pelanggan | menunggu P3 |
| 6 | Jeda reveal maksimal 8 kartu | sisa kelancaran daftar panjang | belum |

Butir 2 dan 4 tidak mengubah data uji sama sekali; butir 3 mengubah data
(status pembayaran) sehingga sebaiknya dikerjakan setelah pemilik setuju.

### 8.9 Antrean kerja: judul, jalan kembali, dan urutan yang menyesuaikan pekerjaan

Dikerjakan putaran ini. Keluhannya dua: pil antrean tidak punya judul atau
penjelasan, dan untuk menemukan pekerjaan berikutnya admin harus menggulir atau
menggeser bilah.

Yang berubah di `rental/admin.blade.php` + `berkah-admin.css`:

1. **Judul yang benar-benar judul.** Sebelumnya hanya label 10 px bergaya
   *eyebrow* ("ANTREAN KERJA") — terbaca sebagai hiasan, bukan keterangan.
   Sekarang `<h2>Antrean kerja</h2>` 15 px tebal, penanda "sesuai alur" di
   sebelahnya, lalu satu kalimat: *"Angka di kanan tiap pil adalah jumlah unit
   yang menunggu di tahap itu. Pilih satu pil untuk menyaring daftar di bawah,
   lalu **Semua pesanan** untuk kembali. Tahap yang kosong diletakkan paling
   belakang, jadi pil pertama selalu langkah berikutnya."*
2. **Pil "Semua pesanan" di paling kiri.** Dulu tidak ada jalan kembali ke
   daftar penuh selain menghapus filter di baris lain; pil ini sekarang aktif
   saat tidak ada penyaring status.
3. **Urutan menyesuaikan pekerjaan.** Pil yang masih berisi pekerjaan tampil
   lebih dulu, **tetap dalam urutan alur** (konfirmasi → desain → ongkos →
   pembayaran → tinjau → lewat kembali). Karena urutannya alur, pil pertama
   yang berisi pekerjaan *adalah* langkah berikutnya — dan diberi penanda
   "mulai di sini" dengan cincin wine. Pil berangka nol pindah ke belakang
   setelah pemisah tipis berlabel "Kosong saat ini".
4. **Bilah menempel (≥ 900 px).** Saat daftar digulir, baris pil menempel di
   bawah topbar (`top: calc(var(--adm-topbar) + 8px)`), jadi berpindah tahap
   tidak perlu menggulir ke atas. Permukaannya padat (`--adm-cream`), **bukan
   kaca** — `backdrop-filter` di permukaan yang selalu terlihat justru penyebab
   panel terasa tersendat (§53 AUDIT-59).

Keputusan desain yang perlu diketahui: karena urutannya bergeser, posisi pil
tidak lagi 100% tetap antar kunjungan. Ini disengaja — pemilik memintanya —
dan risikonya ditekan dengan tiga hal: hanya pil kosong yang pindah, urutan
antar-pil berisi tidak berubah, dan setiap pil tetap punya nama yang sama.
Kalau ternyata mengganggu, alternatifnya: pil kosong disembunyikan total di
balik tautan "3 tahap kosong". Belum dikerjakan karena menyembunyikan angka nol
juga menghilangkan kepastian "tidak ada yang menunggu di sini".

Layar sempit (< 900 px) tetap memakai bilah bergulir horizontal seperti
sebelumnya, tetapi sekarang pil berisi pekerjaan ada di depan, jadi yang
penting tidak lagi tersembunyi di kanan.

Dijaga oleh `tests/Feature/AdminQueueHeaderTest.php` (4 tes, 23 pernyataan):
judul + kalimat penjelas, pil "Semua pesanan", pemisahan pil kosong + penanda
"mulai di sini", serta gaya judul dan bilah menempel yang tidak memakai kaca
dan tidak menurunkan teks di bawah 12 px.

### 8.10 Tugas otomatis: bukti bahwa penjadwal hidup

Lima perintah berjalan sendiri hanya bila `php artisan schedule:work` (atau
cron) menyala: `rental:expire-confirmations`, `rental:expire-payments`,
`rental:remind`, `rental:close-events`, `rental:prune-notifications`. Kalau
penjadwal mati, **tidak ada satu pun layar yang berubah** — konfirmasi
kedaluwarsa tidak dibatalkan, pelunasan tidak jatuh tempo, pengingat tidak
terkirim, unit lewat tanggal tidak ditutup. Data terlihat normal padahal sudah
tertinggal.

Yang sekarang ada:

1. `App\Support\ScheduleHeartbeat` — lima tugas dengan label, penjelasan,
   jadwal, dan toleransi (10 menit untuk tugas tiap menit, 20 menit untuk
   pengingat 5 menit, 26 jam untuk tugas harian). Denyut ditulis ke cache
   (bukan tabel) sesudah pekerjaan selesai lewat `record()`; bila pekerjaan
   melempar galat, denyut **tetap** ditulis beserta pesannya lalu galat
   diteruskan ke penjadwal.
2. Keempat perintah di `routes/console.php` dan `PruneNotifications` memakai
   `ScheduleHeartbeat::record('<nama>', …)`, jadi "terakhir jalan" berarti
   "pekerjaan selesai", bukan "perintah sempat dipanggil".
3. Dasbor menampilkan kartu **Tugas otomatis** (`5/5 berjalan`) dengan umur
   tiap tugas dalam bahasa manusia — "baru saja", "12 menit lalu", "2 hari
   lalu" — plus keadaan yang juga terbaca pembaca layar (bukan warna saja).
4. Bila ada yang terlambat/gagal/belum pernah jalan, muncul pita peringatan di
   puncak dasbor: tugas mana, terakhir kapan, dan **apa yang harus dijalankan**
   (`php artisan schedule:work`), dengan tautan ke panduan.
5. Panduan admin mendapat bagian `#penjadwal`: cara menjalankan di terminal,
   cara memasang Task Scheduler Windows (`schtasks … /sc minute /mo 1`), dan
   `php artisan schedule:list` untuk memeriksa jadwal. Daftar tugas di tabel
   panduan dibaca dari kelas yang sama, jadi tidak bisa basi.

**Diagnosis dua sebab.** Kalau *semua* tugas diam, yang mati adalah penjadwalnya
(`schedule:work` ditutup, cron hilang, atau aplikasi dalam mode maintenance).
Kalau hanya satu tugas diam sementara yang lain hidup, tugas itu sendiri yang
bermasalah — termasuk kasus kunci `withoutOverlapping` yang tertinggal setelah
proses mati di tengah jalan. Karena itu setiap jadwal di `routes/console.php`
memakai batas kunci eksplisit (5/10/30 menit), bukan bawaan Laravel 1440 menit
yang bisa membungkam satu tugas sehari penuh. Dasbor membedakan kedua sebab ini
di judul pitanya, supaya admin tidak disuruh memeriksa hal yang salah.

Keputusan teknis: cache, bukan tabel. Isinya memang sementara (48 jam); kalau
cache dibersihkan, yang hilang hanya riwayat "terakhir jalan" — bukan data
pesanan. Toleransi sengaja lebih longgar daripada jadwal supaya satu putaran
yang meleset karena server sibuk tidak langsung memerahkan dasbor.

### 8.11 Verifikasi bukti bayar berkelompok

Panel baru `_payment_bulk.blade.php` di puncak daftar pesanan: 12 bukti tertua
yang menunggu diperiksa, masing-masing dengan kotak centang, nominal, sisa
tagihan, dan umur ("3 jam lalu").

Yang dijaga:

| Aturan | Cara dijaga |
| --- | --- |
| Satu bukti gagal tidak membatalkan yang lain | `verifyMany()` memanggil `verifyOne()` per bukti di transaksinya sendiri, menangkap `ValidationException`, lalu menyebut nama + alasan yang dilewati |
| Aturan verifikasi tetap satu | `verifyOne()` memuat kunci baris, batas tagihan, pencatatan kas, pelepasan peninjauan manual, dan notifikasi; `verify()` (tombol tunggal) dan `verifyMany()` memakai fungsi yang sama |
| Baris yang pasti gagal tidak bisa dicentang | `payableAmount()` dan `verifiedNetMap()` dihitung sejak awal; selisihnya tertulis, dan kotak centangnya `disabled` dengan alasan |
| Tidak ada 50 kueri untuk 50 baris | `verifiedNetMap()` menghitung sisa tagihan semua unit dalam dua kueri agregat |
| Kiriman kosong ditolak dengan kalimat | `payments` wajib `min:1`, `max:50`, dengan label Indonesia |
| Tanpa JavaScript tetap jujur | Server mencetak "0 bukti dipilih"; skrip hanya menghidupkan penghitung dan tombol "Pilih semua". Server tetap menolak kiriman kosong |

UX-nya memakai pola yang sudah ada di lembar pengembalian (`data-adm-pick`),
sehingga admin tidak perlu mempelajari dua cara memilih. Skrip itu diperluas:
kotak centang dipilih dari jenisnya (bukan `name="units[]"`), satuannya dibaca
dari `data-adm-pick-noun` — "papan" di pengembalian, "bukti" di pembayaran.

### 8.12 Satu definisi angka, dan judul yang membedakan tugas dari unit

Sebelumnya enam angka antrean ada di dua tempat: `AdminQueues::counts()` untuk
pil daftar pesanan, dan 13 penghitung tangan di `DashboardController`. Hari ini
cocok karena kuerinya disalin persis; satu suntingan di salah satunya cukup
untuk membuat dasbor bilang 5 sementara pil bilang 7.

Sekarang `AdminQueues` punya `rules()` (satu definisi per antrean),
`query($kunci)` (satu kueri per antrean), `rule($kunci)` (id + jumlah dari hasil
yang sama, dimemo per permintaan), `counts()` (pil), dan `summary()`:

- `tasks` = jumlah tugas (satu bukti bayar = satu tugas),
- `units` = jumlah **unit unik** di balik tugas itu.

Dasbor memakai `AdminQueues::counts()` untuk keenam angka dan `summary()` untuk
chipnya; `seller_cancelled` (bukan tahap alur, tapi tampil sebagai baris tugas)
ikut dihitung supaya chip tidak lebih kecil daripada isi daftarnya.

Judulnya kini menyebut dua angka karena keduanya benar dan menjelaskan hal
berbeda — satu unit bisa masuk "Menunggu konfirmasi" **dan** "Perlu ongkos":

- daftar pesanan: "**9 tugas pada 7 unit** menunggu tindakanmu";
- dasbor: chip "**9 tugas · 7 unit**".

`AdminQueues::forget()` dipanggil sesudah verifikasi supaya memo tidak bertahan
melewati penulisan data (penting di worker panjang seperti Octane).
