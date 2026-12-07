# Panduan black-box Berkah Kreatif — langkah rinci untuk pemula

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
Penguji melaporkan login Google sudah bisa dan email pemulihan diterima. Identitas/peran yang masuk, percobaan ulang Google, pemakaian tautan reset, perubahan kata sandi dan login dengan kata sandi baru **belum semuanya dikonfirmasi**. Karena itu BB-27 dan BB-30 belum dinyatakan lulus. Laporan tersebut bukan bukti bahwa kasus lain sudah lulus.

## B. Persiapan aman — baca sebelum mengklik

1. **Database dan berkas harus khusus uji.** Tanyakan kepada pengelola bila ragu. Jangan menjalankan `migrate:fresh`, menghapus data, menjalankan seeder atau scheduler pada data yang belum dipastikan terisolasi. Pendaftaran, checkout, pembayaran, pembatalan, pengaturan, dan buku kas benar-benar mengubah data.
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
9. Untuk Google (BB-27–29), aplikasi dan OAuth client uji perlu dikonfigurasi, termasuk redirect URI yang cocok persis dengan alamat browser, misalnya `http://127.0.0.1:8000/auth/google/callback`. Jika Google dalam mode pengujian, tambahkan akun Google uji sebagai pengguna uji bila diperlukan. Akun yang berhasil masuk harus sudah terdaftar dan aktif di aplikasi dengan email Google yang terverifikasi; Google tidak membuat akun baru otomatis. Jangan kirim URL callback lengkap atau rahasia.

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

Setelah setiap kasus, isi tiga baris **Hasil aktual**, **Status**, dan **Bukti/catatan**. Contoh yang hanya ilustrasi: “BB-01: katalog terbuka, detail dan pencarian sesuai; Lulus; browser Chrome”. Jangan menulis “lulus” hanya karena hasil yang diharapkan tertulis di sini. Bila gagal, catat langkah, pesan yang terlihat dan kondisi awal tanpa rahasia; berhenti sebelum melakukan langkah yang bergantung pada kasus gagal.

Kasus BB-01 sampai BB-29 di bawah disesuaikan dari `docs/BLACKBOX-TESTING.md`; pengelompokan dan hasilnya tetap merujuk pada aplikasi saat ini. BB-30 dan seterusnya menambah cakupan yang sebelumnya belum ada. Label yang tidak ditulis tebal di panduan bisa berbeda menurut kondisi; lihat label nyata pada halaman dan catat bila tidak ditemukan.

## D. Langkah kasus satu per satu

### BB-01 — Katalog tamu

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


### BB-02 — Daftar dan masuk pelanggan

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


### BB-03 — Pilih varian warna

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


### BB-04 — Keranjang dan ketersediaan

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


### BB-05 — Validasi checkout

**Peran dan laman:** Pelanggan A · `/keranjang` → `/checkout`.

**Prasyarat:** pelanggan A masuk; keranjang berisi setidaknya satu unit.
1. Buka checkout dari keranjang.
2. Biarkan satu isian wajib kosong atau jangan centang ketentuan; coba kirim.
3. Perhatikan pesan dan kolom yang harus diperbaiki.

**Output diharapkan:** pengiriman ditahan, pesan/penanda menunjukkan isian yang
bermasalah, dan pesanan baru tidak dibuat. Isian lain tetap dapat diperbaiki.

**Yang dicatat:** nama kolom yang ditandai dan apakah pesanan baru terlihat atau tidak. Jangan terus ke BB-06 bila tidak jelas apakah pesanan sudah dibuat.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …


### BB-06 — Checkout berhasil (P1)

**Peran dan laman:** Pelanggan A · `/checkout` → daftar pesanan `/sewa` → detail P1.

**Prasyarat:** BB-05; stok tersedia. Untuk alur sederhana gunakan satu unit,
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


### BB-07 — Admin mengonfirmasi P1

**Peran dan laman:** Admin · `/admin/dashboard` → daftar pesanan `/admin/sewa` → rincian P1.

**Prasyarat:** BB-06; jendela Admin masuk sebagai admin uji.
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


### BB-08 — Perubahan tampil tanpa muat ulang otomatis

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


### BB-09 — Pratinjau dan persetujuan desain

**Peran dan laman:** Pelanggan A · detail unit P1 → Admin · rincian P1.

**Prasyarat:** P1 dikonfirmasi; pratinjau berhasil diunggah pada BB-08.
1. Di A buka gambar pratinjau unit P1 dan periksa bahwa itu gambar uji.
2. Setujui pratinjau menggunakan tindakan yang tersedia.
3. Di Admin periksa status desain dan langkah unit berikutnya.

