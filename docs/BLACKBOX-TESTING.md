# Panduan dan lembar hasil black-box testing SIMALUN

## 1. Tujuan dan status

Panduan ini menguji perilaku SIMALUN melalui browser sebagai tamu, pelanggan,
dan admin: input apa yang diberikan dan output apa yang terlihat. **Seluruh
kasus di bawah berstatus belum diuji sampai penguji mencatat hasil aktual.**
Hasil yang diharapkan bukan bukti bahwa aplikasi sudah bekerja.

Suite `php artisan test` yang dilaporkan pengguna lulus setelah pembaruan
Composer (1.091 tes, 8.541 assertion); itu tidak menggantikan pengujian manual
browser ini. Dokumen ini bukan sertifikasi keamanan atau persetujuan deploy.

## 2. Persiapan aman

1. **Gunakan instalasi dan database khusus uji**, bukan produksi atau data
   pelanggan sungguhan. Checkout, konfirmasi, verifikasi, pembatalan dan progres
   benar-benar menulis data; verifikasi pembayaran juga membuat catatan kas.
   Jika tidak yakin database `.env` khusus uji, berhenti dan tanyakan dulu.
   Jangan kirim isi `.env`, kata sandi, atau kredensial kepada orang lain.
2. Pastikan aplikasi lokal, MySQL/MariaDB (jika digunakan), dan aset sudah
   tersedia. Ikuti `docs/MULAI-LOKAL.md` bila ada masalah koneksi atau foto.
   Database browser mengikuti `.env`; database SQLite sementara untuk
   `php artisan test` **bukan** database yang otomatis dipakai browser.
   Jangan menjalankan `migrate:fresh`, seeder, atau perintah penghapus data
   sebagai langkah percobaan. Setup/migrasi database baru hanya setelah yakin
   database tujuan dan mendapat izin.
3. Siapkan satu akun admin uji, dua akun pelanggan uji berbeda (A dan B),
   satu produk aktif dengan stok tersedia dan, untuk BB-03, setidaknya dua
   varian warna aktif. Gunakan data fiktif. Jika akun admin atau produk belum
   ada, berhenti dan laporkan; jangan gunakan akun orang lain. Pelanggan uji
   dapat mendaftar melalui `/daftar` memakai nomor yang belum dipakai; simpan
   kata sandi sendiri. Nomor contoh harus fiktif dan tidak dipakai mengirim
   pesan. Pendaftaran membuat akun di database yang digunakan aplikasi.
4. Siapkan dua gambar JPG/PNG kecil: satu gambar desain dan satu gambar
   bertuliskan **BUKTI UJI — BUKAN TRANSFER**. Jangan gunakan bukti transfer
   sebenarnya atau melakukan pembayaran nyata. Unggahan ikut tersimpan di
   penyimpanan aplikasi; gunakan penyimpanan khusus uji juga.
5. Buka PowerShell di folder proyek, lalu jalankan:

   ```powershell
   php artisan serve
   ```

   Biarkan terminal terbuka dan buka alamat yang ditampilkan (biasanya
   `http://127.0.0.1:8000`). Bila port berbeda, pakai alamat yang dicetak.
   Bila foto/aset gagal dimuat, catat hasilnya dan lihat panduan lokal;
   jangan langsung menghapus tautan atau berkas.
6. Gunakan browser/jendela terpisah: **A = pelanggan A**, **Admin = admin**,
   dan **B = pelanggan B**. Misalnya gunakan profil browser terpisah agar
   sesi login tidak saling menimpa. Simpan nomor pesanan uji secara privat.
7. Pilih tanggal acara/penerimaan yang masih tersedia, misalnya 7 hari dari
   hari ini, dan tanggal pengembalian yang sama atau sesudahnya. Stok yang
   dipakai harus tersedia. Pastikan jam dan zona waktu mesin benar.
8. Gunakan alamat dan nama fiktif. Jangan membuka tautan WhatsApp sampai
   mengirim pesan; cukup amati tujuan dan isi pratinjaunya. Jangan menguji
   pembayaran sungguhan, layanan email, atau notifikasi ke pihak sebenarnya.

**Catatan scheduler:** `schedule:list` hanya menampilkan daftar tugas. Jangan
menjalankan `schedule:run`/`schedule:work` untuk uji ini jika database belum
terisolasi: tugas bisa membatalkan/menutup unit, membuat pengingat, dan
menghapus notifikasi lama. Bukti scheduler otomatis dibahas terpisah saat
lingkungan target siap.

## 3. Cara mencatat

Untuk setiap kasus catat: ID, tanggal/waktu, browser dan ukurannya, hasil aktual,
status, serta bukti (nama foto layar/video yang tidak berisi data rahasia).

