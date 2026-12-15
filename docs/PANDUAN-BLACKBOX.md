# Panduan black-box Berkah Kreatif — panduan terpadu

## A. Tujuan dan cara membaca dokumen

Dokumen ini adalah daftar pengujian **aplikasi Berkah Kreatif penyewaan papan bunga**, bukan aplikasi laundry lama. Black-box berarti kita menekan tombol seperti pengguna biasa, lalu membandingkan apa yang terjadi dengan **hasil yang diharapkan**. Teks harapan bukan bukti hasil uji.

Satu judul **BB-xx** adalah satu kasus. Baca dari atas: **peran dan laman → prasyarat → langkah → output diharapkan → catatan hasil**. Jika satu kasus memiliki beberapa bagian, semuanya harus sesuai agar kasus itu lulus. Jika tombol/fitur berbeda dengan panduan, jangan menebak: catat apa yang terlihat dan tanyakan.

### Arti istilah
- **Browser/peramban:** aplikasi seperti Chrome, Edge, atau Brave untuk membuka situs.
- **Bilah alamat:** tempat mengetik alamat situs di bagian atas browser; bukan kotak pencarian di dalam situs.
- **Tamu:** belum masuk. **Pelanggan A/B:** dua akun pelanggan uji yang berbeda. **Admin:** akun pengelola khusus uji.
- **Unit:** satu papan dalam pesanan. Satu pesanan dapat memuat beberapa unit. **P1/P2** adalah sebutan untuk pesanan uji pertama/kedua, bukan nomor yang perlu diketik.
- **Prasyarat:** kondisi yang harus ada sebelum mulai. **Output:** apa yang muncul atau berubah setelah tindakan.
- **Lulus:** semua output sesuai. **Gagal:** ada output yang berbeda. **Terhalang:** prasyarat tidak tersedia sehingga tidak bisa diselesaikan. **Belum diuji:** belum dijalankan. Bagian yang terhalang tidak boleh dianggap lulus.

### Catatan status dari percakapan
Penguji menyatakan telah menjalankan seluruh 91 kasus dan hasilnya sesuai. Pernyataan ini belum diverifikasi secara independen; rincian hasil, tanggal, versi aplikasi dan bukti masing-masing kasus masih perlu dilengkapi. Status di lembar panduan berikut tetap kosong sebagai formulir umum, bukan bantahan atau bukti hasil tersebut.

## B. Persiapan aman — baca sebelum mengklik

1. **Database, storage, akun, notifikasi, dan data kas harus khusus uji.** Tanyakan kepada pengelola bila ragu. Jangan menjalankan `migrate:fresh`, menghapus data, menjalankan seeder atau scheduler pada data yang belum dipastikan terisolasi. Pendaftaran, checkout, pembayaran, pembatalan, pengaturan, dan buku kas benar-benar mengubah data.
2. Siapkan **admin uji**, **pelanggan A**, **pelanggan B**, satu produk aktif dengan stok, serta bila ada dua warna aktif. Pakai nama/alamat fiktif. Jangan gunakan data pelanggan sungguhan. Akun Google dan email SMTP untuk uji harus milik atau diizinkan oleh penguji.
3. Siapkan satu gambar desain kecil dan satu gambar bertuliskan **BUKTI UJI — BUKAN TRANSFER**. Jangan melakukan transfer nyata, memotret bukti transfer asli, mengirim WhatsApp sungguhan, atau memakai nomor orang lain.
4. Jalankan server dari folder proyek di PowerShell:

   ```powershell
   php artisan serve
   ```

   Biarkan jendela terminal tetap terbuka. Panduan contoh memakai `http://127.0.0.1:8000`; bila terminal menunjukkan alamat berbeda, gunakan alamat itu dan sesuaikan konfigurasi OAuth. `/login` berarti buka `http://127.0.0.1:8000/login` pada browser; `/` berarti halaman utama.
5. Gunakan profil browser terpisah: satu untuk **A**, satu untuk **Admin**, satu untuk **B**; atau keluar dulu setiap berganti peran. Mode privat bisa menjadi satu sesi tamu. Dua tab pada profil yang sama biasanya berbagi login.
6. Jangan membagikan isi `.env`, kata sandi, kunci, token, email, URL callback/reset lengkap, cookie, bukti transfer, nomor pesanan asli atau tangkapan layar yang belum disensor. Tautan pemulihan bersifat rahasia. Riwayat log email mode `log` juga dapat berisi token.
7. Kredensial yang pernah terkirim ke chat harus dianggap terpapar: cabut Sandi Aplikasi Gmail dan Client Secret lama, siapkan penggantinya secara privat. Kunci aplikasi yang terpapar harus ditangani sebelum produksi; jangan buat kunci baru tanpa memahami dampak pada data terenkripsi. Jangan pakai kredensial uji terpapar untuk produksi.
8. Kasus email nyata memerlukan konfigurasi SMTP yang berfungsi dan akun uji yang dikendalikan penguji. `MAIL_MAILER=log` tidak mengirim email keluar. Tidak perlu membagikan konfigurasi SMTP.
9. Untuk Google (BB-04, BB-05 dan BB-06), aplikasi dan OAuth client uji perlu dikonfigurasi, termasuk redirect URI yang cocok persis dengan alamat browser, misalnya `http://127.0.0.1:8000/auth/google/callback`. Jika Google dalam mode pengujian, tambahkan akun Google uji sebagai pengguna uji bila diperlukan. Akun yang berhasil masuk harus sudah terdaftar dan aktif di aplikasi dengan email Google yang terverifikasi; Google tidak membuat akun baru otomatis. Penautan pertama memerlukan kata sandi akun lokal. Akun yang sudah tertaut dapat masuk Google langsung. Reset kata sandi atau perubahan email profil melepas tautan Google lama; untuk menautkan kembali, email akun Google harus sesuai dan kata sandi lokal diperlukan. Jangan kirim URL callback lengkap atau rahasia.

### Peta halaman yang sering dibuka

| Keperluan | Halaman contoh | Siapa |
| --- | --- | --- |
| Katalog | `/` | Tamu / semua |
| Masuk / daftar | `/login` atau `/masuk`; `/register` atau `/daftar` | Tamu |
| Lupa kata sandi | `/forgot-password`; form baru dibuka melalui tautan privat email | Tamu |
| Keranjang / checkout | `/keranjang`; `/checkout` | Tamu / checkout pelanggan |
| Daftar pesanan | `/sewa` | Pelanggan |
| Panel dan pesanan | `/admin/dashboard`; `/admin/sewa` | Admin |
| Katalog / kas / voucher admin | `/admin/katalog`; `/admin/buku-kas`; `/admin/voucher-sewa` | Admin |
| Alamat / notifikasi | `/customer/addresses`; `/customer/notifications`; `/admin/notifications` | Sesuai peran |

`{produk}`, `{order}`, dan `{unit}` pada beberapa alamat menandakan bagian yang otomatis dibuat aplikasi. **Jangan mengetik tanda kurung tersebut**: pilih produk/pesanan dari daftar untuk membuka halaman yang benar. URL asli pesanan atau tautan email jangan dikirim ke chat.

## C. Cara mencatat hasil

Gunakan [laporan lengkap 91 kasus berbasis catatan](LAPORAN-BLACKBOX-CATATAN-91.docx) bila screenshot tidak diwajibkan, [laporan fungsi inti 18 kasus](LAPORAN-BLACKBOX-INTI.docx) untuk versi ringkas, [laporan lengkap dengan petunjuk Lampiran-BB](LAPORAN-BLACKBOX-LAMPIRAN-BB.docx) untuk melengkapi hasil yang dinyatakan penguji, atau [formulir tabel kosong](LAPORAN-BLACKBOX-TABEL.docx) untuk pengujian baru. [Formulir versi sebelumnya](FORMULIR-HASIL-BLACKBOX.docx) tetap tersedia bagi yang sudah mengisinya. Simpan salinan sebelum mengisi; hasil aktual dan status tetap perlu dicatat setelah pengujian.

Setelah setiap kasus, isi tiga baris **Hasil aktual**, **Status**, dan **Bukti/catatan**. Contoh yang hanya ilustrasi: “BB-12: katalog terbuka, detail dan pencarian sesuai; Lulus; browser Chrome”. Jangan menulis “lulus” hanya karena hasil yang diharapkan tertulis di sini. Bila gagal, catat langkah, pesan yang terlihat dan kondisi awal tanpa rahasia; berhenti sebelum melakukan langkah yang bergantung pada kasus gagal.

Panduan ini menyatukan 91 kasus pemula dan lanjutan. Nomor BB kini berurutan mengikuti kelompok dan urutan kasus. Penomoran berubah dari versi panduan sebelumnya; lihat peta nomor lama ke baru di bagian H jika sudah memiliki catatan lama. Setiap kasus hanya ada satu kali. Hasil yang diharapkan berasal dari pemeriksaan kode dan bukan bukti pengujian browser.

Catat status **setiap bagian** kasus yang memiliki beberapa langkah. Keseluruhan **Gagal** jika ada bagian gagal; jika tidak ada kegagalan tetapi ada bagian terhalang, **Terhalang**; jika ada bagian yang belum dikerjakan dan tidak ada halangan, **Belum diuji**. Hanya jika semua bagian lulus, kasus keseluruhan **Lulus**. Catat kondisi awal dan tindakan terakhir.

P1 dan P2 adalah pesanan uji dari alur utama/pembatalan; P3–P13 adalah pesanan atau unit uji terpisah sesuai tiap prasyarat. C dan D adalah akun sekali pakai, bukan akun pelanggan sebenarnya. Gunakan unit berbeda untuk kasus pembatalan, koreksi atau refund; jangan korbankan P1. Jika data yang diperlukan tidak tersedia, tandai terhalang dan jangan mengubah database langsung. Label dapat berbeda menurut kondisi; catat bila tombol tidak ditemukan.

## D. Peta kelompok dan cara memilih urutan

Mulai dari kelompok 1 lalu kelompok 2 bila ingin mengikuti perjalanan pelanggan dari awal sampai akhir. Kelompok 3–8 adalah skenario tambahan, bukan syarat untuk menganggap P1 selesai; jalankan setelah prasyaratnya siap. Kelompok 9 membutuhkan bantuan pengelola. Kasus individual dapat dipilih lewat tautan di bawah; status masing-masing tetap dicatat pada kasus dan rekap.