**Output diharapkan:** gambar dapat dilihat pemilik, persetujuan tercatat dan
admin melihat desain disetujui; unit siap dilanjutkan sesuai aturan lain.

**Yang dicatat:** gambar yang terlihat benar dan status yang dilihat masing-masing peran, tanpa mengunggah data pribadi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …


### BB-10 — Penawaran ongkos (bersyarat)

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


### BB-11 — Validasi dan kirim bukti pembayaran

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
pembayaran sah. Untuk konsisten dengan BB-12, simpan URL halaman bukti uji
secara privat setelah dibuka pemilik/admin.

**Yang dicatat:** batas DP yang ditampilkan, hasil nominal kurang, hasil nominal sah, status bukti. Gambar hanya bertuliskan bukti uji, tanpa transfer nyata.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …


### BB-12 — Privasi pesanan dan bukti

**Peran dan laman:** Pelanggan B · URL detail pesanan dan bukti milik A (disalin secara privat), lalu `/admin/dashboard`.

**Prasyarat:** P1 dan bukti dari BB-11; pelanggan B masuk di jendela terpisah.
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


### BB-13 — Verifikasi dan buku kas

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


### BB-14 — Progres sampai pengembalian

**Peran dan laman:** Admin · rincian P1 pada `/admin/sewa`; pelanggan A · rincian unit P1.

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

**Yang dicatat:** urutan status sebenarnya pada setiap tahap. Jika tahap tidak tersedia, laporkan prasyarat yang terlihat.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …


### BB-15 — Penilaian setelah selesai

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


### BB-16 — Pembatalan unit terpisah (P2)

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


### BB-17 — Perubahan jadwal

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


### BB-18 — Tampilan dan navigasi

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

**Yang dicatat:** perangkat/browser, layar mana, tombol yang tidak terlihat, dan hasil navigasi keyboard.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …


### BB-19 — Nomor pelanggan duplikat (negatif)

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


### BB-20 — Tanggal pengembalian sebelum acara (batas/negatif)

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


### BB-21 — Revisi pratinjau desain

**Peran dan laman:** Admin dan pelanggan A · detail unit uji terpisah → bagian pratinjau desain.

**Prasyarat:** unit uji lain sudah dikonfirmasi dan admin sudah mengunggah
pratinjau; jangan gunakan P1 yang sudah disetujui pada BB-09.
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


### BB-22 — Voucher uji berlaku dan tidak berlaku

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


### BB-23 — Produk nonaktif tersembunyi dari katalog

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


### BB-24 — Serah terima sebelum lunas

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


### BB-25 — Tolak pengajuan jadwal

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


### BB-26 — Format berkas bukti tidak valid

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


### BB-27 — Masuk dengan Google untuk akun terdaftar

**Peran dan laman:** Tamu · `/login` → tombol Google → kembali ke aplikasi.

**Prasyarat:** konfigurasi Google OAuth uji sudah selesai; pelanggan uji aktif sudah
terdaftar dengan email akun Google uji yang terverifikasi dan belum tertaut ke
akun Google lain. Gunakan sesi tamu/browser terpisah.
1. Buka `/masuk` dan pilih **Masuk dengan Google**.
2. Pilih akun Google uji yang emailnya sesuai; jika diminta, setujui akses.
3. Tunggu kembali ke aplikasi; periksa halaman dan identitas/peran yang masuk.
4. Keluar dari aplikasi lalu coba masuk lagi menggunakan akun Google yang sama.

**Output diharapkan:** Google mengarahkan kembali ke aplikasi, pelanggan masuk
ke akunnya yang sudah ada dan diarahkan ke halaman yang sesuai; percobaan ulang
menggunakan akun yang sama juga berhasil tanpa membuat akun pelanggan kedua.
Untuk admin, gunakan akun admin uji yang sudah terdaftar dan sesuai email hanya
jika memang ingin menguji peran admin secara terpisah; tidak terjadi kenaikan
peran hanya karena masuk lewat Google.

**Yang dicatat:** apakah masuk ke akun dan peran yang benar, lalu apakah percobaan setelah keluar juga berhasil. Jangan kirim email akun.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …


### BB-28 — Akun Google belum terdaftar ditolak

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


### BB-29 — Batalkan masuk dengan Google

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


### BB-30 — Minta email dan ubah kata sandi

**Peran dan laman:** Tamu · `/forgot-password` → kotak masuk email uji → tautan email → form **Buat kata sandi baru** → `/login`.

**Prasyarat:** database khusus uji; akun pelanggan uji yang punya alamat email yang dapat Anda akses; SMTP pengujian sudah siap. Percobaan ini **mengganti kata sandi akun uji** dan dapat memutus sesi lain. Jangan gunakan akun orang lain. Tautan lokal `127.0.0.1` harus dibuka di komputer tempat Laravel berjalan.