- **Lulus**: seluruh hasil aktual sesuai semua output yang diharapkan.
- **Gagal**: ada hasil yang tidak sesuai; catat langkah terakhir, input uji,
  pesan galat persis, dan apa yang terjadi. Jangan lanjutkan kasus yang bergantung
  pada langkah gagal sebelum diselesaikan.
- **Terhalang**: tidak bisa memulai atau menyelesaikan karena prasyarat, server,
  akun atau data belum tersedia. Catat penyebabnya.
- **Belum diuji**: belum dijalankan. Kasus opsional yang tidak dilakukan tetap
  belum diuji; bukan lulus.

Jangan bagikan nomor telepon, email, token, kata sandi, gambar bukti asli, atau
isi `.env`. Sensor tangkapan layar dan URL bila mengandung data pribadi.
Gunakan satu pesanan uji utama **P1** untuk BB-06 sampai BB-15. Kasus yang
membatalkan pesanan memakai pesanan **P2** terpisah.

## 4. Kasus dan langkah pengujian

### BB-01 — Katalog tamu
**Prasyarat:** server aktif; gunakan jendela tanpa login.
1. Buka halaman utama `/`.
2. Temukan produk aktif; buka detailnya lalu kembali ke katalog.
3. Coba cari nama produk atau gunakan filter yang tersedia.

**Output diharapkan:** katalog dan detail terbuka tanpa galat; nama dan harga
produk terbaca; pencarian/filter menampilkan hasil yang sesuai atau keadaan
kosong yang jelas. Data tidak berubah hanya karena halaman dilihat.

### BB-02 — Daftar dan masuk pelanggan
**Prasyarat:** database uji; nomor telepon fiktif unik.
1. Buka `/daftar` dan coba melanjutkan dengan kolom wajib kosong.
2. Isi nama, jenis kelamin, nomor HP uji yang valid dan unik, kata sandi dan
   konfirmasi, alamat fiktif, serta persetujuan ketentuan; ikuti langkah formulir.
3. Kirim, lalu keluar dan masuk kembali melalui `/masuk` dengan akun yang dibuat.

**Output diharapkan:** isian kosong ditandai tanpa membuat akun; pendaftaran
valid membuat sesi pelanggan; setelah keluar, akun yang sama dapat masuk.
Jangan mengirim percobaan berulang terlalu cepat karena ada pembatasan.

### BB-03 — Pilih varian warna
**Prasyarat:** produk dengan dua warna aktif dan stok tersedia.
1. Di katalog, pilih warna pertama dan masukkan satu unit ke keranjang.
2. Buka detail produk, pilih warna kedua dan tambahkan satu unit.
3. Buka `/keranjang` dan periksa nama produk, warna serta jumlah tiap pilihan.

**Output diharapkan:** warna yang dipilih tersimpan pada masing-masing unit;
memilih warna tidak mengubah produk lain. Harga dan jumlah terlihat masuk akal.
Jika produk tidak memiliki varian, tandai terhalang, bukan lulus.

### BB-04 — Keranjang dan ketersediaan
**Prasyarat:** setidaknya satu unit pada keranjang pelanggan A.
1. Ubah jumlah atau kurangi unit melalui kontrol keranjang.
2. Periksa jumlah dan subtotal yang ditampilkan.
3. Coba memilih tanggal tidak tersedia jika data uji memiliki tanggal penuh.

**Output diharapkan:** jumlah/subtotal mencerminkan pilihan; unit yang dikurangi
atau dihapus tidak lagi dihitung. Tanggal penuh tidak dapat dipesan untuk stok
tersebut. Jika tanggal penuh tidak tersedia, catat bagian tanggal sebagai
terhalang, jangan simpulkan lulus untuk seluruh kasus.

### BB-05 — Validasi checkout
**Prasyarat:** pelanggan A masuk; keranjang berisi setidaknya satu unit.
1. Buka checkout dari keranjang.
2. Biarkan satu isian wajib kosong atau jangan centang ketentuan; coba kirim.
3. Perhatikan pesan dan kolom yang harus diperbaiki.

**Output diharapkan:** pengiriman ditahan, pesan/penanda menunjukkan isian yang
bermasalah, dan pesanan baru tidak dibuat. Isian lain tetap dapat diperbaiki.

### BB-06 — Checkout berhasil (P1)
**Prasyarat:** BB-05; stok tersedia. Untuk alur sederhana gunakan satu unit,
metode ambil dan pengembalian sendiri bila tersedia, tanpa item tambahan.
1. Isi tanggal acara/penerimaan, tanggal pengembalian, penerima, ucapan, metode
   penerimaan/pengembalian, dan isian wajib lain dengan data fiktif.
2. Periksa jumlah dan total; centang ketentuan lalu kirim **sekali**.
3. Buka rincian pesanan dan catat nomor sebagai P1 secara privat.