| Kelompok | Kasus dalam urutan saran |
| --- | --- |
| 1. Akun dan akses masuk | [BB-01](#bb-01), [BB-02](#bb-02), [BB-03](#bb-03), [BB-04](#bb-04), [BB-05](#bb-05), [BB-06](#bb-06), [BB-07](#bb-07), [BB-08](#bb-08), [BB-09](#bb-09), [BB-10](#bb-10), [BB-11](#bb-11) |
| 2. Alur utama pelanggan sampai selesai | [BB-12](#bb-12), [BB-13](#bb-13), [BB-14](#bb-14), [BB-15](#bb-15), [BB-16](#bb-16), [BB-17](#bb-17), [BB-18](#bb-18), [BB-19](#bb-19), [BB-20](#bb-20), [BB-21](#bb-21), [BB-22](#bb-22), [BB-23](#bb-23), [BB-24](#bb-24), [BB-25](#bb-25), [BB-26](#bb-26), [BB-27](#bb-27), [BB-28](#bb-28) |
| 3. Katalog dan data penawaran admin | [BB-29](#bb-29), [BB-30](#bb-30), [BB-31](#bb-31), [BB-32](#bb-32), [BB-33](#bb-33), [BB-34](#bb-34), [BB-35](#bb-35), [BB-36](#bb-36), [BB-37](#bb-37), [BB-38](#bb-38), [BB-39](#bb-39), [BB-40](#bb-40), [BB-41](#bb-41), [BB-42](#bb-42), [BB-43](#bb-43) |
| 4. Profil dan alamat | [BB-44](#bb-44), [BB-45](#bb-45), [BB-46](#bb-46), [BB-47](#bb-47), [BB-48](#bb-48), [BB-49](#bb-49), [BB-50](#bb-50), [BB-51](#bb-51), [BB-52](#bb-52) |
| 5. Perubahan unit, desain, jadwal, pembatalan dan pengembalian | [BB-53](#bb-53), [BB-54](#bb-54), [BB-55](#bb-55), [BB-56](#bb-56), [BB-57](#bb-57), [BB-58](#bb-58), [BB-59](#bb-59), [BB-60](#bb-60), [BB-61](#bb-61), [BB-62](#bb-62), [BB-63](#bb-63), [BB-64](#bb-64) |
| 6. Pembayaran, refund dan buku kas | [BB-65](#bb-65), [BB-66](#bb-66), [BB-67](#bb-67), [BB-68](#bb-68), [BB-69](#bb-69), [BB-70](#bb-70), [BB-71](#bb-71), [BB-72](#bb-72), [BB-73](#bb-73), [BB-74](#bb-74), [BB-75](#bb-75) |
| 7. Suka, privasi, notifikasi dan audit | [BB-76](#bb-76), [BB-77](#bb-77), [BB-78](#bb-78), [BB-79](#bb-79), [BB-80](#bb-80), [BB-81](#bb-81), [BB-82](#bb-82), [BB-83](#bb-83), [BB-84](#bb-84), [BB-85](#bb-85) |
| 8. Tampilan dan navigasi | [BB-86](#bb-86), [BB-87](#bb-87) |
| 9. Pemeriksaan teknis bersama pengelola | [BB-88](#bb-88), [BB-89](#bb-89), [BB-90](#bb-90), [BB-91](#bb-91) |

## E. Kasus pengujian per kelompok

### Kelompok 1. Akun dan akses masuk

Pakai akun uji milik penguji. BB-08 bergantung pada BB-07; kasus Google memerlukan konfigurasi dan akun yang sesuai.

<a id="bb-01"></a>

#### BB-01 — Daftar dan masuk pelanggan

**Peran dan laman:** Tamu · pendaftaran `/daftar` → halaman masuk `/login`.

**Prasyarat:** database uji; nomor telepon fiktif unik.
1. Buka `/daftar` dan coba melanjutkan dengan kolom wajib kosong.
2. Isi nama, jenis kelamin, nomor HP uji yang valid dan unik, kata sandi dan
   konfirmasi, alamat fiktif, serta persetujuan ketentuan; ikuti langkah formulir.
3. Kirim, lalu keluar dan masuk kembali melalui `/masuk` dengan akun yang dibuat.

**Output diharapkan:** isian kosong ditandai tanpa membuat akun; pendaftaran
valid membuat sesi pelanggan; setelah keluar, akun yang sama dapat masuk.
Jangan mengirim percobaan berulang terlalu cepat karena ada pembatasan.

**Yang dicatat:** apakah pesan validasi terlihat; apakah setelah keluar kata sandi yang disimpan secara pribadi dapat dipakai. Jangan menulis kata sandinya.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-02"></a>

#### BB-02 — Nomor pelanggan duplikat (negatif)

**Peran dan laman:** Tamu · `/daftar`.

**Prasyarat:** nomor fiktif milik pelanggan A sudah terdaftar di database uji.
1. Pada sesi tamu buka `/daftar` dan isi formulir dengan nomor A, tetapi nama
   uji lain; lengkapi isian wajib.
2. Kirim dan amati pesan di kolom nomor.

**Output diharapkan:** pendaftaran ditolak karena nomor tidak tersedia; tidak
tercipta akun baru dengan nomor tersebut. Jangan bagikan nomor pada laporan.

**Yang dicatat:** pesan validasi dan apakah akun baru terbentuk, tanpa mengirim nomor uji.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-03"></a>

#### BB-03 — Pengujian kredensial login salah

**Peran dan laman:** Tamu · /login.

**Prasyarat:** Akun uji milik penguji; jangan mengirim percobaan cepat berulang atau melakukan pengujian serangan.

1. Masukkan email/nomor akun uji dan kata sandi yang sengaja salah sekali.
2. Periksa pesan dan status masuk.
3. Masuk dengan kredensial benar setelahnya, menunggu jika sistem meminta.

**Hasil yang diharapkan:** Kredensial salah ditolak dengan pesan; pengguna tetap tamu. Kredensial benar dapat masuk jika tidak terhalang pembatasan.

**Yang dicatat:** Jangan bagikan email, nomor atau kata sandi; laporkan pesan umum.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-04"></a>

#### BB-04 — Masuk dengan Google untuk akun terdaftar

**Peran dan laman:** Tamu · `/login` → tombol Google → kembali ke aplikasi.

**Prasyarat:** konfigurasi Google OAuth uji sudah selesai; pelanggan uji aktif sudah
terdaftar dengan email akun Google uji yang terverifikasi dan belum tertaut ke
akun Google lain. Gunakan sesi tamu/browser terpisah.
1. Buka `/masuk` dan pilih **Masuk dengan Google**.
2. Pilih akun Google uji yang emailnya sesuai; jika diminta, setujui akses.
3. Jika akun belum tertaut, pastikan aplikasi meminta kata sandi akun lokal. Coba kata sandi salah dan pastikan penautan ditolak; lalu masukkan kata sandi akun lokal yang benar. Jangan mencatat atau membagikan kata sandinya.
4. Periksa halaman dan identitas/peran yang masuk. Keluar dari aplikasi lalu coba masuk lagi menggunakan akun Google yang sama.

**Output diharapkan:** penautan pertama hanya berhasil setelah kata sandi lokal benar; pelanggan masuk ke akunnya yang sudah ada dan diarahkan ke halaman yang sesuai. Percobaan ulang menggunakan Google yang sama berhasil langsung tanpa membuat akun pelanggan kedua.
Untuk admin, gunakan akun admin uji yang sudah terdaftar dan sesuai email hanya
jika memang ingin menguji peran admin secara terpisah; tidak terjadi kenaikan
peran hanya karena masuk lewat Google.

**Yang dicatat:** apakah masuk ke akun dan peran yang benar, lalu apakah percobaan setelah keluar juga berhasil. Jangan kirim email akun.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-05"></a>

#### BB-05 — Akun Google belum terdaftar ditolak

**Peran dan laman:** Tamu · `/login` → tombol Google → kembali ke aplikasi.

**Prasyarat:** akun Google uji kedua memiliki email terverifikasi yang belum
terdaftar; mulai dari sesi tamu dan pilih akun kedua pada pemilih Google.
1. Buka `/masuk`, pilih **Masuk dengan Google**, dan pilih akun kedua.
2. Selesaikan persetujuan jika diminta dan tunggu kembali ke aplikasi.
3. Periksa status masuk dan pesan; jangan membuat akun baru dalam langkah ini.

**Output diharapkan:** kembali ke halaman masuk dengan pesan bahwa akun belum
terdaftar; tetap sebagai tamu dan tidak dibuat akun baru. Jika Google menolak
akses sebelum callback karena konfigurasi/test user, tandai **terhalang**,
bukan lulus atau gagal aturan aplikasi.

**Yang dicatat:** pesan yang muncul dan apakah masih sebagai tamu; jangan membuat akun hanya untuk memaksakan hasil.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-06"></a>

#### BB-06 — Batalkan masuk dengan Google

**Peran dan laman:** Tamu · `/login` → layar persetujuan Google jika tersedia.

**Prasyarat:** sesi tamu; Google menampilkan pilihan batal/menolak persetujuan
untuk akun uji. Bila layar tersebut tidak muncul, tandai terhalang.
1. Buka `/masuk` dan pilih **Masuk dengan Google**.
2. Pada layar Google, batalkan atau tolak persetujuan jika pilihan tersedia.
3. Amati apakah kembali ke aplikasi dan periksa status sesi.

**Output diharapkan:** pengguna tidak masuk; bila Google mengembalikan respons
penolakan ke aplikasi, aplikasi kembali ke halaman masuk dengan pesan kegagalan
yang jelas. Jika pengguna hanya menutup tab atau menekan kembali tanpa callback,
catat perilaku itu terpisah dan jangan anggap penanganan callback teruji.

Kasus akun nonaktif, email yang tidak terverifikasi, dan konflik ID Google juga
diperiksa oleh tes otomatis dengan mock; lakukan manual hanya bila tersedia
akun uji dan keadaan yang aman. Jangan menonaktifkan akun orang lain atau
mengubah identitas Google asli untuk memaksa prasyarat.

**Yang dicatat:** apakah Google benar-benar mengembalikan ke aplikasi dan pesan yang terlihat; menutup tab saja bukan uji callback.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-07"></a>

#### BB-07 — Minta email dan ubah kata sandi

**Peran dan laman:** Tamu · `/forgot-password` → kotak masuk email uji → tautan email → form **Buat kata sandi baru** → `/login`.

**Prasyarat:** database khusus uji; akun pelanggan uji yang punya alamat email yang dapat Anda akses; SMTP pengujian sudah siap. Percobaan ini **mengganti kata sandi akun uji**, melepas tautan Google lama, dan dapat memutus sesi lain bergantung driver sesi. Untuk memakai Google lagi, lakukan penautan ulang dengan email yang sesuai dan kata sandi baru. Jangan gunakan akun orang lain. Tautan lokal `127.0.0.1` harus dibuka di komputer tempat Laravel berjalan.

1. Keluar dari aplikasi jika sedang masuk. Buka `/login`, pilih **Lupa kata sandi?**, atau ketik `/forgot-password`.
2. Pada kolom **Email akun**, isi email milik akun uji, lalu tekan **Kirim tautan pemulihan** sekali.
3. Periksa pesan di halaman. Buka kotak masuk email uji; periksa juga folder spam. Buka email terbaru terkait kata sandi Berkah Kreatif.
4. Tekan **Atur ulang kata sandi** dalam email. Jangan salin atau kirim tautannya; tautan berlaku 60 menit menurut konfigurasi saat ini.
5. Pada **Buat kata sandi baru**, periksa email akun, masukkan kata sandi baru secara privat pada kedua kolom, minimal 8 karakter, lalu tekan **Simpan kata sandi**.
6. Periksa pesan hasil, pilih **Masuk ke akun**, dan masuk menggunakan email akun serta kata sandi baru. Jangan kirim kedua nilai itu.

**Output diharapkan:** halaman permintaan menampilkan pesan umum “Jika email terdaftar…”; email uji diterima; tautan membuka form; dua isian cocok diterima; muncul **Kata sandi berhasil diubah**; kata sandi baru dapat dipakai untuk masuk. Keberhasilan mengirim email saja belum membuktikan semua langkah berikutnya berhasil.

**Pemeriksaan tambahan setelah lingkungan terisolasi siap:** pada akun uji yang emailnya tersimpan dalam huruf kecil, ulangi alur dengan variasi huruf besar pada isian email; pemulihan tetap dapat digunakan. Periksa juga BB-08 untuk pemakaian ulang tautan. Hasil lama tidak otomatis membuktikan perubahan terbaru. Uji permintaan paralel memerlukan skenario teknis dan database MySQL uji terpisah; jangan lakukan pada data yang belum dipastikan aman.

**Laporan yang sudah ada:** penguji mengatakan email diterima; langkah 4–6 belum dikonfirmasi secara rinci.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-08"></a>

#### BB-08 — Tautan reset yang sudah dipakai tidak berlaku lagi

**Peran dan laman:** Tamu · tautan privat yang digunakan di BB-07 → form reset.

**Prasyarat:** BB-07 sudah berhasil mengubah kata sandi dengan tautan email uji. Jangan minta tautan baru sebelum langkah ini. Uji hanya akun milik sendiri.

1. Keluar dari akun uji jika sudah masuk.
2. Buka kembali tautan yang sama dari email BB-07 di komputer server. Form masih bisa muncul; itu bukan bukti token masih berlaku.
3. Isi email dan kata sandi baru lain secara privat, lalu tekan **Simpan kata sandi**.
4. Baca pesan dan jangan membagikan URL atau kata sandi.

**Output diharapkan:** permintaan perubahan kedua ditolak dengan pesan tautan tidak berlaku/kedaluwarsa. Kata sandi hasil BB-07 tetap berlaku; jangan mengasumsikan penggantian kedua berhasil.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-09"></a>

#### BB-09 — Email yang tidak terdaftar pada formulir reset

**Peran dan laman:** Tamu · `/forgot-password`.

**Prasyarat:** email uji yang pasti tidak terdaftar; jangan gunakan alamat milik orang lain. Jangan lakukan terlalu cepat karena ada pembatasan percobaan.

1. Isi alamat uji tidak terdaftar dan pilih **Kirim tautan pemulihan**.
2. Perhatikan pesan di halaman. Bandingkan sifat umumnya dengan pesan BB-07, tanpa membagikan alamat.

**Output diharapkan:** pesan umum ditampilkan, tanpa memberi tahu secara langsung apakah akun ada. Tidak ada akun baru atau perubahan kata sandi yang dibuat. Jika tidak bisa memastikan alamat belum terdaftar, tandai terhalang.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-10"></a>

#### BB-10 — Google: akun lokal dinonaktifkan ditolak

**Peran dan laman:** Tamu · /login → Masuk dengan Google.

**Prasyarat:** Akun lokal khusus uji yang tidak aktif, email Google terverifikasi dan dikendalikan penguji, OAuth uji tersedia. Jangan menonaktifkan akun orang lain.

1. Buka halaman masuk, pilih Masuk dengan Google.
2. Pilih akun Google yang sesuai dengan akun lokal uji nonaktif.
3. Periksa pesan dan sesi.

**Hasil yang diharapkan:** Akses ditolak dan pesan akun dinonaktifkan tampil; tidak ada sesi masuk. Jika Google menolak di luar aplikasi, catat terhalang.

**Yang dicatat:** Catat pesan saja, jangan bagikan akun atau callback.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-11"></a>

#### BB-11 — Login Google: konflik tautan identitas

**Peran dan laman:** Tamu · /login → Masuk dengan Google.

**Prasyarat:** Dua identitas Google uji dan akun lokal uji dengan tautan berbeda, kondisi disiapkan secara sah oleh pengelola. Jangan mengedit database atau identitas orang.

1. Jika prasyarat aman telah disiapkan, coba Google yang emailnya cocok dengan akun tetapi subjeknya berbeda dari yang sudah terhubung.
2. Periksa pesan dan apakah sesi masuk terbentuk.

**Hasil yang diharapkan:** Aplikasi menolak tautan yang berbeda dan meminta metode sebelumnya; tautan lama tidak ditimpa.

**Yang dicatat:** Jika prasyarat tidak dapat disiapkan dengan aman, terhalang; jangan memaksakan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### Kelompok 2. Alur utama pelanggan sampai selesai

Ikuti urutan ini untuk P1. BB-23 bersyarat; BB-27 memerlukan lunas dan desain disetujui. BB-28 memerlukan pengembalian. Jika syarat tidak terpenuhi, hentikan bagian terkait dan catat terhalang.

<a id="bb-12"></a>

#### BB-12 — Katalog tamu

**Peran dan laman:** Tamu · katalog `/` → detail produk `/katalog/{produk}`.

**Prasyarat:** server aktif; gunakan jendela tanpa login.
1. Buka halaman utama `/`.
2. Temukan satu kartu produk aktif. Catat nama dan harga secara privat, lalu tekan nama, gambar, atau kontrol detail pada kartu untuk membuka rincian.
3. Pada halaman detail, periksa nama, harga, dan gambar; gunakan tombol kembali browser untuk kembali ke katalog.
4. Pada kotak pencarian katalog, ketik sebagian nama produk yang tadi dilihat dan jalankan pencarian jika ada tombolnya. Periksa hasil.
5. Coba filter yang tersedia; bila filter tidak ada atau datanya belum disiapkan, catat bagian tersebut sebagai terhalang.

**Output diharapkan:** katalog dan detail terbuka tanpa galat; nama dan harga
produk terbaca; pencarian/filter menampilkan hasil yang sesuai atau keadaan
kosong yang jelas. Data tidak berubah hanya karena halaman dilihat.

**Yang dicatat:** nama produk uji yang dipilih (tanpa data pribadi), teks/harga terlihat, kata pencarian fiktif, dan hasil filter.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-13"></a>

#### BB-13 — Pilih varian warna

**Peran dan laman:** Tamu/pelanggan · katalog `/` dan detail produk → `/keranjang`.

**Prasyarat:** produk dengan dua warna aktif dan stok tersedia.
1. Di katalog, pilih warna pertama dan masukkan satu unit ke keranjang.
2. Buka detail produk, pilih warna kedua dan tambahkan satu unit.
3. Buka `/keranjang` dan periksa nama produk, warna serta jumlah tiap pilihan.

**Output diharapkan:** warna yang dipilih tersimpan pada masing-masing unit;
memilih warna tidak mengubah produk lain. Harga dan jumlah terlihat masuk akal.
Jika produk tidak memiliki varian, tandai terhalang, bukan lulus.

**Yang dicatat:** warna A dan B serta jumlah masing-masing di keranjang. Jika hanya ada satu warna aktif, tandai terhalang.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-14"></a>

#### BB-14 — Keranjang dan ketersediaan

**Peran dan laman:** Pelanggan A · `/keranjang` → `/checkout` jika memeriksa tanggal.

**Prasyarat:** setidaknya satu unit pada keranjang pelanggan A.
1. Ubah jumlah atau kurangi unit melalui kontrol keranjang.
2. Periksa jumlah dan subtotal yang ditampilkan.
3. Coba memilih tanggal tidak tersedia jika data uji memiliki tanggal penuh.

**Output diharapkan:** jumlah/subtotal mencerminkan pilihan; unit yang dikurangi
atau dihapus tidak lagi dihitung. Tanggal penuh tidak dapat dipesan untuk stok
tersebut. Jika tanggal penuh tidak tersedia, catat bagian tanggal sebagai
terhalang, jangan simpulkan lulus untuk seluruh kasus.

**Yang dicatat:** jumlah dan subtotal sebelum serta sesudah perubahan. Bagian stok penuh perlu tanggal uji yang memang penuh.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-15"></a>

#### BB-15 — Tamu diminta masuk sebelum checkout

**Peran dan laman:** Tamu · / → /keranjang → checkout.

**Prasyarat:** Sesi tamu terpisah; produk uji aktif; keranjang tamu kosong untuk memudahkan.

1. Tambahkan produk uji ke keranjang sebagai tamu.
2. Dari keranjang coba lanjut ke checkout tanpa login.
3. Masuk menggunakan pelanggan A dan periksa keranjang pada sesi browser yang sama.

**Hasil yang diharapkan:** Checkout membutuhkan login pelanggan; setelah masuk keranjang pada browser yang sama tetap tersedia. Tidak membuat pesanan tanpa konfirmasi checkout.

**Yang dicatat:** Catat halaman tujuan dan apakah isi keranjang bertahan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-16"></a>

#### BB-16 — Validasi checkout

**Peran dan laman:** Pelanggan A · `/keranjang` → `/checkout`.

**Prasyarat:** pelanggan A masuk; keranjang berisi setidaknya satu unit.
1. Buka checkout dari keranjang.
2. Biarkan satu isian wajib kosong atau jangan centang ketentuan; coba kirim.
3. Perhatikan pesan dan kolom yang harus diperbaiki.

**Output diharapkan:** pengiriman ditahan, pesan/penanda menunjukkan isian yang
bermasalah, dan pesanan baru tidak dibuat. Isian lain tetap dapat diperbaiki.

**Yang dicatat:** nama kolom yang ditandai dan apakah pesanan baru terlihat atau tidak. Jangan terus ke BB-19 bila tidak jelas apakah pesanan sudah dibuat.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-17"></a>

#### BB-17 — Tanggal pengembalian sebelum acara (batas/negatif)

**Peran dan laman:** Pelanggan A · `/keranjang` → `/checkout`.

**Prasyarat:** pelanggan A dan keranjang baru berisi satu produk tersedia.
1. Buka checkout dan pilih tanggal acara/penerimaan yang masih tersedia.
2. Coba pilih/isi tanggal pengembalian sebelum tanggal acara dan lengkapi isian
   wajib lain; bila kontrol mengizinkan, coba kirim.

**Output diharapkan:** kontrol mencegah pilihan atau validasi menolak pengiriman;
pesanan tidak dibuat dengan tanggal akhir sebelum tanggal acara.

**Yang dicatat:** apakah tanggal ditolak oleh pemilih atau server dan pesan yang muncul.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-18"></a>

#### BB-18 — Ketentuan DP sama dengan aturan pembayaran

**Peran dan laman:** Pelanggan A · `/checkout` → **Ketentuan penyewaan**; lalu `/customer/help` → **Kapan batas pelunasan?**.

**Prasyarat:** akun pelanggan A dan satu produk uji dalam keranjang. Kasus ini hanya membaca ketentuan; jangan kirim pesanan atau bukti pembayaran pada langkah ini.

1. Masuk sebagai pelanggan A dan buka `/checkout`. Bila keranjang kosong, tambahkan satu produk uji terlebih dahulu.
2. Temukan **Ketentuan penyewaan**, buka **Baca lima poin lengkap**, dan baca bagian **DP dan pelunasan**.
3. Buka `/customer/help`, lalu buka **Kapan batas pelunasan?**.
4. Bandingkan kedua penjelasan: pembayaran pertama minimal 30% total per unit dengan lantai Rp10.000; jika total kurang dari lantai, boleh langsung lunas sebesar total. Cicilan setelahnya tidak memiliki minimum DP dan tidak boleh melebihi sisa tagihan.
5. Untuk membuktikan penolakan dan penerimaan nominal sesungguhnya, jalankan BB-24 secara terpisah dengan bukti uji dan data terisolasi.

**Output diharapkan:** kedua halaman menyebut aturan pembayaran pertama, pilihan pelunasan penuh, cicilan berikutnya, dan batas pelunasan secara konsisten. Tidak ada kalimat yang menyatakan DP pertama tidak memiliki minimum. BB-18 hanya menguji keterangan; tidak membuktikan verifikasi pembayaran.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-19"></a>

#### BB-19 — Checkout berhasil (P1)

**Peran dan laman:** Pelanggan A · `/checkout` → daftar pesanan `/sewa` → detail P1.

**Prasyarat:** BB-16; stok tersedia. Untuk alur sederhana gunakan satu unit,
metode ambil dan pengembalian sendiri bila tersedia, tanpa item tambahan.
1. Isi tanggal acara/penerimaan, tanggal pengembalian, penerima, ucapan, metode
   penerimaan/pengembalian, dan isian wajib lain dengan data fiktif.
2. Jika ada pilihan paket durasi, pastikan rentang tanggal sesuai paket yang dipilih. Periksa jumlah dan total.
3. Centang ketentuan lalu kirim **sekali**. Buka rincian pesanan dan catat nomor sebagai P1 secara privat.

**Output diharapkan:** muncul pesanan P1 dengan data yang dipilih dan status
menunggu konfirmasi admin; tanggal ditahan. Satu pengiriman tidak membuat dua
pesanan. Jangan mengirim ulang hanya untuk memeriksa duplikasi.

**Yang dicatat:** identitas P1 secara privat, tanggal dan status awal. Ini membuat pesanan; jangan ulangi klik kirim.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-20"></a>

#### BB-20 — Admin mengonfirmasi P1

**Peran dan laman:** Admin · `/admin/dashboard` → daftar pesanan `/admin/sewa` → rincian P1.

**Prasyarat:** BB-19; jendela Admin masuk sebagai admin uji.
1. Buka panel admin `/admin/dashboard`, lalu daftar pesanan sewa dan rincian P1.
2. Cocokkan produk, warna, tanggal, dan rincian dengan P1.
3. Konfirmasikan unit P1 menggunakan kontrol yang tersedia.

**Output diharapkan:** admin melihat pesanan yang benar dan status unit menjadi
terkonfirmasi. Pelanggan dapat melihat perubahan dan arahan langkah berikutnya.
Jika ada peringatan khusus jadwal dekat, baca sebelum menyetujui; jangan
memaksa status lewat perubahan database.

**Yang dicatat:** status sebelum/sesudah dan kesesuaian produk/tanggal. Jika kontrol konfirmasi tidak muncul, catat status dan pesan tanpa memaksa.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-21"></a>

#### BB-21 — Perubahan tampil tanpa muat ulang otomatis

**Peran dan laman:** Pelanggan A · detail unit P1 di `/sewa` dan Admin · rincian P1 di `/admin/sewa`.

**Prasyarat:** P1 dan dua sesi A/Admin; akses jaringan lokal normal.
1. Di jendela A, buka detail unit P1 dan biarkan tab terlihat. Jangan tekan
   refresh. Siapkan tindakan admin berikutnya di jendela terpisah.
2. Di Admin, unggah pratinjau desain uji untuk P1. Kembali ke A dan biarkan tab
   aktif hingga sekitar 40 detik tanpa refresh manual.
3. Amati isi/penanda perubahan dan notifikasi; bila ada tombol **Segarkan
   tampilan**, catat apakah perlu diklik dan apa yang berubah setelah klik.

**Output diharapkan:** perubahan yang didukung tampil atau diberi penanda/tombol
pembaruan; halaman tidak reload otomatis dan isian yang sedang diketik tidak
hilang. Catat tab tersembunyi, koneksi, waktu tunggu, dan tombol yang digunakan
jika hasil berbeda. Jangan menyimpulkan seluruh fitur realtime lulus dari satu
perubahan ini.

**Yang dicatat:** waktu menunggu, perubahan terlihat, dan apakah tombol **Segarkan tampilan** ditekan. Jangan memuat ulang secara otomatis.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-22"></a>

#### BB-22 — Pratinjau dan persetujuan desain

**Peran dan laman:** Pelanggan A · detail unit P1 → Admin · rincian P1.

**Prasyarat:** P1 dikonfirmasi; pratinjau berhasil diunggah pada BB-21.
1. Di A buka gambar pratinjau unit P1 dan periksa bahwa itu gambar uji.
2. Setujui pratinjau menggunakan tindakan yang tersedia.
3. Di Admin periksa status desain dan langkah unit berikutnya.

**Output diharapkan:** gambar dapat dilihat pemilik, persetujuan tercatat dan
admin melihat desain disetujui; unit siap dilanjutkan sesuai aturan lain.

**Yang dicatat:** gambar yang terlihat benar dan status yang dilihat masing-masing peran, tanpa mengunggah data pribadi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-23"></a>

#### BB-23 — Penawaran ongkos (bersyarat)

**Peran dan laman:** Admin dan pelanggan A · rincian unit pesanan antar/jemput.

**Prasyarat:** P1 memerlukan pengantaran atau pengambilan kembali dan belum ada
pembayaran. Jika P1 menggunakan ambil/kembali sendiri, tandai kasus terhalang
atau buat unit uji terpisah dengan metode antar/jemput.
1. Admin memasukkan penawaran ongkos untuk unit yang sesuai.
2. Pelanggan A melihat penawaran dan menyetujuinya.
3. Periksa total tagihan di kedua peran.

**Output diharapkan:** penawaran ditampilkan kepada pelanggan; setelah disetujui,
nominalnya masuk total yang dapat dibayar. Sebelum ongkos yang diperlukan
disetujui, pembayaran belum boleh diproses.

**Yang dicatat:** nominal penawaran, total sebelum dan sesudah persetujuan. Jika P1 tidak perlu ongkos, gunakan unit uji lain atau tandai terhalang.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-24"></a>

#### BB-24 — Validasi dan kirim bukti pembayaran

**Peran dan laman:** Pelanggan A · `/sewa` → rincian unit P1 → bagian pembayaran.

**Prasyarat:** P1 terkonfirmasi; ongkos yang diperlukan sudah disetujui;
gambar bukti uji tersedia; belum ada pembayaran P1.
1. Catat total tagihan dan batas DP yang ditampilkan. Bila tagihan Rp100.000,
   tanpa ongkos dan tambahan, batas pembayaran pertama Rp30.000.
2. Coba nominal di bawah batas yang ditampilkan, unggah gambar bukti uji dan
   kirim; amati pesan dan riwayat.
3. Kirim nominal yang memenuhi batas, atau langsung seluruh total, memakai
   gambar uji yang sama. Tidak ada transfer sungguhan.

**Output diharapkan:** nominal pertama yang tidak memenuhi aturan ditolak dan
tidak menghasilkan pembayaran; nominal sah tercatat menunggu verifikasi,
belum dianggap lunas terverifikasi. Jika tagihan kecil sehingga tidak ada
nominal positif di bawah batas, tandai bagian negatif terhalang dan lanjutkan
pembayaran sah. Untuk konsisten dengan BB-25, simpan URL halaman bukti uji
secara privat setelah dibuka pemilik/admin.

**Yang dicatat:** batas DP yang ditampilkan, hasil nominal kurang, hasil nominal sah, status bukti. Gambar hanya bertuliskan bukti uji, tanpa transfer nyata.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-25"></a>

#### BB-25 — Privasi pesanan dan bukti

**Peran dan laman:** Pelanggan B · URL detail pesanan dan bukti milik A (disalin secara privat), lalu `/admin/dashboard`.

**Prasyarat:** P1 dan bukti dari BB-24; pelanggan B masuk di jendela terpisah.
1. Salin URL detail P1 dan URL gambar bukti dari sesi A/Admin; jangan bagikan
   URL ke luar lingkungan uji.
2. Buka kedua URL di sesi B.
3. Buka `/admin/dashboard` di sesi B.

**Output diharapkan:** B tidak dapat melihat isi pesanan atau bukti P1 maupun
mengakses panel admin (akses ditolak atau diarahkan sesuai mekanisme aplikasi).
Catat status/pesan yang terlihat, tanpa menyalin data pribadi ke laporan.

**Yang dicatat:** akses ditolak/diarahkan dan apakah informasi rahasia muncul. Jangan kirim URL bukti, isi pesanan, atau gambar.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-26"></a>

#### BB-26 — Verifikasi dan buku kas

**Peran dan laman:** Admin · `/admin/sewa` → rincian P1; kemudian `/admin/buku-kas`.

**Prasyarat:** bukti pembayaran P1 menunggu verifikasi.
1. Admin membuka P1 dan gambar bukti uji, lalu memverifikasi pembayaran.
2. Periksa status pembayaran dan catatan di buku kas admin.
3. Pastikan hanya satu catatan pemasukan untuk bukti tersebut; jangan mencoba
   mengirim pembayaran lain untuk memeriksa ini.

**Output diharapkan:** pembayaran menjadi terverifikasi, saldo/tagihan diperbarui,
dan satu pemasukan terkait muncul di buku kas uji. Jika belum melunasi total,
serah terima tetap belum dapat diselesaikan sampai sisa dibayar dan diverifikasi.

**Yang dicatat:** status sebelum/sesudah, nominal, dan jumlah baris pemasukan terkait dalam periode yang tepat.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-27"></a>

#### BB-27 — Progres sampai pengembalian

**Peran dan laman:** Admin · rincian P1 pada `/admin/sewa`; pelanggan A · rincian unit P1.

**Prasyarat:** desain P1 disetujui dan total P1 lunas terverifikasi. Jika BB-24
hanya mengirim DP, kirim dan verifikasi sisa dengan gambar uji terlebih dahulu.
1. Sebagai admin, buka P1 dan majukan progres satu tahap per tindakan yang
   ditawarkan: pengerjaan, siap, serah terima, lalu kembali.
2. Setelah tiap tindakan, periksa label/riwayat di admin dan di halaman A.
3. Jangan melompati tahap; catat pesan bila suatu tindakan tertahan.

**Output diharapkan:** progres berubah berurutan dan riwayat tercatat; setelah
kembali, pelanggan melihat unit selesai. Serah terima tidak boleh dilakukan
sebelum lunas terverifikasi dan desain disetujui/diputuskan sesuai aturan.
Pengujian ini memverifikasi jalur sukses, bukan seluruh jalur penolakan.

**Yang dicatat:** urutan status sebenarnya pada setiap tahap. Jika tahap tidak tersedia, laporkan prasyarat yang terlihat.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-28"></a>

#### BB-28 — Penilaian setelah selesai

**Peran dan laman:** Pelanggan A · `/sewa` → detail P1 yang sudah selesai.

**Prasyarat:** P1 dan seluruh unitnya sudah selesai/dikembalikan.
1. Di sesi A buka pesanan P1.
2. Beri penilaian sesuai kontrol yang tersedia, menggunakan teks uji.
3. Buka kembali halaman dan periksa hasil.

**Output diharapkan:** penilaian tercatat; kontrol tidak menawarkan penilaian
yang sama berulang kali. Jika pesanan berisi unit lain yang belum selesai,
selesaikan unit tersebut atau tandai kasus terhalang.

**Yang dicatat:** apakah penilaian tetap ada ketika halaman dibuka ulang; jangan menulis informasi penerima sebenarnya.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### Kelompok 3. Katalog dan data penawaran admin

Gunakan kategori/produk/item fiktif khusus uji. BB-32 membutuhkan reservasi yang masih aktif; BB-40 dan BB-41 memerlukan P3 dari BB-39. BB-34 dan BB-39 membuat pesanan uji.

<a id="bb-29"></a>

#### BB-29 — Kategori katalog: tambah dan ubah

**Peran dan laman:** Admin · /admin/katalog → Kategori.

**Prasyarat:** Database uji, kategori bernama fiktif unik.

1. Isi Nama kategori uji dan pilih Tambah kategori.
2. Temukan barisnya, buka Ubah kategori, ubah nama uji dan pilih Simpan nama.
3. Buka lagi halaman katalog admin.

**Hasil yang diharapkan:** Kategori muncul dan nama baru bertahan; kategori lainnya tidak berubah.

**Yang dicatat:** Catat nama uji dan pesan tampilan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-30"></a>

#### BB-30 — Kategori yang masih berisi papan tidak dapat dihapus

**Peran dan laman:** Admin · /admin/katalog → Kategori.

**Prasyarat:** Kategori uji berisi minimal satu produk uji; jangan lakukan pada data asli.

1. Temukan kategori uji dan periksa bahwa masih ada papan.
2. Cari kontrol hapus: bila dinonaktifkan, catat penjelasannya; bila tersedia, coba sesuai konfirmasi.
3. Periksa kembali kategori dan papan uji.

**Hasil yang diharapkan:** Kategori berisi papan tidak terhapus; antarmuka mencegah tindakan atau server menolak dan memberi alasan.

**Yang dicatat:** Catat kontrol atau pesan; jangan memindahkan/menghapus produk asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-31"></a>

#### BB-31 — Produk katalog: tambah dan ubah

**Peran dan laman:** Admin · /admin/katalog → Tambah papan.

**Prasyarat:** Kategori uji tersedia; database dan file uji; produk baru belum digunakan pesanan.

1. Buka Tambah papan; isi nama fiktif, kategori uji, harga, satuan dan stok yang valid sesuai form.
2. Pilih Simpan papan. Cari papan baru di daftar admin dan di katalog tamu.
3. Ubah satu deskripsi atau harga melalui kontrol edit dan simpan; buka kembali produk.

**Hasil yang diharapkan:** Produk valid muncul di admin dan katalog publik jika aktif; perubahan tersimpan. Tidak mengubah produk lain.

**Yang dicatat:** Catat nama uji, harga awal dan harga baru; tidak gunakan foto asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-32"></a>

#### BB-32 — Stok tidak bisa dikurangi saat ada reservasi

**Peran dan laman:** Admin · /admin/katalog → ubah papan.

**Prasyarat:** Papan khusus uji memiliki unit pesanan pending/confirmed yang menahan tanggal dan stok awal lebih dari nol.

1. Catat stok papan uji.
2. Coba ubah stok ke angka yang lebih kecil melalui form edit lalu simpan.
3. Periksa pesan dan stok yang tersimpan.

**Hasil yang diharapkan:** Pengurangan ditolak selama ada pesanan yang menahan tanggal; stok lama tidak berubah.

**Yang dicatat:** Catat status pesanan uji, stok awal dan pesan tanpa membatalkan pesanan asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-33"></a>

#### BB-33 — Varian warna uji: tambah dan nonaktifkan

**Peran dan laman:** Admin · /admin/katalog → papan uji → Tambah warna baru.

**Prasyarat:** Produk khusus uji; stok dan perubahan hanya pada data uji.

1. Buka Tambah warna baru pada papan uji; isi nama warna, warna dan stok valid lalu pilih Tambah warna.
2. Buka katalog sebagai tamu dan periksa pilihan warna.
3. Kembali ke admin, gunakan Nonaktifkan warna pada varian uji; periksa pilihan di katalog lagi.

**Hasil yang diharapkan:** Varian baru yang aktif terlihat dan dapat dipilih; setelah nonaktif tidak tersedia untuk pilihan baru. Produk lain tetap.

**Yang dicatat:** Catat warna uji dan status sebelum/sesudah.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-34"></a>

#### BB-34 — Paket durasi dan kesesuaian tanggal

**Peran dan laman:** Admin · /admin/katalog → papan uji → Tambah paket baru; pelanggan · /checkout.

**Prasyarat:** Papan uji dan rentang tanggal tersedia; tidak perlu menyelesaikan checkout.

1. Admin membuat paket uji berdurasi dua hari dengan harga uji dan menyimpan.
2. Pelanggan menambahkan papan ke keranjang, membuka checkout, dan memilih paket tersebut.
3. Di lingkungan terisolasi, pilih tanggal tidak sesuai dan kirim checkout untuk memeriksa validasi; pengiriman yang dicegah tidak boleh membuat pesanan. Kemudian gunakan tanggal yang sesuai dan kirim jika siap membuat pesanan uji. Perhatikan bahwa kedua tanggal dihitung inklusif.

**Hasil yang diharapkan:** Paket aktif dapat dipilih; sistem mencegah/menolak rentang yang tidak sesuai. Rentang yang sesuai tidak mendapat galat ketidakcocokan durasi.

**Yang dicatat:** Catat durasi, tanggal uji dan pesan; jangan membuat pesanan jika belum siap.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-35"></a>

#### BB-35 — Galeri foto produk uji

**Peran dan laman:** Admin · /admin/katalog → papan uji → Tambah foto ke galeri.

**Prasyarat:** Papan dan penyimpanan uji; gambar JPG/PNG fiktif yang valid; tidak memakai foto pelanggan.

1. Unggah satu gambar uji melalui Tambah foto ke galeri.
2. Atur gambar itu sebagai foto utama bila kontrol tersedia dan simpan.
3. Buka detail produk dari katalog tamu dan periksa foto.

**Hasil yang diharapkan:** Foto uji tercatat dan dapat dibuka di galeri; pilihan foto utama terlihat sesuai peraturan tampilan produk.

**Yang dicatat:** Catat apakah foto terlihat; jangan kirim gambar atau informasi pribadi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-36"></a>

#### BB-36 — Produk nonaktif tersembunyi dari katalog

**Peran dan laman:** Admin · `/admin/katalog`; tamu · `/` → detail produk uji.

**Prasyarat:** admin memiliki produk **khusus uji** yang tidak digunakan oleh
P1/P2 dan tidak terkait transaksi nyata; catat keadaannya sebelum perubahan.
1. Di panel admin katalog, pastikan produk uji aktif dan tampak di katalog tamu.
2. Nonaktifkan produk tersebut melalui kontrol admin.
3. Buka katalog tamu dan coba akses detail produk itu dengan URL sebelumnya.
4. Jika diperlukan untuk uji lain, aktifkan kembali produk uji melalui panel.

**Output diharapkan:** produk nonaktif tidak tampil dalam katalog publik dan
URL detailnya tidak memberikan halaman produk aktif. Produk lain tidak berubah.
Perubahan status produk menulis data sehingga hanya boleh dilakukan pada data uji.

**Yang dicatat:** apakah produk uji terlihat sebelum/sesudah dan respons detail. Aktifkan lagi hanya jika perlu untuk pengujian.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-37"></a>

#### BB-37 — Halaman produk di luar ketersediaan

**Peran dan laman:** Tamu · / → detail papan uji.

**Prasyarat:** Produk aktif khusus uji dengan varian berstok nol, dan setidaknya satu varian aktif dengan stok tersedia.

1. Buka produk uji dan temukan warna berstok nol.
2. Amati keterangan dan apakah warna tersebut dapat dipilih.
3. Jika UI mengizinkan pemilihan, coba masukkan warna kosong ke keranjang dan catat validasinya.

**Hasil yang diharapkan:** Warna berstok nol tidak dapat dimasukkan ke keranjang; sistem menandai tidak tersedia atau memberikan alasan. Ketersediaan pada tanggal penuh perlu diuji terpisah saat tanggal dipilih.

**Yang dicatat:** Catat varian uji dan hasil; jika tidak ada kondisi kosong, terhalang.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-38"></a>

#### BB-38 — Tambah universitas dan tarif uji

**Peran dan laman:** Admin · `/admin/universitas`.

**Prasyarat:** database uji. Jangan mengubah daftar atau tarif sebenarnya.

1. Masuk sebagai admin uji dan buka halaman universitas.
2. Isi nama fiktif yang unik, ongkos antar dan ongkos pengambilan dengan angka uji yang valid sesuai kolom.
3. Pilih **Tambah universitas**, lalu periksa baris baru dalam daftar.
4. Jika kontrol edit tersedia, ubah salah satu tarif uji dan pilih **Simpan perubahan**; periksa barisnya lagi.

**Output diharapkan:** data uji baru muncul, tarif yang diubah tersimpan, dan data lain tetap. Ini belum membuktikan seluruh perhitungan ongkos checkout.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-39"></a>

#### BB-39 — Item tambahan: tambah dan masuk tagihan

**Peran dan laman:** Admin · /admin/item-tambahan; pelanggan A · /checkout → P3.

**Prasyarat:** Database uji; papan aktif; buat item tambahan uji dengan harga sederhana. P3 pesanan terpisah dari P1.

1. Admin buat item tambahan uji dengan harga Rp12.000 dan simpan.
2. Pelanggan A menambah satu papan, membuka checkout, memilih dua item itu, lalu melengkapi data uji.
3. Sebelum mengirim periksa pilihan; jika lingkungan benar-benar uji, kirim sekali dan buka P3.
4. Periksa rincian tambahan pada unit P3.

**Hasil yang diharapkan:** P3 menampilkan dua item tambahan dan nilainya Rp24.000; tagihan unit memperhitungkan nilai tambahan sesuai rincian. Tidak ada transfer.

**Yang dicatat:** Catat jumlah, harga per item dan subtotal; jangan kirim nomor pesanan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-40"></a>

#### BB-40 — Harga item tambahan tidak mengubah pesanan lama

**Peran dan laman:** Admin · /admin/item-tambahan; pelanggan A · detail P3.

**Prasyarat:** BB-39 berhasil membuat P3 dengan dua item seharga Rp12.000; semua data uji.

1. Catat nilai item pada P3.
2. Admin mengubah harga item uji menjadi Rp20.000 dan menyimpan.
3. Buka kembali P3 dan periksa nilai tambahan yang sudah tersimpan. Buat keranjang baru dan periksa harga item pada checkout baru tanpa mengirimnya.

**Hasil yang diharapkan:** Harga pada pesanan lama P3 tetap Rp12.000 per item/Rp24.000 total; harga baru dipakai untuk pilihan baru sesuai aturan.

**Yang dicatat:** Catat angka sebelum/sesudah; jangan ubah item sebenarnya.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-41"></a>

#### BB-41 — Item tambahan sudah terpakai tidak dapat dihapus

**Peran dan laman:** Admin · /admin/item-tambahan.

**Prasyarat:** BB-39 telah memakai item tambahan uji dalam P3.

1. Cari item uji yang dipakai P3.
2. Lihat kontrol hapus atau penjelasan, lalu coba hapus hanya jika kontrol tersedia.
3. Periksa item dan pesanan uji masih ada.

**Hasil yang diharapkan:** Item yang sudah dipakai tidak bisa dihapus; admin dapat menonaktifkan sebagai alternatif. Riwayat P3 tetap ada.

**Yang dicatat:** Catat apakah kontrol dinonaktifkan atau pesan penolakan ditampilkan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-42"></a>

#### BB-42 — Item tambahan nonaktif tidak dipilih untuk checkout baru

**Peran dan laman:** Admin · /admin/item-tambahan; pelanggan A · /checkout.

**Prasyarat:** Item tambahan uji aktif yang belum dipilih untuk checkout baru; perubahan hanya pada lingkungan uji.

1. Nonaktifkan item uji melalui panel admin.
2. Sebagai A buat keranjang baru dan buka checkout.
3. Cari item uji pada daftar tambahan.

**Hasil yang diharapkan:** Item yang dinonaktifkan tidak ditawarkan untuk checkout baru; pesanan lama yang pernah memakainya tetap menyimpan rincian lama.

**Yang dicatat:** Catat status item dan apakah muncul; periksa P3 bila tersedia.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-43"></a>

#### BB-43 — Voucher uji berlaku dan tidak berlaku

**Peran dan laman:** Admin · `/admin/voucher-sewa`; pelanggan A · `/checkout`.

**Prasyarat:** admin membuat atau sudah memiliki voucher uji aktif, berlaku,
kuota tersedia, dan memenuhi syarat; siapkan keranjang uji terpisah. Jangan
mengubah voucher asli. Ketahui nilai, cakupan dan syarat voucher uji.
1. Pelanggan membuka checkout dan memasukkan kode voucher uji valid; periksa
   estimasi dan rincian potongan.
2. Ganti dengan kode fiktif yang tidak ada dan coba periksa/kirim.
3. Kembalikan kode valid jika ingin menyelesaikan checkout uji terpisah.

**Output diharapkan:** kode valid memberi estimasi potongan sesuai aturan dan
cakupannya; kode tidak dikenal ditolak dengan penjelasan dan tidak membuat
pesanan. Total akhir yang tersimpan harus konsisten dengan potongan yang berlaku.
Menguji kode di checkout saja tidak membuktikan pemakaian sudah tersimpan.

**Yang dicatat:** potongan valid, pesan kode tidak valid, serta total. Jangan gunakan kode milik pelanggan asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### Kelompok 4. Profil dan alamat

A dan B untuk perubahan yang aman; C/D khusus uji sekali pakai untuk penonaktifan. BB-49 memerlukan pesanan D yang masih berjalan. Gunakan alamat fiktif.

<a id="bb-44"></a>

#### BB-44 — Ubah nama profil pelanggan

**Peran dan laman:** Pelanggan A · /profile/edit → Data pribadi.

**Prasyarat:** Database uji; A masuk; catat nama awal secara privat.

1. Buka /profile/edit dan temukan Data pribadi.
2. Ubah hanya Nama lengkap menjadi nama fiktif lain; jangan mengubah email atau nomor.
3. Pilih Simpan data pribadi. Buka /customer/profile, lalu kembali ke /profile/edit.

**Hasil yang diharapkan:** Nama baru tetap tampil di profil dan form; data akun lain tidak berubah.

**Yang dicatat:** Tuliskan apakah nama baru bertahan; tidak perlu mengirim nama asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

**Skenario keamanan tambahan, hanya setelah lingkungan terisolasi siap:** gunakan akun uji dan dua email uji yang Anda kendalikan. Pastikan perubahan email ditolak bila kata sandi kosong atau salah, lalu diterima dengan kata sandi yang benar. Jika Google sebelumnya tertaut, pastikan ada pemberitahuan bahwa tautan dilepas. Ulangi pada profil admin dengan akun uji terpisah. Perubahan email membatalkan token reset terkait dan mengubah cara masuk/pemulihan; jangan gunakan akun atau email produksi. Catat skenario ini secara terpisah; hasil BB-44 lama tidak otomatis membuktikannya.

<a id="bb-45"></a>

#### BB-45 — Nomor HP profil sudah dipakai

**Peran dan laman:** Pelanggan B · /profile/edit → Data pribadi.

**Prasyarat:** A dan B berbeda; masing-masing memiliki nomor uji; jangan gunakan nomor orang lain.

1. Masuk sebagai B; buka /profile/edit.
2. Ubah Nomor HP menjadi nomor uji milik A dengan format yang disediakan form; simpan.
3. Periksa pesan dan buka lagi profil B.

**Hasil yang diharapkan:** Perubahan ditolak karena nomor sudah dipakai; nomor B semula tidak berubah.

**Yang dicatat:** Pesan validasi saja; jangan kirim nomor.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-46"></a>

#### BB-46 — Ubah kata sandi saat masuk

**Peran dan laman:** Pelanggan A · /profile/edit → Ganti kata sandi → /login.

**Prasyarat:** Akun uji dapat diakses; perubahan memengaruhi cara masuk. Simpan kedua kata sandi secara privat.

1. Isi kata sandi saat ini dengan nilai yang salah, isi kata sandi baru dan konfirmasinya, lalu pilih Perbarui kata sandi.
2. Periksa penolakan; kemudian isi kata sandi saat ini dengan benar dan kata sandi baru dengan konfirmasi sama, lalu simpan.
3. Keluar, coba masuk dengan kata sandi lama sekali, lalu dengan kata sandi baru.

**Hasil yang diharapkan:** Kata sandi saat ini yang salah ditolak tanpa perubahan; yang benar memperbarui kata sandi. Kata sandi lama gagal dan kata sandi baru berhasil.

**Pemeriksaan tambahan setelah lingkungan terisolasi siap:** periksa bahwa galat tertaut ke kolom yang sesuai, termasuk dengan teknologi bantu jika tersedia. Tautan reset yang diminta sebelum perubahan sandi yang berhasil seharusnya tidak dapat digunakan lagi. Perubahan internal untuk melindungi sandi hasil reset dari permintaan yang berjalan bersamaan memerlukan tes teknis MySQL terisolasi; BB-46 biasa tidak membuktikan perlindungan konkurensi.

**Yang dicatat:** Laporkan hanya berhasil/gagal tiap langkah; jangan kirim kata sandi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-47"></a>

#### BB-47 — Foto profil: unggah dan hapus

**Peran dan laman:** Pelanggan A · /profile/edit → Data pribadi.

**Prasyarat:** Akun dan penyimpanan uji; gambar JPG/PNG kecil fiktif ≤2 MB; jangan gunakan foto orang.

1. Pilih gambar pada pengaturan foto, lalu simpan data pribadi.
2. Buka /customer/profile dan periksa gambar.
3. Kembali ke edit, pilih Hapus foto profil dan konfirmasi bila diminta.
4. Buka profil lagi.

**Hasil yang diharapkan:** Foto uji terlihat setelah disimpan; setelah dihapus tampilan kembali ke avatar bawaan. Tidak ada foto akun lain berubah.

**Yang dicatat:** Catat apakah foto muncul dan hilang; jangan kirim foto pribadi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-48"></a>

#### BB-48 — Nonaktifkan akun pelanggan khusus uji

**Peran dan laman:** Pelanggan C sekali pakai · /profile/edit → Hapus akun.

**Prasyarat:** BAHAYA: hanya database uji, akun C yang boleh dinonaktifkan, kata sandi diketahui, tanpa pesanan aktif; bukan A/B/admin atau akun produksi.

1. Masuk sebagai C, buka Hapus akun dan coba kata sandi salah pada kontrol Nonaktifkan akun.
2. Pastikan ditolak dan masih masuk.
3. Lalu isi kata sandi C yang benar dan konfirmasi penonaktifan.
4. Coba masuk kembali sebagai C.

**Hasil yang diharapkan:** Kata sandi salah tidak menonaktifkan; kata sandi benar menonaktifkan akun dan mengakhiri sesi. C tidak dapat masuk kembali. Data transaksi tidak otomatis dianggap terhapus.

**Yang dicatat:** Catat hasil tanpa membagikan sandi; jangan menonaktifkan ulang akun yang sama.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-49"></a>

#### BB-49 — Cegah nonaktifkan akun dengan pesanan berjalan

**Peran dan laman:** Pelanggan D sekali pakai · /profile/edit → Hapus akun.

**Prasyarat:** Database uji; D memiliki unit pending/confirmed yang belum returned; sandi D diketahui. Jangan gunakan akun nyata.

1. Masuk sebagai D, buka Hapus akun.
2. Isi sandi D yang benar dan konfirmasi.
3. Periksa pesan dan kembali ke pesanan D.

**Hasil yang diharapkan:** Akun tidak dinonaktifkan; pesan menjelaskan masih ada pesanan berjalan, sesi dan akses pesanan tetap tersedia.

**Yang dicatat:** Catat pesan dan status; jangan batalkan pesanan nyata demi kasus ini.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-50"></a>

#### BB-50 — Alamat pelanggan uji

**Peran dan laman:** Pelanggan A · `/customer/addresses` → halaman tambah/edit alamat.

**Prasyarat:** database uji; akun A; data alamat dan nomor fiktif. Jangan menghapus alamat asli untuk menyiapkan kasus ini.

1. Masuk sebagai A dan buka `/customer/addresses`.
2. Pilih kontrol menambah alamat yang tersedia; kosongkan salah satu kolom wajib dan coba simpan.
3. Isi data fiktif sesuai kolom yang tampil, simpan, kemudian kembali ke daftar.
4. Buka alamat yang baru dibuat, ubah bagian keterangan uji dan simpan; periksa kembali daftar.

**Output diharapkan:** isian wajib kosong dicegah/ditolak; data yang valid tersimpan dan perubahan alamat uji dapat dilihat oleh A. Catat bila form membutuhkan data yang belum disiapkan; jangan menebak format.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-51"></a>

#### BB-51 — Jadikan alamat lain sebagai alamat utama

**Peran dan laman:** Pelanggan A · /customer/addresses.

**Prasyarat:** A memiliki dua alamat fiktif uji; catat yang utama sebelum mulai.

1. Buka daftar alamat A dan lihat penanda Alamat utama.
2. Pada alamat uji yang belum utama, tekan Jadikan utama.
3. Buka kembali daftar dan /customer/profile.

**Hasil yang diharapkan:** Alamat yang dipilih menjadi utama; penanda berpindah dan hanya satu alamat menjadi utama.

**Yang dicatat:** Catat label uji dan penanda, bukan alamat atau nomor.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-52"></a>

#### BB-52 — Hapus alamat utama uji

**Peran dan laman:** Pelanggan A · /customer/addresses.

**Prasyarat:** BAHAYA: hanya alamat fiktif A, minimal dua alamat uji; jangan gunakan alamat asli.

1. Buka daftar dan catat dua label uji dan alamat mana yang utama.
2. Pada alamat utama uji pilih Hapus alamat dan konfirmasi Ya, hapus alamat.
3. Periksa daftar dan penanda alamat utama.

**Hasil yang diharapkan:** Alamat yang dihapus tidak ada di daftar; jika alamat lain masih ada, salah satunya menjadi utama.

**Yang dicatat:** Catat label saja dan jumlah sebelum/sesudah.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### Kelompok 5. Perubahan unit, desain, jadwal, pembatalan dan pengembalian

Gunakan unit terpisah sesuai prasyarat, bukan P1 yang sudah selesai. BB-61 memerlukan P2 dibatalkan pada BB-60. Untuk BB-63 pilih hanya unit uji karena kotak dapat tercentang sejak awal.

<a id="bb-53"></a>

#### BB-53 — Revisi pratinjau desain

**Peran dan laman:** Admin dan pelanggan A · detail unit uji terpisah → bagian pratinjau desain.

**Prasyarat:** unit uji lain sudah dikonfirmasi dan admin sudah mengunggah
pratinjau; jangan gunakan P1 yang sudah disetujui pada BB-22.
1. Pemilik unit membuka pratinjau, meminta revisi dengan catatan uji.
2. Admin memeriksa status/catatan, lalu mengunggah pratinjau baru.
3. Pelanggan memeriksa pratinjau terbaru dan menyetujuinya.

**Output diharapkan:** permintaan revisi tercatat dan terlihat bagi admin;
pratinjau terbaru dapat ditinjau dan disetujui. Versi yang sudah ditanggapi
tidak boleh diperlakukan sebagai persetujuan pratinjau terbaru.

**Yang dicatat:** versi/catatan revisi uji dan status masing-masing peran.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-54"></a>

#### BB-54 — Pemilik mengubah detail unit sebelum pengerjaan

**Peran dan laman:** Pelanggan A · /sewa → detail unit P5.

**Prasyarat:** Unit P5 uji sudah dikonfirmasi, masih menunggu pengerjaan, belum ada pembayaran terverifikasi dan desain belum disetujui.

1. Catat ucapan dan nama penerima uji yang lama.
2. Pada bagian Jadwal, ucapan, dan serah terima ubah ucapan atau nama menjadi data fiktif baru.
3. Pilih Simpan perubahan data unit. Buka kembali unit dan lihat riwayat; admin periksa perubahan.

**Hasil yang diharapkan:** Data baru tersimpan dan tercatat di riwayat; admin dapat melihat pembaruan. Tanggal dan nomor pesanan tidak berubah.

**Yang dicatat:** Catat perubahan uji dan status awal; jangan bagikan data penerima asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-55"></a>

#### BB-55 — Detail unit tidak dapat diubah setelah pembayaran terverifikasi

**Peran dan laman:** Pelanggan A · /sewa → detail unit P6.

**Prasyarat:** P6 khusus uji memiliki pembayaran bersih terverifikasi lebih dari nol (belum dikembalikan seluruhnya). Jangan paksa permintaan jika form tidak tersedia.

1. Buka detail P6 dan periksa apakah kontrol ubah data disediakan.
2. Jika ditawarkan, coba mengubah ucapan dan menyimpannya; jika tidak ditawarkan, catat kondisi itu.
3. Periksa kembali ucapan dan riwayat.

**Hasil yang diharapkan:** Perubahan data unit tidak berhasil setelah pembayaran terverifikasi; form dicegah atau server menolak. Data lama tetap.

**Yang dicatat:** Catat bentuk penolakan dan status; jangan membuat pembayaran nyata.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-56"></a>

#### BB-56 — Tolak ongkos dan minta penawaran baru

**Peran dan laman:** Admin dan pelanggan A · detail unit P7 dengan antar/jemput.

**Prasyarat:** P7 uji memerlukan ongkos, belum disetujui/bayar, admin sudah mengirim penawaran.

1. A membuka penawaran ongkos dan mencatat nominal uji.
2. A mencoba menolak tanpa catatan; amati validasi.
3. Isi alasan uji, pilih Tolak dan minta penawaran baru.
4. Admin periksa pemberitahuan/riwayat lalu kirim penawaran baru; A periksa nominal baru.

**Hasil yang diharapkan:** Alasan wajib dicegah/ditolak bila kosong; penolakan tercatat, penawaran lama tidak dianggap disetujui dan pembayaran menunggu ongkos baru disetujui.

**Yang dicatat:** Catat penawaran lama, alasan uji dan penawaran baru.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-57"></a>

#### BB-57 — Perubahan jadwal

**Peran dan laman:** Pelanggan A dan Admin · detail unit uji terpisah dan pengajuan jadwal.

**Prasyarat:** unit uji aktif terpisah yang masih boleh mengajukan perubahan;
pilih tanggal baru yang tersedia.
1. Pelanggan mengajukan tanggal baru melalui detail unit; catat tanggal lama.
2. Sebelum keputusan admin, periksa jadwal unit.
3. Admin menyetujui pengajuan; periksa kembali jadwal dan riwayat pelanggan.

**Output diharapkan:** sebelum persetujuan tanggal lama masih berlaku; setelah
disetujui tanggal baru tercatat dan nomor pesanan tetap. Bila stok tanggal baru
tidak tersedia, pengajuan/persetujuan harus ditolak, bukan memindahkan jadwal.

**Yang dicatat:** tanggal lama, tanggal yang diusulkan, keputusan, dan tanggal setelahnya; semuanya data uji.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-58"></a>

#### BB-58 — Tolak pengajuan jadwal

**Peran dan laman:** Admin dan pelanggan A · detail unit dan pengajuan jadwal uji.

**Prasyarat:** unit uji aktif terpisah memiliki pengajuan tanggal baru yang
menunggu; catat tanggal awal. Pengajuan harus memenuhi syarat stok.
1. Sebagai admin buka pengajuan jadwal dan coba menolak tanpa alasan.
2. Masukkan alasan uji, lalu tolak pengajuan.
3. Sebagai pelanggan periksa tanggal dan alasan di riwayat.

**Output diharapkan:** penolakan tanpa alasan tidak diproses; dengan alasan,
pengajuan ditolak dan tanggal lama tetap berlaku serta alasan dapat diperiksa.

**Yang dicatat:** hasil tanpa alasan dan hasil dengan alasan uji serta tanggal setelah keputusan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-59"></a>

#### BB-59 — Tarik pengajuan perubahan jadwal

**Peran dan laman:** Pelanggan A dan Admin · detail unit P8.

**Prasyarat:** Unit uji aktif memiliki pengajuan jadwal yang masih menunggu dan belum diputuskan.

1. Catat tanggal lama dan tanggal usulan.
2. Sebagai A pilih kontrol untuk menarik pengajuan.
3. Periksa tanggal pada unit dan periksa notifikasi/admin.

**Hasil yang diharapkan:** Pengajuan tertarik; tanggal lama tetap berlaku dan admin mendapat informasi pengajuan ditarik. Jika sudah diputuskan, jangan mengharapkan dapat ditarik.

**Yang dicatat:** Catat tanggal dan status pengajuan, bukan nomor pesanan nyata.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-60"></a>

#### BB-60 — Pembatalan unit terpisah (P2)

**Peran dan laman:** Pelanggan A dan Admin · detail unit P2 yang berbeda dari P1.

**Prasyarat:** buat pesanan uji baru P2; unit belum diserahkan. Jangan memakai P1.
1. Sebagai pelanggan A, buka unit P2.
2. Coba pembatalan tanpa alasan/konfirmasi yang wajib, jika kontrol ditawarkan.
3. Berikan alasan uji dan konfirmasi sesuai petunjuk, lalu batalkan.
4. Periksa status dan riwayat unit di A dan Admin.

**Output diharapkan:** isian wajib yang kosong ditolak; pembatalan valid tercatat
beserta alasan dan status unit berubah. Ini mengubah data dan reservasi; tidak
menguji pengembalian uang otomatis. Jika kontrol pembatalan tidak ditawarkan,
catat kondisi unit dan tandai terhalang/gagal sesuai prasyaratnya.

**Yang dicatat:** status dan alasan uji sebelum/sesudah; gunakan P2 sehingga alur P1 tidak rusak.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-61"></a>

#### BB-61 — Pesan ulang unit yang dibatalkan

**Peran dan laman:** Pelanggan A · detail unit P2 yang dibatalkan → checkout.

**Prasyarat:** P2 uji dibatalkan; produk dan warna masih aktif dan tersedia; keranjang A disiapkan.

1. Buka unit P2 dan pilih kontrol pesan ulang jika tersedia.
2. Periksa unit yang ditambahkan dan halaman checkout.
3. Periksa tanggal lama tidak otomatis menjadi tanggal baru; tentukan tanggal yang tersedia jika ingin meneruskan.

**Hasil yang diharapkan:** Produk/warna yang masih tersedia dimasukkan kembali; pengguna diminta memilih tanggal baru. Ini belum membuat pesanan baru sampai checkout dikirim.

**Yang dicatat:** Catat produk dan status tanggal tanpa mengirim pesanan lagi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-62"></a>

#### BB-62 — Admin membatalkan karena kesalahan penjual

**Peran dan laman:** Admin · /admin/sewa → detail unit P13; pelanggan A · unit P13.

**Prasyarat:** P13 khusus uji, belum diserahkan; jangan gunakan P1 yang sedang dipakai.

1. Pada unit P13 buka Batalkan unit.
2. Pilih tanggung jawab penjual, isi alasan fiktif, lalu konfirmasi tindakan jika ditawarkan.
3. Periksa status dan riwayat di admin serta pelanggan.

**Hasil yang diharapkan:** Unit dibatalkan dan alasan/tanggung jawab tercatat; bila ada pembayaran, pengembalian ditindaklanjuti secara manual, bukan transfer otomatis.

**Yang dicatat:** Catat status, tanggung jawab dan arahan tanpa mengirim data pesanan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-63"></a>

#### BB-63 — Pengembalian beberapa papan

**Peran dan laman:** Admin · /admin/jadwal-sewa → bagian papan belum ditandai kembali.

**Prasyarat:** Minimal dua unit uji yang sudah diserahkan dan memenuhi syarat kembali; database uji.

1. Buka /admin/jadwal-sewa dan cari bagian papan belum ditandai kembali. Lembar cetak pengembalian terpisah dan bukan form untuk mengubah status.
2. Perhatikan bahwa kotak mungkin sudah tercentang; hapus centang pada semua unit lain. Centang hanya dua unit uji yang sudah diserahkan.
3. Periksa ulang pilihan, lalu pilih **Tandai pilihan kembali** satu kali.
4. Periksa hasil serta detail masing-masing unit.

**Hasil yang diharapkan:** Dua unit yang dipilih dan memenuhi syarat ditandai kembali dan perubahan tercatat per unit. Perlakuan unit yang tidak lagi memenuhi syarat belum teruji pada langkah ini; jangan menganggapnya lulus.

**Yang dicatat:** Catat jumlah berhasil/dilewati serta status awal/akhir tanpa data nyata.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-64"></a>

#### BB-64 — Lembar jadwal harian

**Peran dan laman:** Admin · /admin/jadwal-sewa → lembar harian.

**Prasyarat:** Unit uji terkonfirmasi memiliki tanggal penerimaan yang diketahui; harus ada serah terima pada hari itu agar tautannya muncul.

1. Buka halaman jadwal sewa, tampilkan bulan dengan tanggal penerimaan unit, dan cari kartu tanggal tersebut.
2. Pilih **Lembar serah terima** pada kartu tanggal itu. Tautan hanya muncul jika ada unit serah terima hari itu; lembar ini bukan lembar pengembalian.
3. Bandingkan unit dan tanggal dengan rincian admin.

**Hasil yang diharapkan:** Lembar untuk tanggal yang dipilih terbuka dan menampilkan unit uji yang sesuai; data lain tidak berubah.

**Yang dicatat:** Catat tanggal uji dan kecocokan; tidak perlu mencetak data pribadi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### Kelompok 6. Pembayaran, refund dan buku kas

Semua tindakan hanya simulasi di database dan storage terisolasi. BB-71 memerlukan BB-70; gunakan unit terpisah agar tidak merusak alur utama. Refund hanya pencatatan, bukan transfer.

<a id="bb-65"></a>

#### BB-65 — Format berkas bukti tidak valid

**Peran dan laman:** Pelanggan A · `/sewa` → detail unit uji → bagian pembayaran.

**Prasyarat:** unit uji dikonfirmasi, bisa menerima pembayaran, dan belum
memiliki pembayaran pertama; ongkos yang diperlukan sudah disetujui. Siapkan
berkas teks `.txt` tanpa data pribadi dan nominal yang memenuhi aturan DP.
1. Di halaman unit pilih berkas teks sebagai bukti pembayaran.
2. Jika pemilih/halaman memungkinkan, coba kirim.
3. Periksa pesan validasi dan riwayat pembayaran.

**Output diharapkan:** pemilih mencegah pemilihan atau sistem menolak berkas
bukan gambar yang didukung; tidak ada pembayaran baru yang tercatat. Jangan
mengubah ekstensi berkas untuk menyamarkan jenisnya.

**Yang dicatat:** apakah pemilih mencegah file atau pesan validasi muncul, serta apakah riwayat bertambah.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-66"></a>

#### BB-66 — Admin menolak bukti pembayaran

**Peran dan laman:** Admin · /admin/sewa → unit P9 → Pembayaran; pelanggan A · unit P9.

**Prasyarat:** Bukti gambar uji menunggu verifikasi pada unit terpisah; belum ada transfer nyata.

1. Admin mencoba Tolak bukti tanpa alasan dan amati validasi.
2. Isi alasan uji, pilih Tolak bukti.
3. Pelanggan membuka detail unit dan memeriksa status serta alasan.

**Hasil yang diharapkan:** Bukti kosong-alasan tidak ditolak hingga alasan diisi; bukti kemudian berstatus ditolak dan alasan terlihat; tidak tercatat sebagai pembayaran terverifikasi.

**Yang dicatat:** Catat status dan alasan fiktif; jangan bagikan bukti.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-67"></a>

#### BB-67 — Verifikasi bukti berkelompok

**Peran dan laman:** Admin · /admin/sewa → panel verifikasi bukti.

**Prasyarat:** Dua bukti uji berbeda berstatus menunggu dan layak diverifikasi; data/penyimpanan uji. Verifikasi benar-benar menulis kas.

1. Catat masing-masing nominal dan status awal kedua bukti.
2. Centang dua bukti yang layak dalam panel; periksa jumlah terpilih.
3. Pilih Verifikasi pilihan sekali.
4. Buka rincian hasil dan buku kas pada periode yang sesuai.

**Hasil yang diharapkan:** Kedua bukti yang valid berubah menjadi terverifikasi; satu pemasukan terkait per bukti dan ringkasan hasil tampil. Perlakuan bukti yang tidak lagi layak belum teruji pada langkah ini; jangan menganggapnya lulus.

**Yang dicatat:** Catat dua status dan jumlah pemasukan; tidak melakukan transfer.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-68"></a>

#### BB-68 — Koreksi nominal pembayaran terverifikasi

**Peran dan laman:** Admin · /admin/sewa → rincian unit P10 → Pembayaran.

**Prasyarat:** Pembayaran uji sudah terverifikasi, ada catatan kas terkait; pilih nominal baru positif yang tidak melampaui sisa tagihan dan belum ada refund yang dilanggar.

1. Catat nominal lama, tagihan, dan baris pemasukan kas.
2. Buka Koreksi nominal pembayaran, isi nominal baru yang valid dan alasan uji, lalu pilih Simpan koreksi.
3. Periksa riwayat koreksi pada unit dan nominal pemasukan di buku kas; pelanggan periksa rincian.

**Hasil yang diharapkan:** Nominal dan catatan kas terkait diperbarui; riwayat lama→baru dan alasan tersedia; tidak dibuat pemasukan duplikat.

**Yang dicatat:** Catat angka lama/baru dan jumlah baris kas, tanpa data pribadi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-69"></a>

#### BB-69 — Tolak koreksi nominal yang tidak berubah atau terlalu besar

**Peran dan laman:** Admin · detail pembayaran terverifikasi uji P11.

**Prasyarat:** P11 uji dan total/sisa diketahui. Jangan gunakan pembayaran nyata.

1. Buka Koreksi nominal pembayaran, isi nominal sama dengan nilai sekarang dan alasan uji; coba simpan.
2. Kemudian coba nominal yang melampaui tagihan sesuai batas form; jika browser mencegah, catat.
3. Periksa lagi nominal dan buku kas.

**Hasil yang diharapkan:** Koreksi yang sama atau melebihi batas ditolak/dicegah; nominal dan baris kas tidak berubah.

**Yang dicatat:** Catat pesan/batas serta angka sebelum/sesudah.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-70"></a>

#### BB-70 — Catat pengembalian dana sebagian

**Peran dan laman:** Admin · detail pembayaran terverifikasi uji P12 → Catat pengembalian dana; /admin/buku-kas.

**Prasyarat:** Satu-satunya pembayaran terverifikasi unit uji sebesar Rp100.000, belum ada refund; tidak ada uang sungguhan. Simulasikan pengembalian hanya dalam data uji sebelum mencentang konfirmasi. Pengembalian di aplikasi adalah pencatatan manual, bukan transfer.

1. Buka Catat pengembalian dana pada bukti uji; isi Rp40.000 dan alasan fiktif.
2. Centang konfirmasi dan pilih Catat pengembalian sekali.
3. Periksa riwayat unit, jumlah pembayaran bersih, dan buku kas periode saat ini.
4. Periksa rincian yang dilihat pelanggan A.

**Hasil yang diharapkan:** Pengembalian Rp40.000 tercatat satu kali; pembayaran bersih berkurang menjadi Rp60.000 dan satu pengeluaran terkait muncul di buku kas. Tidak membuktikan uang berpindah.

**Yang dicatat:** Catat angka dan jumlah baris saja; jangan kirim bukti pembayaran.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-71"></a>

#### BB-71 — Tolak pengembalian melebihi sisa

**Peran dan laman:** Admin · detail pembayaran uji P12.

**Prasyarat:** BB-70 berhasil; dari Rp100.000 telah dicatat refund Rp40.000 sehingga sisa refund Rp60.000.

1. Pada pembayaran yang sama coba isi refund Rp60.001 dan alasan uji.
2. Jika browser mencegah input, catat; jika bisa dikirim, amati penolakan.
3. Periksa riwayat dan buku kas.

**Hasil yang diharapkan:** Refund berlebih dicegah/ditolak; jumlah refund tetap Rp40.000 dan tidak muncul pengeluaran baru.

**Yang dicatat:** Catat nominal dan hasil validasi; jangan menyiasati pembatasan browser.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-72"></a>

#### BB-72 — Serah terima sebelum lunas

**Peran dan laman:** Admin · `/admin/sewa` → detail unit uji yang belum lunas.

**Prasyarat:** unit uji terpisah dengan desain disetujui, progres siap, tetapi
belum lunas terverifikasi. Gunakan bukti uji jika pembayaran parsial dibutuhkan.
1. Sebagai admin buka detail unit dan cari tindakan serah terima.
2. Jika tindakan tersedia, coba jalankan; bila tersembunyi/nonaktif, catat itu.
3. Periksa status dan riwayat unit.

**Output diharapkan:** serah terima tidak berhasil sebelum lunas terverifikasi;
status tidak berubah menjadi diserahkan. Jika aksi dapat dikirim, sistem
menampilkan alasan penolakan. Tidak ada pembayaran nyata.

**Yang dicatat:** apakah tombol tersedia/nonaktif dan apakah status unit berubah.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-73"></a>

#### BB-73 — Catatan kas manual dan ekspor CSV

**Peran dan laman:** Admin · `/admin/buku-kas` → file CSV yang diunduh secara lokal.

**Prasyarat:** database uji dan data kas fiktif; tindakan menyimpan catatan ke database. Jangan gunakan ini untuk transaksi nyata.

1. Pilih periode dan tanggal yang mencakup hari uji; tekan **Tampilkan**.
2. Pada **Tambah catatan manual**, pilih **Pengeluaran**, isi tanggal uji, kategori, nominal positif, dan catatan fiktif, lalu pilih **Simpan catatan**.
3. Periksa catatan dan nominal dalam periode tersebut. Tekan **Unduh CSV periode ini**.
4. Buka file CSV di komputer sendiri dan periksa apakah catatan uji muncul. Jangan membagikan file yang berisi data lain.

**Output diharapkan:** satu catatan uji tersimpan dengan jenis/nominal yang benar dan tercantum pada file periode yang dipilih. Jangan menyimpulkan rekonsiliasi seluruh laporan keuangan sudah selesai.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-74"></a>

#### BB-74 — Pengaturan pembayaran uji

**Peran dan laman:** Admin · /admin/pengaturan-pembayaran-sewa.

**Prasyarat:** Hanya lingkungan uji dengan storage uji; jangan mengubah QRIS atau nomor usaha produksi. Gunakan gambar bertuliskan QRIS UJI yang bukan kode pembayaran.

1. Buka Pengaturan pembayaran, isi instruksi fiktif dan nomor uji sesuai format yang diminta.
2. Unggah gambar uji dan pilih Simpan pengaturan.
3. Buka kembali halaman lalu buka bagian Pembayaran pada unit uji yang sudah terkonfirmasi, ongkos disetujui jika perlu, dan masih dapat mengirim pembayaran.

**Hasil yang diharapkan:** Instruksi uji tersimpan dan gambar uji tersedia pada halaman pembayaran yang memerlukannya; tidak ada pembayaran atau pesan yang dikirim.

**Yang dicatat:** Catat apakah gambar dan teks tampil; jangan bagikan nomor atau QRIS asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-75"></a>

#### BB-75 — Validasi pengaturan pembayaran

**Peran dan laman:** Admin · /admin/pengaturan-pembayaran-sewa.

**Prasyarat:** Lingkungan uji; catat pengaturan uji awal; file gambar fiktif.

1. Isi nomor WhatsApp tidak sesuai format dan coba simpan.
2. Jika ada QRIS uji, coba memilih unggah baru sekaligus hapus QRIS, lalu simpan.
3. Periksa pesan dan keadaan sebelumnya.

**Hasil yang diharapkan:** Nomor dengan format salah ditolak; unggah dan hapus secara bersamaan ditolak; pengaturan valid sebelumnya tidak berubah.

**Yang dicatat:** Catat pesan tanpa membagikan nomor atau gambar.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### Kelompok 7. Suka, privasi, notifikasi dan audit

Pakai sesi berbeda untuk A, B, admin dan tamu. BB-81 memerlukan berkas uji dari kasus sebelumnya; jangan membagikan tautan atau gambar.

<a id="bb-76"></a>

#### BB-76 — Suka dan batalkan suka produk

**Peran dan laman:** Pelanggan A · / → kartu atau detail produk aktif.

**Prasyarat:** Produk aktif khusus uji yang belum disukai A; catat hitungan awal; akun A masuk.

1. Buka produk uji dan lihat tombol/ikon suka serta hitungan awal.
2. Tekan kontrol suka sekali dan catat keadaan dan hitungannya.
3. Tekan lagi untuk membatalkan dan periksa keadaan/hitungan.

**Hasil yang diharapkan:** Suka A bertambah satu bila sebelumnya belum suka, lalu kembali ke hitungan semula ketika dibatalkan; tidak perlu reload otomatis.

**Yang dicatat:** Catat angka awal, setelah, dan sesudah pembatalan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-77"></a>

#### BB-77 — Tautan suka untuk tamu dan privasi

**Peran dan laman:** Pelanggan A · /sewa → detail pesanan uji → Suka publik; jendela tamu · tautan itu.

**Prasyarat:** Pesanan uji milik A; sesi tamu terpisah. Tautan mengandung token: tetap privat dan jangan mengirimnya keluar.

1. Buka detail pesanan uji, tekan Buat tautan suka, dan salin tautannya secara lokal ke jendela tamu.
2. Periksa isi halaman tamu lalu tekan Beri suka; periksa hitungan.
3. Tekan Batalkan suka dan periksa hitungan lagi.
4. Kembali ke A, pilih Nonaktifkan tautan, lalu buka ulang tautan yang sama di tamu.

**Hasil yang diharapkan:** Tamu dapat menyukai tanpa login, lalu membatalkan; halaman tidak menampilkan rincian/identitas pemilik. Setelah dinonaktifkan tautan lama tidak dapat diakses.

**Yang dicatat:** Catat angka dan apakah akses ditolak, tanpa membagikan URL/token.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-78"></a>

#### BB-78 — Buka ringkasan pesanan dan privasinya

**Peran dan laman:** Pelanggan A/Admin · ringkasan P1; pelanggan B · URL yang sama.

**Prasyarat:** P1 uji milik A; A dan B sesi terpisah. Jangan bagikan alamat URL.

1. Dari detail P1, A memilih **Ringkasan cetak**. Periksa produk, nominal dan status menggunakan data uji.
2. Admin membuka P1 dan memilih **Ringkasan cetak**, lalu memeriksa isinya.
3. Buka alamat ringkasan yang sama di sesi B.

**Hasil yang diharapkan:** A dan admin dapat melihat ringkasan pesanan milik A; B tidak dapat melihat isinya. Jika kontrol tidak tersedia, tandai terhalang.

**Yang dicatat:** Catat akses berhasil/ditolak; jangan kirim ringkasan atau URL.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-79"></a>

#### BB-79 — Foto referensi pesanan hanya untuk pemilik dan admin

**Peran dan laman:** Pelanggan A · /checkout dan P4; Admin/B · detail/URL referensi.

**Prasyarat:** Gambar referensi fiktif tanpa data pribadi; P4 terpisah; sesi A, admin dan B; penyimpanan uji.

1. A menambahkan gambar pada Foto referensi desain saat checkout P4 dan mengirim sekali.
2. Admin membuka gambar pada detail P4; pemilik A juga mencoba dari halaman yang menyediakan kontrol.
3. Salin URL gambar secara privat lalu buka di sesi B.

**Hasil yang diharapkan:** Unggahan valid tersimpan; admin dan pemilik berwenang dapat melihatnya melalui fitur yang tersedia; B tidak dapat melihat gambar. Jika kontrol pemilik tidak ditampilkan, catat bagian itu terhalang.

**Yang dicatat:** Catat akses tiap peran; jangan bagikan gambar atau URL.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-80"></a>

#### BB-80 — Autorisasi gambar pratinjau desain

**Peran dan laman:** Admin/A/B · gambar pratinjau desain unit uji.

**Prasyarat:** P1 atau unit uji memiliki pratinjau; B adalah pelanggan lain; URL gambar tetap privat.

1. Sebagai A buka gambar pratinjau unit milik A; sebagai admin buka gambar yang sama.
2. Buka URL gambar secara privat pada sesi B.
3. Periksa hasil tanpa membagikan URL atau gambar.

**Hasil yang diharapkan:** Pemilik dan admin dapat melihat gambar yang ada; B ditolak dan tidak melihat isinya.

**Yang dicatat:** Catat hanya status berhasil/ditolak tiap peran.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-81"></a>

#### BB-81 — Akses foto referensi dan bukti tanpa login

**Peran dan laman:** Jendela tamu · URL privat bukti atau referensi uji.

**Prasyarat:** Pemilik/admin memiliki URL berkas uji yang valid; browser tamu tidak masuk; jangan bagikan URL.

1. Salin URL privat gambar uji dari sesi pemilik ke jendela tamu pada komputer yang sama.
2. Buka URL dan amati apakah gambar terlihat.

**Hasil yang diharapkan:** Tamu diarahkan masuk atau akses ditolak; isi gambar privat tidak ditampilkan.

**Yang dicatat:** Catat hanya hasil akses; jangan bagikan URL atau isi berkas.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-82"></a>

#### BB-82 — Akses halaman admin dari pelanggan

**Peran dan laman:** Pelanggan B · `/admin/dashboard`, `/admin/buku-kas`, `/admin/katalog`.

**Prasyarat:** masuk sebagai pelanggan B, bukan admin; gunakan instalasi uji. Uji hanya URL halaman, bukan melakukan perubahan.

1. Ketik satu per satu halaman admin di atas pada sesi B.
2. Perhatikan apakah dialihkan atau menerima pesan akses ditolak.
3. Periksa bahwa isi keuangan atau kontrol admin tidak terlihat oleh B.

**Output diharapkan:** pelanggan tidak dapat melihat/menggunakan halaman admin. Catat respons aktual tanpa data sensitif. Ini hanya pengujian dasar, bukan audit keamanan menyeluruh.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-83"></a>

#### BB-83 — Pencarian pesanan admin dan pelanggan

**Peran dan laman:** Admin · /admin/sewa; pelanggan A · /sewa.

**Prasyarat:** Minimal dua pesanan uji yang dapat dibedakan oleh istilah pencarian; jangan gunakan data asli.

1. Sebagai admin cari istilah yang cocok satu pesanan uji dan catat hasilnya.
2. Cari istilah yang tidak ada dan periksa keadaan kosong.
3. Sebagai A cari pesanan milik A dan periksa bahwa pesanan B tidak terlihat.

**Hasil yang diharapkan:** Pencarian mengembalikan hasil sesuai filter, keadaan kosong jelas, dan pelanggan hanya dapat melihat pesanannya sendiri.

**Yang dicatat:** Catat istilah uji dan jumlah hasil tanpa nomor pesanan asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-84"></a>

#### BB-84 — Notifikasi dalam aplikasi

**Peran dan laman:** Pelanggan A · `/customer/notifications`; Admin · `/admin/notifications`.

**Prasyarat:** ada notifikasi uji yang dibuat oleh tindakan sebelumnya, misalnya pada P1. Jangan menyimpulkan gagal jika tidak ada notifikasi yang prasyaratnya jelas.

1. Setelah tindakan admin pada P1, buka notifikasi dalam sesi A.
2. Cari pemberitahuan yang terkait dengan P1, lalu buka notifikasi melalui kontrol yang tersedia.
3. Periksa halaman tujuan dan kembali ke daftar. Periksa apakah status dibaca berubah jika tampilan menyediakannya.

**Output diharapkan:** notifikasi terkait terlihat pada penerima yang tepat, tindakan membuka tujuan yang berwenang, dan status baca berubah bila notifikasi ditandai dibaca. Tidak menguji pengiriman email/pesan WhatsApp.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-85"></a>

#### BB-85 — Audit aktivitas admin

**Peran dan laman:** Admin · /admin/audit.

**Prasyarat:** Sudah ada tindakan uji yang diaudit, misalnya tambah universitas pada BB-38 atau item tambahan pada BB-39.

1. Buka /admin/audit setelah satu tindakan uji.
2. Temukan entri berdasarkan waktu dan jenis tindakan menggunakan filter yang tersedia.
3. Bandingkan dengan tindakan yang baru dilakukan.

**Hasil yang diharapkan:** Jejak tindakan uji tercatat dengan jenis/waktu yang sesuai. Jangan menyimpulkan semua tindakan lain otomatis sudah diaudit.

**Yang dicatat:** Catat hanya jenis tindakan dan waktu, tanpa data atau nilai rahasia.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### Kelompok 8. Tampilan dan navigasi

Lakukan pada halaman yang sudah dapat dibuka; catat perangkat dan browser yang digunakan.

<a id="bb-86"></a>

#### BB-86 — Tampilan dan navigasi

**Peran dan laman:** Tamu/pelanggan/admin · `/`, `/keranjang`, detail unit, `/admin/dashboard`.

**Prasyarat:** katalog, halaman pesanan, dan panel admin dapat dibuka.
1. Uji di lebar desktop dan ponsel nyata atau emulasi browser; catat lebar dan
   browser. Buka katalog, keranjang, rincian unit dan panel admin.
2. Coba tab keyboard pada tautan dan tombol, buka/tutup dialog yang ada, dan
   coba tema terang/gelap.
3. Periksa gambar, teks, pesan validasi, fokus, dan apakah isi dapat digulir.

**Output diharapkan:** tombol/teks terbaca dan dapat dijangkau; fokus terlihat;
dialog bisa ditutup; isi penting tidak terpotong dan halaman tidak perlu
menggulir menyamping. Ini pemeriksaan manual dasar, bukan audit aksesibilitas
menyeluruh atau jaminan semua ukuran layar.

**Skenario gerak tambahan setelah aplikasi uji siap:** buka halaman login dan coba Lewati, lalu uji preferensi gerak dikurangi. Pada halaman yang panjang, coba gulir sentuh dan roda mouse, buka/tutup dialog, pindah halaman lalu kembali dengan tombol browser, dan gunakan tautan langsung ke isi dengan keyboard. Catat jika splash menutupi formulir, gulir terkunci, posisi melompat, tombol tertahan, atau fokus hilang. Bila memungkinkan, uji juga berkas animasi gagal dimuat pada lingkungan uji dan catat perangkat/browser. Ini skenario tambahan, bukan bukti yang sudah ada pada BB-86 lama.

**Yang dicatat:** perangkat/browser, layar mana, tombol yang tidak terlihat, dan hasil navigasi keyboard.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-87"></a>

#### BB-87 — Tema dan dialog dengan pilihan pengguna

**Peran dan laman:** Tamu/pelanggan/admin · halaman yang menyediakan tema dan dialog.

**Prasyarat:** Halaman uji dengan tombol tema/dialog; keyboard tersedia.

1. Pilih tema yang tersedia dan periksa teks, fokus dan kontras secara visual.
2. Buka dialog yang tersedia; coba tutup dengan tombolnya dan dengan Escape bila didukung.
3. Periksa bahwa tidak ada data tersimpan hanya karena dialog dibuka atau dibatalkan.

**Hasil yang diharapkan:** Kontrol dan teks tetap dapat digunakan; dialog dapat ditutup melalui kontrol yang disediakan, dan tindakan yang dibatalkan tidak tersimpan. Ini bukan audit aksesibilitas lengkap.

**Yang dicatat:** Catat perangkat, halaman, tema dan bagian yang sulit dibaca.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### Kelompok 9. Pemeriksaan teknis bersama pengelola

BB-88 dan BB-91 memakai terminal, bukan browser. BB-89 dan BB-90 memerlukan runner dan lingkungan yang terisolasi; schedule:list saja bukan bukti runner bekerja.

<a id="bb-88"></a>

#### BB-88 — Lihat daftar tugas penjadwal

**Peran dan laman:** PowerShell lokal · folder proyek.

**Prasyarat:** Tidak perlu menjalankan tugas; pastikan berada di folder proyek.

1. Jalankan php artisan schedule:list.
2. Periksa nama dan jadwal yang terlihat, tanpa menjalankan schedule:run atau schedule:work.

**Hasil yang diharapkan:** Daftar menampilkan expire-confirmations, expire-payments, remind, close-events, dan prune-notifications beserta jadwalnya. Daftar bukan bukti proses otomatis berjalan.

**Yang dicatat:** Catat nama yang muncul; tanpa menyalin konfigurasi rahasia.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-89"></a>

#### BB-89 — Penjadwal konfirmasi: bukti pelaksanaan terisolasi

**Peran dan laman:** Lingkungan uji terisolasi · jadwal, detail unit, dan pemantauan admin.

**Prasyarat:** BERISIKO: database, file dan notifikasi khusus uji; scheduler berjalan hanya setelah pengelola memastikan isolasi. Siapkan unit pending yang tenggatnya benar-benar terlewati; jangan mengubah jam server.

1. Catat status unit uji dan batas konfirmasinya.
2. Dengan bantuan pengelola, biarkan scheduler yang sudah dikonfigurasi berjalan melewati waktu jadwal dan amati bukti pelaksanaan yang tersedia.
3. Buka kembali unit dan periksa status serta stok tanggal.

**Hasil yang diharapkan:** Unit yang memenuhi kondisi kedaluwarsa diproses sesuai aturan dan tanggal dilepas; bukti waktu pelaksanaan ada. Jika lingkungan atau scheduler belum aman, terhalang.

**Yang dicatat:** Jangan menjalankan scheduler pada data yang belum diisolasi; catat status/waktu, bukan data pelanggan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-90"></a>

#### BB-90 — Penjadwal pengingat dan penutupan: bukti terisolasi

**Peran dan laman:** Lingkungan uji terisolasi · notifikasi dan rincian unit.

**Prasyarat:** BERISIKO: database, file, akun dan notifikasi khusus uji; pengelola menyiapkan unit yang memenuhi aturan masing-masing tugas dan runner berjalan.

1. Catat prasyarat dan status unit uji sebelum tugas.
2. Biarkan penjadwal mencapai waktunya dengan bantuan pengelola; cek notifikasi yang sesuai dan rincian unit setelahnya.
3. Catat tugas mana yang benar-benar berjalan dan periksa apakah perubahan sesuai kondisi unit.

**Hasil yang diharapkan:** Pengingat hanya terlihat bila kondisi pengingat terpenuhi; penutupan otomatis hanya terjadi pada unit yang memenuhi ketentuannya. Daftar jadwal atau menunggu sekali saja bukan bukti semua tugas berhasil.

**Yang dicatat:** Catat jenis tugas dan hasil; jika prasyarat tidak tersedia, terhalang.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

<a id="bb-91"></a>

#### BB-91 — Impor katalog: simulasi tanpa menulis

**Peran dan laman:** PowerShell lokal · folder proyek; /admin/katalog.

**Prasyarat:** Database uji dan folder gambar uji terpisah dari produksi; foto JPG/PNG buatan sendiri; harga uji ditetapkan. Baca docs/IMPOR-KATALOG.md sebelum lanjut.

1. Catat jumlah produk uji yang terlihat di /admin/katalog.
2. Dengan bantuan pengelola jalankan perintah impor folder uji dengan --dry-run dan harga uji, sesuai panduan impor; jangan gunakan --replace atau --force.
3. Baca ringkasan dan periksa kembali daftar produk.

**Hasil yang diharapkan:** Simulasi menampilkan rencana atau alasan validasi; tidak menulis produk/foto/varian baru. Impor sungguhan belum diuji.

**Yang dicatat:** Catat ringkasan tanpa data pribadi dan jumlah sebelum/sesudah; jangan bagikan foto.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

## F. Rekap hasil seluruh kasus

Isi setelah melaksanakan pengujian. Hitung setiap kasus satu kali, walaupun memiliki beberapa langkah. Gunakan catatan per langkah pada kasus bila hasilnya campuran.

| ID | Ringkasan hasil aktual / bukti aman | Status |
| --- | --- | --- |
| [BB-01](#bb-01) | … | Belum diuji |
| [BB-02](#bb-02) | … | Belum diuji |
| [BB-03](#bb-03) | … | Belum diuji |
| [BB-04](#bb-04) | … | Belum diuji |
| [BB-05](#bb-05) | … | Belum diuji |
| [BB-06](#bb-06) | … | Belum diuji |
| [BB-07](#bb-07) | … | Belum diuji |
| [BB-08](#bb-08) | … | Belum diuji |
| [BB-09](#bb-09) | … | Belum diuji |
| [BB-10](#bb-10) | … | Belum diuji |
| [BB-11](#bb-11) | … | Belum diuji |
| [BB-12](#bb-12) | … | Belum diuji |
| [BB-13](#bb-13) | … | Belum diuji |
| [BB-14](#bb-14) | … | Belum diuji |
| [BB-15](#bb-15) | … | Belum diuji |
| [BB-16](#bb-16) | … | Belum diuji |
| [BB-17](#bb-17) | … | Belum diuji |
| [BB-18](#bb-18) | … | Belum diuji |
| [BB-19](#bb-19) | … | Belum diuji |
| [BB-20](#bb-20) | … | Belum diuji |
| [BB-21](#bb-21) | … | Belum diuji |
| [BB-22](#bb-22) | … | Belum diuji |
| [BB-23](#bb-23) | … | Belum diuji |
| [BB-24](#bb-24) | … | Belum diuji |
| [BB-25](#bb-25) | … | Belum diuji |
| [BB-26](#bb-26) | … | Belum diuji |
| [BB-27](#bb-27) | … | Belum diuji |
| [BB-28](#bb-28) | … | Belum diuji |
| [BB-29](#bb-29) | … | Belum diuji |
| [BB-30](#bb-30) | … | Belum diuji |
| [BB-31](#bb-31) | … | Belum diuji |
| [BB-32](#bb-32) | … | Belum diuji |
| [BB-33](#bb-33) | … | Belum diuji |
| [BB-34](#bb-34) | … | Belum diuji |
| [BB-35](#bb-35) | … | Belum diuji |
| [BB-36](#bb-36) | … | Belum diuji |
| [BB-37](#bb-37) | … | Belum diuji |
| [BB-38](#bb-38) | … | Belum diuji |
| [BB-39](#bb-39) | … | Belum diuji |
| [BB-40](#bb-40) | … | Belum diuji |
| [BB-41](#bb-41) | … | Belum diuji |
| [BB-42](#bb-42) | … | Belum diuji |
| [BB-43](#bb-43) | … | Belum diuji |
| [BB-44](#bb-44) | … | Belum diuji |
| [BB-45](#bb-45) | … | Belum diuji |
| [BB-46](#bb-46) | … | Belum diuji |
| [BB-47](#bb-47) | … | Belum diuji |
| [BB-48](#bb-48) | … | Belum diuji |
| [BB-49](#bb-49) | … | Belum diuji |
| [BB-50](#bb-50) | … | Belum diuji |
| [BB-51](#bb-51) | … | Belum diuji |
| [BB-52](#bb-52) | … | Belum diuji |
| [BB-53](#bb-53) | … | Belum diuji |
| [BB-54](#bb-54) | … | Belum diuji |
| [BB-55](#bb-55) | … | Belum diuji |
| [BB-56](#bb-56) | … | Belum diuji |
| [BB-57](#bb-57) | … | Belum diuji |
| [BB-58](#bb-58) | … | Belum diuji |
| [BB-59](#bb-59) | … | Belum diuji |
| [BB-60](#bb-60) | … | Belum diuji |
| [BB-61](#bb-61) | … | Belum diuji |
| [BB-62](#bb-62) | … | Belum diuji |
| [BB-63](#bb-63) | … | Belum diuji |
| [BB-64](#bb-64) | … | Belum diuji |
| [BB-65](#bb-65) | … | Belum diuji |
| [BB-66](#bb-66) | … | Belum diuji |
| [BB-67](#bb-67) | … | Belum diuji |
| [BB-68](#bb-68) | … | Belum diuji |
| [BB-69](#bb-69) | … | Belum diuji |
| [BB-70](#bb-70) | … | Belum diuji |
| [BB-71](#bb-71) | … | Belum diuji |
| [BB-72](#bb-72) | … | Belum diuji |
| [BB-73](#bb-73) | … | Belum diuji |
| [BB-74](#bb-74) | … | Belum diuji |
| [BB-75](#bb-75) | … | Belum diuji |
| [BB-76](#bb-76) | … | Belum diuji |
| [BB-77](#bb-77) | … | Belum diuji |
| [BB-78](#bb-78) | … | Belum diuji |
| [BB-79](#bb-79) | … | Belum diuji |
| [BB-80](#bb-80) | … | Belum diuji |
| [BB-81](#bb-81) | … | Belum diuji |
| [BB-82](#bb-82) | … | Belum diuji |
| [BB-83](#bb-83) | … | Belum diuji |
| [BB-84](#bb-84) | … | Belum diuji |
| [BB-85](#bb-85) | … | Belum diuji |
| [BB-86](#bb-86) | … | Belum diuji |
| [BB-87](#bb-87) | … | Belum diuji |
| [BB-88](#bb-88) | … | Belum diuji |
| [BB-89](#bb-89) | … | Belum diuji |
| [BB-90](#bb-90) | … | Belum diuji |
| [BB-91](#bb-91) | … | Belum diuji |

Jumlah: Lulus … / 91 · Gagal … · Terhalang … · Belum diuji …

- Tanggal dan waktu: …
- Browser/perangkat dan ukuran layar: …
- Revisi aplikasi: …
- Lingkungan: database dan storage khusus uji / belum dipastikan

## G. Batas cakupan dan tindak lanjut

Kasus dalam panduan ini adalah rencana; tidak otomatis lulus. Penguji pernah melaporkan login Google berhasil dan email reset diterima, namun itu belum membuktikan semua langkah BB-04 dan BB-07 maupun kasus lain. Tes otomatis, pemeriksaan kode, dan `schedule:list` bukan bukti browser, OAuth, SMTP, scheduler atau layanan produksi berfungsi.

Panduan tidak mencakup setiap kombinasi, impor nyata, seluruh tenggat, aksesibilitas formal, pengujian serentak, beban, audit keamanan mendalam, backup–restore, email produksi, atau deployment. Hal-hal tersebut memerlukan rencana dan bukti tersendiri. Scheduler dapat mengubah pesanan dan notifikasi: jangan menjalankannya pada database yang belum diisolasi. Pembayaran di sini hanya simulasi; pencatatan refund tidak membuktikan uang berpindah. Jika ditemukan masalah yang berdampak pada data atau uang, hentikan dan minta bantuan.

## H. Peta nomor lama ke nomor baru

Gunakan tabel ini hanya untuk memindahkan catatan dari panduan sebelum penomoran ulang. Cocokkan judul dan hasil aktual terlebih dahulu; jangan menandai lulus bila hasilnya belum terbukti. Semua nomor di bagian A–G memakai **nomor baru**. Nomor pada dokumen `BLACKBOX-TESTING.md` adalah nomor versi lama.

<details>
<summary>Buka peta 91 nomor lama</summary>

| Nomor lama | Nomor baru | Kasus |
| --- | --- | --- |
| BB-01 | [BB-12](#bb-12) | Katalog tamu |
| BB-02 | [BB-01](#bb-01) | Daftar dan masuk pelanggan |
| BB-03 | [BB-13](#bb-13) | Pilih varian warna |
| BB-04 | [BB-14](#bb-14) | Keranjang dan ketersediaan |
| BB-05 | [BB-16](#bb-16) | Validasi checkout |
| BB-06 | [BB-19](#bb-19) | Checkout berhasil (P1) |
| BB-07 | [BB-20](#bb-20) | Admin mengonfirmasi P1 |
| BB-08 | [BB-21](#bb-21) | Perubahan tampil tanpa muat ulang otomatis |
| BB-09 | [BB-22](#bb-22) | Pratinjau dan persetujuan desain |
| BB-10 | [BB-23](#bb-23) | Penawaran ongkos (bersyarat) |
| BB-11 | [BB-24](#bb-24) | Validasi dan kirim bukti pembayaran |
| BB-12 | [BB-25](#bb-25) | Privasi pesanan dan bukti |
| BB-13 | [BB-26](#bb-26) | Verifikasi dan buku kas |
| BB-14 | [BB-27](#bb-27) | Progres sampai pengembalian |
| BB-15 | [BB-28](#bb-28) | Penilaian setelah selesai |
| BB-16 | [BB-60](#bb-60) | Pembatalan unit terpisah (P2) |
| BB-17 | [BB-57](#bb-57) | Perubahan jadwal |
| BB-18 | [BB-86](#bb-86) | Tampilan dan navigasi |
| BB-19 | [BB-02](#bb-02) | Nomor pelanggan duplikat (negatif) |
| BB-20 | [BB-17](#bb-17) | Tanggal pengembalian sebelum acara (batas/negatif) |
| BB-21 | [BB-53](#bb-53) | Revisi pratinjau desain |
| BB-22 | [BB-43](#bb-43) | Voucher uji berlaku dan tidak berlaku |
| BB-23 | [BB-36](#bb-36) | Produk nonaktif tersembunyi dari katalog |
| BB-24 | [BB-72](#bb-72) | Serah terima sebelum lunas |
| BB-25 | [BB-58](#bb-58) | Tolak pengajuan jadwal |
| BB-26 | [BB-65](#bb-65) | Format berkas bukti tidak valid |
| BB-27 | [BB-04](#bb-04) | Masuk dengan Google untuk akun terdaftar |
| BB-28 | [BB-05](#bb-05) | Akun Google belum terdaftar ditolak |
| BB-29 | [BB-06](#bb-06) | Batalkan masuk dengan Google |
| BB-30 | [BB-07](#bb-07) | Minta email dan ubah kata sandi |
| BB-31 | [BB-08](#bb-08) | Tautan reset yang sudah dipakai tidak berlaku lagi |
| BB-32 | [BB-09](#bb-09) | Email yang tidak terdaftar pada formulir reset |
| BB-33 | [BB-50](#bb-50) | Alamat pelanggan uji |
| BB-34 | [BB-84](#bb-84) | Notifikasi dalam aplikasi |
| BB-35 | [BB-38](#bb-38) | Tambah universitas dan tarif uji |
| BB-36 | [BB-73](#bb-73) | Catatan kas manual dan ekspor CSV |
| BB-37 | [BB-82](#bb-82) | Akses halaman admin dari pelanggan |
| BB-38 | [BB-18](#bb-18) | Ketentuan DP sama dengan aturan pembayaran |
| BB-39 | [BB-44](#bb-44) | Ubah nama profil pelanggan |
| BB-40 | [BB-45](#bb-45) | Nomor HP profil sudah dipakai |
| BB-41 | [BB-46](#bb-46) | Ubah kata sandi saat masuk |
| BB-42 | [BB-47](#bb-47) | Foto profil: unggah dan hapus |
| BB-43 | [BB-48](#bb-48) | Nonaktifkan akun pelanggan khusus uji |
| BB-44 | [BB-49](#bb-49) | Cegah nonaktifkan akun dengan pesanan berjalan |
| BB-45 | [BB-51](#bb-51) | Jadikan alamat lain sebagai alamat utama |
| BB-46 | [BB-52](#bb-52) | Hapus alamat utama uji |
| BB-47 | [BB-76](#bb-76) | Suka dan batalkan suka produk |
| BB-48 | [BB-77](#bb-77) | Tautan suka untuk tamu dan privasi |
| BB-49 | [BB-78](#bb-78) | Buka ringkasan pesanan dan privasinya |
| BB-50 | [BB-29](#bb-29) | Kategori katalog: tambah dan ubah |
| BB-51 | [BB-30](#bb-30) | Kategori yang masih berisi papan tidak dapat dihapus |
| BB-52 | [BB-31](#bb-31) | Produk katalog: tambah dan ubah |
| BB-53 | [BB-32](#bb-32) | Stok tidak bisa dikurangi saat ada reservasi |
| BB-54 | [BB-33](#bb-33) | Varian warna uji: tambah dan nonaktifkan |
| BB-55 | [BB-34](#bb-34) | Paket durasi dan kesesuaian tanggal |
| BB-56 | [BB-35](#bb-35) | Galeri foto produk uji |
| BB-57 | [BB-39](#bb-39) | Item tambahan: tambah dan masuk tagihan |
| BB-58 | [BB-40](#bb-40) | Harga item tambahan tidak mengubah pesanan lama |
| BB-59 | [BB-41](#bb-41) | Item tambahan sudah terpakai tidak dapat dihapus |
| BB-60 | [BB-79](#bb-79) | Foto referensi pesanan hanya untuk pemilik dan admin |
| BB-61 | [BB-54](#bb-54) | Pemilik mengubah detail unit sebelum pengerjaan |
| BB-62 | [BB-55](#bb-55) | Detail unit tidak dapat diubah setelah pembayaran terverifikasi |
| BB-63 | [BB-56](#bb-56) | Tolak ongkos dan minta penawaran baru |
| BB-64 | [BB-59](#bb-59) | Tarik pengajuan perubahan jadwal |
| BB-65 | [BB-61](#bb-61) | Pesan ulang unit yang dibatalkan |
| BB-66 | [BB-66](#bb-66) | Admin menolak bukti pembayaran |
| BB-67 | [BB-67](#bb-67) | Verifikasi bukti berkelompok |
| BB-68 | [BB-68](#bb-68) | Koreksi nominal pembayaran terverifikasi |
| BB-69 | [BB-69](#bb-69) | Tolak koreksi nominal yang tidak berubah atau terlalu besar |
| BB-70 | [BB-70](#bb-70) | Catat pengembalian dana sebagian |
| BB-71 | [BB-71](#bb-71) | Tolak pengembalian melebihi sisa |
| BB-72 | [BB-62](#bb-62) | Admin membatalkan karena kesalahan penjual |
| BB-73 | [BB-63](#bb-63) | Pengembalian beberapa papan |
| BB-74 | [BB-64](#bb-64) | Lembar jadwal harian |
| BB-75 | [BB-74](#bb-74) | Pengaturan pembayaran uji |
| BB-76 | [BB-75](#bb-75) | Validasi pengaturan pembayaran |
| BB-77 | [BB-85](#bb-85) | Audit aktivitas admin |
| BB-78 | [BB-83](#bb-83) | Pencarian pesanan admin dan pelanggan |
| BB-79 | [BB-42](#bb-42) | Item tambahan nonaktif tidak dipilih untuk checkout baru |
| BB-80 | [BB-37](#bb-37) | Halaman produk di luar ketersediaan |
| BB-81 | [BB-15](#bb-15) | Tamu diminta masuk sebelum checkout |
| BB-82 | [BB-80](#bb-80) | Autorisasi gambar pratinjau desain |
| BB-83 | [BB-03](#bb-03) | Pengujian kredensial login salah |
| BB-84 | [BB-10](#bb-10) | Google: akun lokal dinonaktifkan ditolak |
| BB-85 | [BB-11](#bb-11) | Login Google: konflik tautan identitas |
| BB-86 | [BB-88](#bb-88) | Lihat daftar tugas penjadwal |
| BB-87 | [BB-89](#bb-89) | Penjadwal konfirmasi: bukti pelaksanaan terisolasi |
| BB-88 | [BB-90](#bb-90) | Penjadwal pengingat dan penutupan: bukti terisolasi |
| BB-89 | [BB-91](#bb-91) | Impor katalog: simulasi tanpa menulis |
| BB-90 | [BB-81](#bb-81) | Akses foto referensi dan bukti tanpa login |
| BB-91 | [BB-87](#bb-87) | Tema dan dialog dengan pilihan pengguna |

</details>

### Pemeriksaan tambahan animasi dan aksesibilitas (belum merupakan hasil uji)

Lakukan setelah lingkungan dan data uji aman disiapkan. Periksa di browser desktop serta Android/iOS jika tersedia, dan catat perangkat/browser yang benar-benar dipakai:

1. Ubah jumlah produk dan nilai keranjang cepat berulang kali; angka akhir harus sesuai hitungan terakhir. Ulangi sambil berpindah tab, kembali dengan Back/Forward, dan mengubah preferensi pengurangan gerak. Dengan pembaca layar, pastikan pengumuman nilai akhir tetap berfungsi tanpa membaca digit acak berulang.
2. Pada lebar ponsel, coba buka/tutup busur navigasi dan sheet pilihan secara cepat atau berurutan, termasuk membatalkan penutupan busur. Selama salah satunya masih mengunci, halaman belakang tidak boleh bergerak; setelah semua ditutup, posisi dan gulir harus normal. Ulangi di beberapa posisi halaman dan saat rotasi layar.
3. Amati pita katalog melewati sambungannya, ketuk lalu lepaskan dan tunggu dua detik; fokus atau kursor yang masih berada di atas pita harus mempertahankan jeda. Uji perpindahan tab dan pita di luar viewport, lebar layar ekstrem, serta perubahan reduced motion saat halaman sudah terbuka. Periksa semua isi tetap dapat dibaca atau digeser.
4. Pada splash login, coba tombol Lewati, Escape, timeout animasi yang gagal, serta navigasi keyboard. Fokus tidak boleh hilang setelah splash ditutup atau berpindah lagi jika pengguna sudah memilih elemen lain; form dan tombol kembali harus dapat dipakai. Periksa dengan teknologi bantu dan pastikan keyboard ponsel tidak terbuka hanya karena splash selesai.

Ini skenario uji yang masih diperlukan, bukan klaim hasil nyata. Jangan gunakan database lama untuk pengujian perubahan data sebelum backup dan isolasi disepakati.

### Pemeriksaan tambahan pembaruan notifikasi dan panel (belum dilakukan)

Gunakan dua sesi/peran yang sesuai pada lingkungan uji terisolasi. Jangan mengirim tindakan atau membuat pesanan pada database lama sebelum backup dan tujuan disepakati.

1. Buka kotak masuk yang kosong, lalu dari sesi lain buat satu kabar; amati lencana dan baris baru tanpa memuat ulang. Ulangi dengan beberapa kabar, pastikan urutannya, lalu buka setiap kabar dan periksa otorisasi sesuai akun. Coba juga halaman kedua dan filter admin; kabar baru tidak boleh tercampur sebagai hasil filter yang belum dipastikan cocok.
2. Buka detail unit admin, mulai isi alasan atau ubah pilihan, lalu ubah keadaan unit dari sesi lain. Pastikan isian tidak hilang, penanda pembaruan terlihat, dan setelah nilai dikembalikan serta fokus berpindah panel terbaru dapat tampil. Coba perubahan yang menghilangkan tindakan. Server harus menolak tindakan basi sesuai aturan bisnis; penanda di layar bukan pengganti validasi.
3. Periksa focus/online beruntun, jaringan lambat atau terputus, perpindahan tab, dan pengiriman form: tidak boleh ada reload otomatis. Fokuskan tombol toast dengan keyboard dan pastikan toast tidak hilang selama fokus masih di dalam. Periksa juga dengan pembaca layar pada browser nyata.
4. Uji lonjakan lebih dari enam notifikasi dan perubahan pada detik yang sama secara terisolasi. Sistem ini belum menjamin pengiriman setiap toast; periksa kotak masuk dan lencana sebagai sumber informasi, serta catat bila kabar yang terlihat tertunda atau tidak muncul.

### Pemeriksaan tambahan verifikasi dan versi realtime (belum dilakukan)

- Di salinan MySQL yang terisolasi, gunakan akun uji dan dua sesi/koneksi untuk menguji tautan verifikasi email lama bersamaan dengan perubahan email profil. Alamat baru tidak boleh menjadi terverifikasi oleh tautan untuk alamat lama; periksa juga tautan baru, pengulangan tautan, rollback, event dan akun yang dinonaktifkan. Jangan menganggap tes terurut sebagai bukti pengujian race paralel.
- Pada pesanan dan pembayaran uji, buka panel admin lalu lakukan perubahan yang memengaruhi hasil render tanpa mengubah status unit, misalnya pengembalian dana yang sah. Periksa bahwa setelah polling panel mencerminkan keadaan baru, isian yang sedang ditulis tetap aman, dan server tetap menegakkan aturan bisnis. Uji juga batas waktu, perubahan stok dan nilai dalam dua sesi.
- Fokuskan tautan atau tombol di blok perjalanan pelanggan, lalu ubah tahap dari sesi lain. Fokus tidak boleh hilang karena blok diganti saat masih digunakan; setelah fokus keluar, periksa bahwa isi terbaru muncul. Lakukan juga dengan pembaca layar dan perangkat nyata jika tersedia.

### Pemeriksaan checkout dengan foto (belum dilakukan)

Di lingkungan uji terisolasi dengan storage dan database terpisah, unggah beberapa foto yang sah lalu kirim checkout dan periksa pesanan serta akses foto sesuai peran. Ulangi dengan syarat belum disetujui, kembali ke keranjang dan checkout: teks serta voucher harus pulih, foto perlu dipilih ulang. Uji file tidak sah dan beragam form unggahan lainnya karena middleware sanitasi berlaku global. Untuk kegagalan disk/rollback dan transaksi luar gunakan simulasi khusus dan periksa database serta storage; jangan menyuntikkan kegagalan pada lingkungan produksi atau menghapus file lama tanpa inventaris dan backup.