1. Keluar dari aplikasi jika sedang masuk. Buka `/login`, pilih **Lupa kata sandi?**, atau ketik `/forgot-password`.
2. Pada kolom **Email akun**, isi email milik akun uji, lalu tekan **Kirim tautan pemulihan** sekali.
3. Periksa pesan di halaman. Buka kotak masuk email uji; periksa juga folder spam. Buka email terbaru terkait kata sandi Berkah Kreatif.
4. Tekan **Atur ulang kata sandi** dalam email. Jangan salin atau kirim tautannya; tautan berlaku 60 menit menurut konfigurasi saat ini.
5. Pada **Buat kata sandi baru**, periksa email akun, masukkan kata sandi baru secara privat pada kedua kolom, minimal 8 karakter, lalu tekan **Simpan kata sandi**.
6. Periksa pesan hasil, pilih **Masuk ke akun**, dan masuk menggunakan email akun serta kata sandi baru. Jangan kirim kedua nilai itu.

**Output diharapkan:** halaman permintaan menampilkan pesan umum “Jika email terdaftar…”; email uji diterima; tautan membuka form; dua isian cocok diterima; muncul **Kata sandi berhasil diubah**; kata sandi baru dapat dipakai untuk masuk. Keberhasilan mengirim email saja belum membuktikan semua langkah berikutnya berhasil.

**Laporan yang sudah ada:** penguji mengatakan email diterima; langkah 4–6 belum dikonfirmasi secara rinci.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-31 — Tautan reset yang sudah dipakai tidak berlaku lagi

**Peran dan laman:** Tamu · tautan privat yang digunakan di BB-30 → form reset.

**Prasyarat:** BB-30 sudah berhasil mengubah kata sandi dengan tautan email uji. Jangan minta tautan baru sebelum langkah ini. Uji hanya akun milik sendiri.

1. Keluar dari akun uji jika sudah masuk.
2. Buka kembali tautan yang sama dari email BB-30 di komputer server. Form masih bisa muncul; itu bukan bukti token masih berlaku.
3. Isi email dan kata sandi baru lain secara privat, lalu tekan **Simpan kata sandi**.
4. Baca pesan dan jangan membagikan URL atau kata sandi.

**Output diharapkan:** permintaan perubahan kedua ditolak dengan pesan tautan tidak berlaku/kedaluwarsa. Kata sandi hasil BB-30 tetap berlaku; jangan mengasumsikan penggantian kedua berhasil.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-32 — Email yang tidak terdaftar pada formulir reset

**Peran dan laman:** Tamu · `/forgot-password`.

**Prasyarat:** email uji yang pasti tidak terdaftar; jangan gunakan alamat milik orang lain. Jangan lakukan terlalu cepat karena ada pembatasan percobaan.

1. Isi alamat uji tidak terdaftar dan pilih **Kirim tautan pemulihan**.
2. Perhatikan pesan di halaman. Bandingkan sifat umumnya dengan pesan BB-30, tanpa membagikan alamat.

**Output diharapkan:** pesan umum ditampilkan, tanpa memberi tahu secara langsung apakah akun ada. Tidak ada akun baru atau perubahan kata sandi yang dibuat. Jika tidak bisa memastikan alamat belum terdaftar, tandai terhalang.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-33 — Alamat pelanggan uji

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

### BB-34 — Notifikasi dalam aplikasi

**Peran dan laman:** Pelanggan A · `/customer/notifications`; Admin · `/admin/notifications`.

**Prasyarat:** ada notifikasi uji yang dibuat oleh tindakan sebelumnya, misalnya pada P1. Jangan menyimpulkan gagal jika tidak ada notifikasi yang prasyaratnya jelas.

1. Setelah tindakan admin pada P1, buka notifikasi dalam sesi A.
2. Cari pemberitahuan yang terkait dengan P1, lalu buka notifikasi melalui kontrol yang tersedia.
3. Periksa halaman tujuan dan kembali ke daftar. Periksa apakah status dibaca berubah jika tampilan menyediakannya.

**Output diharapkan:** notifikasi terkait terlihat pada penerima yang tepat, tindakan membuka tujuan yang berwenang, dan status baca berubah bila notifikasi ditandai dibaca. Tidak menguji pengiriman email/pesan WhatsApp.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-35 — Tambah universitas dan tarif uji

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

### BB-36 — Catatan kas manual dan ekspor CSV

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

### BB-37 — Akses halaman admin dari pelanggan

**Peran dan laman:** Pelanggan B · `/admin/dashboard`, `/admin/buku-kas`, `/admin/katalog`.

**Prasyarat:** masuk sebagai pelanggan B, bukan admin; gunakan instalasi uji. Uji hanya URL halaman, bukan melakukan perubahan.