**Output diharapkan:** muncul pesanan P1 dengan data yang dipilih dan status
menunggu konfirmasi admin; tanggal ditahan. Satu pengiriman tidak membuat dua
pesanan. Jangan mengirim ulang hanya untuk memeriksa duplikasi.

### BB-07 — Admin mengonfirmasi P1
**Prasyarat:** BB-06; jendela Admin masuk sebagai admin uji.
1. Buka panel admin `/admin`, lalu daftar pesanan sewa dan rincian P1.
2. Cocokkan produk, warna, tanggal, dan rincian dengan P1.
3. Konfirmasikan unit P1 menggunakan kontrol yang tersedia.

**Output diharapkan:** admin melihat pesanan yang benar dan status unit menjadi
terkonfirmasi. Pelanggan dapat melihat perubahan dan arahan langkah berikutnya.
Jika ada peringatan khusus jadwal dekat, baca sebelum menyetujui; jangan
memaksa status lewat perubahan database.

### BB-08 — Perubahan tampil tanpa muat ulang otomatis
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

### BB-09 — Pratinjau dan persetujuan desain
**Prasyarat:** P1 dikonfirmasi; pratinjau berhasil diunggah pada BB-08.
1. Di A buka gambar pratinjau unit P1 dan periksa bahwa itu gambar uji.
2. Setujui pratinjau menggunakan tindakan yang tersedia.
3. Di Admin periksa status desain dan langkah unit berikutnya.

**Output diharapkan:** gambar dapat dilihat pemilik, persetujuan tercatat dan
admin melihat desain disetujui; unit siap dilanjutkan sesuai aturan lain.

### BB-10 — Penawaran ongkos (bersyarat)
**Prasyarat:** P1 memerlukan pengantaran atau pengambilan kembali dan belum ada
pembayaran. Jika P1 menggunakan ambil/kembali sendiri, tandai kasus terhalang
atau buat unit uji terpisah dengan metode antar/jemput.
1. Admin memasukkan penawaran ongkos untuk unit yang sesuai.
2. Pelanggan A melihat penawaran dan menyetujuinya.
3. Periksa total tagihan di kedua peran.

**Output diharapkan:** penawaran ditampilkan kepada pelanggan; setelah disetujui,
nominalnya masuk total yang dapat dibayar. Sebelum ongkos yang diperlukan
disetujui, pembayaran belum boleh diproses.

### BB-11 — Validasi dan kirim bukti pembayaran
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
pembayaran sah. Untuk konsisten dengan BB-12, simpan URL halaman bukti uji
secara privat setelah dibuka pemilik/admin.

### BB-12 — Privasi pesanan dan bukti
**Prasyarat:** P1 dan bukti dari BB-11; pelanggan B masuk di jendela terpisah.
1. Salin URL detail P1 dan URL gambar bukti dari sesi A/Admin; jangan bagikan
   URL ke luar lingkungan uji.
2. Buka kedua URL di sesi B.
3. Buka `/admin` di sesi B.

**Output diharapkan:** B tidak dapat melihat isi pesanan atau bukti P1 maupun
mengakses panel admin (akses ditolak atau diarahkan sesuai mekanisme aplikasi).
Catat status/pesan yang terlihat, tanpa menyalin data pribadi ke laporan.

### BB-13 — Verifikasi dan buku kas
**Prasyarat:** bukti pembayaran P1 menunggu verifikasi.
1. Admin membuka P1 dan gambar bukti uji, lalu memverifikasi pembayaran.
2. Periksa status pembayaran dan catatan di buku kas admin.
3. Pastikan hanya satu catatan pemasukan untuk bukti tersebut; jangan mencoba
   mengirim pembayaran lain untuk memeriksa ini.

**Output diharapkan:** pembayaran menjadi terverifikasi, saldo/tagihan diperbarui,
dan satu pemasukan terkait muncul di buku kas uji. Jika belum melunasi total,
serah terima tetap belum dapat diselesaikan sampai sisa dibayar dan diverifikasi.

### BB-14 — Progres sampai pengembalian
**Prasyarat:** desain P1 disetujui dan total P1 lunas terverifikasi. Jika BB-11
hanya mengirim DP, kirim dan verifikasi sisa dengan gambar uji terlebih dahulu.
1. Sebagai admin, buka P1 dan majukan progres satu tahap per tindakan yang
   ditawarkan: pengerjaan, siap, serah terima, lalu kembali.
2. Setelah tiap tindakan, periksa label/riwayat di admin dan di halaman A.
3. Jangan melompati tahap; catat pesan bila suatu tindakan tertahan.

**Output diharapkan:** progres berubah berurutan dan riwayat tercatat; setelah
kembali, pelanggan melihat unit selesai. Serah terima tidak boleh dilakukan
sebelum lunas terverifikasi dan desain disetujui/diputuskan sesuai aturan.
Pengujian ini memverifikasi jalur sukses, bukan seluruh jalur penolakan.

### BB-15 — Penilaian setelah selesai
**Prasyarat:** P1 dan seluruh unitnya sudah selesai/dikembalikan.
1. Di sesi A buka pesanan P1.
2. Beri penilaian sesuai kontrol yang tersedia, menggunakan teks uji.
3. Buka kembali halaman dan periksa hasil.

**Output diharapkan:** penilaian tercatat; kontrol tidak menawarkan penilaian
yang sama berulang kali. Jika pesanan berisi unit lain yang belum selesai,
selesaikan unit tersebut atau tandai kasus terhalang.

### BB-16 — Pembatalan unit terpisah (P2)
**Prasyarat:** buat pesanan uji baru P2; unit belum diserahkan. Jangan memakai P1.
1. Sebagai pelanggan A, buka unit P2.
2. Coba pembatalan tanpa alasan/konfirmasi yang wajib, jika kontrol ditawarkan.
3. Berikan alasan uji dan konfirmasi sesuai petunjuk, lalu batalkan.
4. Periksa status dan riwayat unit di A dan Admin.

**Output diharapkan:** isian wajib yang kosong ditolak; pembatalan valid tercatat
beserta alasan dan status unit berubah. Ini mengubah data dan reservasi; tidak
menguji pengembalian uang otomatis. Jika kontrol pembatalan tidak ditawarkan,
catat kondisi unit dan tandai terhalang/gagal sesuai prasyaratnya.

### BB-17 — Perubahan jadwal
**Prasyarat:** unit uji aktif terpisah yang masih boleh mengajukan perubahan;
pilih tanggal baru yang tersedia.
1. Pelanggan mengajukan tanggal baru melalui detail unit; catat tanggal lama.
2. Sebelum keputusan admin, periksa jadwal unit.
3. Admin menyetujui pengajuan; periksa kembali jadwal dan riwayat pelanggan.

**Output diharapkan:** sebelum persetujuan tanggal lama masih berlaku; setelah
disetujui tanggal baru tercatat dan nomor pesanan tetap. Bila stok tanggal baru
tidak tersedia, pengajuan/persetujuan harus ditolak, bukan memindahkan jadwal.

### BB-18 — Tampilan dan navigasi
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

## 5. Lembar output pengujian

Isi hasil aktual **setelah** setiap kasus. Gunakan satu baris per kasus;
tambahkan keterangan detail untuk langkah yang gagal/terhalang.

- Tanggal/jam pengujian: …
- Penguji: …
- Commit/revisi aplikasi (`git rev-parse --short HEAD`): …
- Lingkungan/database uji: … (nama deskriptif saja; tanpa kredensial)
- Browser/versi dan ukuran layar: …
- Pesanan uji (samarkan bila dibagikan): …

| ID | Hasil aktual / bukti | Status |
| --- | --- | --- |
| BB-01 | … | Belum diuji |
| BB-02 | … | Belum diuji |
| BB-03 | … | Belum diuji |
| BB-04 | … | Belum diuji |
| BB-05 | … | Belum diuji |
| BB-06 | … | Belum diuji |
| BB-07 | … | Belum diuji |
| BB-08 | … | Belum diuji |
| BB-09 | … | Belum diuji |
| BB-10 | … | Belum diuji |
| BB-11 | … | Belum diuji |
| BB-12 | … | Belum diuji |
| BB-13 | … | Belum diuji |
| BB-14 | … | Belum diuji |
| BB-15 | … | Belum diuji |
| BB-16 | … | Belum diuji |
| BB-17 | … | Belum diuji |
| BB-18 | … | Belum diuji |

### Format temuan jika gagal

```text
ID kasus:
Langkah yang dilakukan:
Data uji yang dipakai (tanpa rahasia):
Output yang diharapkan:
Output aktual / pesan galat:
Waktu dan browser:
Bukti yang sudah disensor:
Dampak dan apakah bisa diulang:
```

### Rekap dan keputusan

- Lulus: … / 18; gagal: …; terhalang: …; belum diuji: …
- Temuan yang belum diperbaiki / risiko yang diterima: …
- Diuji ulang setelah perbaikan (ID, commit, hasil): …
- Keputusan penguji/pemilik: …

Kesimpulan hanya mencakup kasus dan lingkungan yang benar-benar diuji. Jangan
menulis “semua lulus” jika ada langkah terhalang atau belum diuji. Scheduler,
email eksternal, beban, keamanan menyeluruh, backup/pemulihan, dan deploy
memerlukan rencana dan verifikasi tersendiri.