1. Ketik satu per satu halaman admin di atas pada sesi B.
2. Perhatikan apakah dialihkan atau menerima pesan akses ditolak.
3. Periksa bahwa isi keuangan atau kontrol admin tidak terlihat oleh B.

**Output diharapkan:** pelanggan tidak dapat melihat/menggunakan halaman admin. Catat respons aktual tanpa data sensitif. Ini hanya pengujian dasar, bukan audit keamanan menyeluruh.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-38 — Ketentuan DP sama dengan aturan pembayaran

**Peran dan laman:** Pelanggan A · `/checkout` → **Ketentuan penyewaan**; lalu `/customer/help` → **Kapan batas pelunasan?**.

**Prasyarat:** akun pelanggan A dan satu produk uji dalam keranjang. Kasus ini hanya membaca ketentuan; jangan kirim pesanan atau bukti pembayaran pada langkah ini.

1. Masuk sebagai pelanggan A dan buka `/checkout`. Bila keranjang kosong, tambahkan satu produk uji terlebih dahulu.
2. Temukan **Ketentuan penyewaan**, buka **Baca lima poin lengkap**, dan baca bagian **DP dan pelunasan**.
3. Buka `/customer/help`, lalu buka **Kapan batas pelunasan?**.
4. Bandingkan kedua penjelasan: pembayaran pertama minimal 30% total per unit dengan lantai Rp10.000; jika total kurang dari lantai, boleh langsung lunas sebesar total. Cicilan setelahnya tidak memiliki minimum DP dan tidak boleh melebihi sisa tagihan.
5. Untuk membuktikan penolakan dan penerimaan nominal sesungguhnya, jalankan BB-11 secara terpisah dengan bukti uji dan data terisolasi.

**Output diharapkan:** kedua halaman menyebut aturan pembayaran pertama, pilihan pelunasan penuh, cicilan berikutnya, dan batas pelunasan secara konsisten. Tidak ada kalimat yang menyatakan DP pertama tidak memiliki minimum. BB-38 hanya menguji keterangan; tidak membuktikan verifikasi pembayaran.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

## E. Rekap hasil

Isi setelah pengujian; hitung setiap kasus sekali. Jangan menghitung catatan yang masih sebagian sebagai lulus.

| ID | Ringkasan hasil aktual (tanpa rahasia) | Status |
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
| BB-19 | … | Belum diuji |
| BB-20 | … | Belum diuji |
| BB-21 | … | Belum diuji |
| BB-22 | … | Belum diuji |
| BB-23 | … | Belum diuji |
| BB-24 | … | Belum diuji |
| BB-25 | … | Belum diuji |
| BB-26 | … | Belum diuji |
| BB-27 | … | Belum diuji |
| BB-28 | … | Belum diuji |
| BB-29 | … | Belum diuji |
| BB-30 | … | Belum diuji |
| BB-31 | … | Belum diuji |
| BB-32 | … | Belum diuji |
| BB-33 | … | Belum diuji |
| BB-34 | … | Belum diuji |
| BB-35 | … | Belum diuji |
| BB-36 | … | Belum diuji |
| BB-37 | … | Belum diuji |
| BB-38 | … | Belum diuji |

Jumlah: Lulus … / 38 · Gagal … · Terhalang … · Belum diuji …
Tanggal dan waktu: …
Browser/perangkat dan ukuran layar: …
Revisi aplikasi: …
Lingkungan: database uji / belum dipastikan

## F. Lanjutan dan batas cakupan

Untuk peta fungsi dan BB-39–BB-91 (termasuk skenario refund, koreksi,
profil, katalog dan tugas terjadwal), lanjutkan ke
`docs/PANDUAN-BLACKBOX-LANJUTAN.md`. Kasus lanjutan tetap harus dijalankan dan
beberapa memerlukan pengelola serta lingkungan yang benar-benar terisolasi.

Kedua panduan tidak mencakup setiap kombinasi input dan kondisi. Impor nyata,
seluruh kondisi tenggat, backup–restore, pengiriman email di server produksi,
pengujian beban dan audit keamanan mendalam membutuhkan rencana dan bukti
tersendiri. Scheduler dapat mengubah pesanan/notifikasi: jangan menjalankannya di database yang belum diisolasi. `schedule:list` bukan bukti runner aktif. Pembayaran dalam dokumen ini hanya simulasi dan tidak membuktikan uang benar-benar berpindah.

**Catatan pemeriksaan:** langkah disusun berdasarkan rute, view, controller, dan panduan yang tersedia; belum semuanya diuji di browser atau SMTP oleh penyusun. Jika hasil berbeda dari yang diharapkan, catat dan minta bantuan; jangan mengubah database atau file sistem secara langsung.
