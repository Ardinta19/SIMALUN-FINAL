# Audit keamanan statis awal

## Cakupan dan batasan

Pemeriksaan ini meninjau sebagian kode rute, autentikasi, pemulihan kata sandi, profil, pembatasan peran, penanganan berkas, pembayaran, desain, notifikasi, dan keluaran tampilan. Ini **bukan audit menyeluruh** dan bukan bukti bahwa aplikasi bebas celah. Tidak ada pemindaian aktif, pengujian eksploitasi, pemeriksaan peramban, layanan eksternal, atau akses ke database pengguna. BugHunter belum dijalankan secara penuh karena provider AI dan scanner belum disiapkan.

Temuan di bawah didasarkan pada penelusuran kode; dampak aktual dan efektivitas perubahan masih perlu dikonfirmasi melalui tes otomatis dan pengujian di lingkungan terisolasi. Tingkat risiko adalah perkiraan awal, tergantung konfigurasi dan paparan aplikasi.

## Temuan dan perubahan

1. **Tinggi, bersyarat — host pada tautan reset kata sandi.** Tautan sebelumnya menggunakan host permintaan. Jika server menerima header Host atau X-Forwarded-Host yang dipalsukan dan korban mengikuti tautan yang dihasilkan, token dapat dikirim ke domain penyerang. Pembuatan tautan default sekarang menggunakan `app.url` (`APP_URL`), bukan host permintaan. Callback URL kustom Laravel tetap dihormati. Pastikan `APP_URL` benar untuk lingkungan masing-masing, termasuk HTTPS di produksi; nilai yang salah menyebabkan tautan reset salah. Pengaturan ini ditinjau nanti ketika konfigurasi lingkungan siap, bukan diubah dalam audit ini.
2. **Sedang — pembatasan reset per akun terlewati.** Controller memanggil `createToken` secara langsung sehingga melewati jeda broker yang dikonfigurasi 60 detik. Permintaan berulang dapat mengirim email dan membatalkan tautan sebelumnya; pembatasan per IP di rute tetap ada tetapi tidak menggantikan batas per akun. Controller sekarang memakai `sendResetLink` dari broker dan tetap menampilkan pesan umum.
3. **Rendah — kemungkinan enumerasi email pada pengiriman token reset.** Respons untuk akun tidak ditemukan berbeda dari token tidak valid. Kedua kegagalan sekarang memakai pesan token yang sama. Ini tidak membuktikan tidak ada jalur enumerasi lain atau perbedaan waktu respons.

Tes regresi ditambahkan untuk pembatasan per akun, keberlangsungan token awal, pesan umum, host palsu, dan respons token gagal. Lint sintaks PHP-WASM dilakukan pada berkas yang diubah; tes Laravel/PHPUnit belum dijalankan karena PHP native dan dependensi Composer tidak tersedia di lingkungan audit. Jangan menjalankan tes terhadap database yang belum dipastikan terisolasi; periksa konfigurasi pengujian dan overrides lingkungan terlebih dahulu.

## Lanjutan tanpa database dan konfigurasi lingkungan

Pemeriksaan kode navigasi, keranjang, dan keluaran frontend dilanjutkan tanpa mengakses database maupun `.env`. Ditemukan masalah fungsi, bukan celah keamanan yang sudah dibuktikan:

- Tombol Kembali dapat tetap terkunci ketika halaman dipulihkan dari back-forward cache. Kunci kini dilepas saat `pageshow` dan tidak lagi memblokir klik tombol lain.
- Keranjang langsung sebelumnya memuat ulang otomatis saat kosong atau gagal; tombol kurang juga memakai ID terakhir yang dapat hilang setelah satu pengurangan. Sekarang memakai ID pertama dalam kelompok, memperbarui tampilan kosong dan jumlah tanpa muat ulang otomatis, serta meminta pengguna menyegarkan secara manual bila hasil permintaan tidak dapat dipastikan. Tombol WhatsApp disembunyikan setelah perubahan agar tidak mengirim isi keranjang yang sudah basi. Template Echo yang belum aktif juga tidak lagi memberi contoh muat ulang otomatis.

Pengujian frontend memakai Node dan jsdom: 12 tes lulus, build Vite lulus, dan `npm audit` melaporkan 0 kerentanan pada saat pemeriksaan. Ini bukan tes peramban sungguhan, endpoint Laravel, database, atau bukti keamanan total. Tes Laravel yang ditambah dan disesuaikan belum dijalankan; hanya sintaks PHP-nya diperiksa dengan PHP-WASM. Setelah perubahan disinkronkan dan dependensi frontend tersedia, tes ini dapat diulang dengan `npm.cmd run test:frontend` di Windows.

## Lanjutan: penautan Google dan penghapusan avatar

- **Tinggi, berdasarkan analisis kode — penguasaan akun sebelum penautan Google.** Pendaftaran lokal menerima email tanpa membuktikan kepemilikannya, sedangkan callback Google sebelumnya otomatis menautkan akun lokal hanya berdasarkan email yang cocok. Seseorang dapat lebih dahulu membuat akun dengan email milik orang lain dan tetap mengetahui kata sandi lokal setelah pemilik email masuk dengan Google. Penautan pertama sekarang juga meminta kata sandi lokal, membatasi percobaan, memeriksa ulang akun dan email, serta membatasi waktu sesi penautan. Google yang sudah tertaut tetap masuk langsung. Ini perubahan alur: pengguna yang lupa kata sandi lokal perlu memulihkannya sebelum penautan pertama. Risiko dan perbaikan perlu diuji dengan akun terisolasi dan OAuth yang sah; tes Laravel belum dijalankan.
- **Rendah, bersyarat — penghapusan avatar bersama atau jalur lama.** Jika data lama merujuk berkas yang sama dari beberapa akun, menghapus avatar satu akun sebelumnya dapat menghapus berkas yang masih dirujuk akun lain; jalur di luar folder avatar juga tidak dibatasi. Penghapusan sekarang hanya dilakukan untuk pola nama avatar yang diharapkan dan bila tidak ada akun lain, termasuk akun soft-delete, yang masih merujuknya. Tes regresi disiapkan namun belum dijalankan dengan Laravel.

Lint PHP-WASM lulus untuk controller, rute, dan tes yang diubah. Lima pemeriksaan fungsi masa berlaku sesi penautan menggunakan stub lulus; pemeriksaan itu **bukan** tes Laravel, OAuth, database, atau keamanan end-to-end. Tautan Google yang dibuat sebelum perbaikan tidak diperiksa atau diubah otomatis; keadaan dan kepemilikannya perlu ditinjau secara aman setelah data siap. Laporan pengujian sebelumnya tidak otomatis membuktikan alur baru ini.

## Tindak lanjut konfigurasi

- `TRUSTED_PROXIES` bawaan mempercayai semua proxy. Jika server dapat diakses langsung atau proxy tidak membersihkan header, alamat IP dan host terusan dapat dipalsukan, sehingga batas berbasis IP dan catatan audit tidak andal. Sebelum produksi, tentukan proxy yang benar dan batasi akses langsung di jaringan; jangan mengubah daftar secara spekulatif karena dapat mengganggu hosting yang sah.
- CSP belum diterapkan oleh middleware aplikasi. Ini peluang penguatan pertahanan, bukan bukti adanya XSS. Penerapannya perlu diuji terhadap skrip dan gaya aplikasi.
- Setelah backup serta konfigurasi siap, jalankan tes regresi di database uji yang terisolasi, lalu uji alur reset email secara manual di lingkungan uji. Lanjutkan audit otorisasi objek, unggahan, XSS, dan logika transaksi dengan pengujian terkontrol sebelum menyimpulkan tingkat keamanan.

## Lanjutan: formulir dan pemeriksaan berkas privat

Pemeriksaan statis lanjutan mencakup atribut formulir pada template Blade, termasuk registrasi, pemulihan kata sandi, profil, alamat, katalog, pesanan, pembayaran, dan pengaturan admin, serta kontrol tanggal dan angka pada JavaScript. Nomor telepon tetap berupa teks bertipe `tel` agar nol di awal tidak hilang. Nomor WhatsApp pengaturan pembayaran kini meminta papan ketik telepon; format yang diterima server tetap hanya angka sesuai petunjuk formulir. Input nominal dan jumlah yang ditinjau memakai papan ketik angka, sedangkan tanggal dan bulan tetap memakai kontrol yang tersedia. Input email sekarang secara eksplisit meminta papan ketik email dan menonaktifkan kapitalisasi otomatis serta pemeriksaan ejaan; validasi server tidak diubah.

Login memakai satu kolom untuk email atau nomor HP. Dengan JavaScript tersedia, pilihan **Email** dan **Nomor HP** mengganti petunjuk papan ketik tanpa mengubah isi, nama kolom, tipe teks, autocomplete username, atau validasi. Pilihan awal adalah email; untuk nomor HP pengguna memilih tombol Nomor HP. Sistem tidak menebak jenis berdasarkan angka awal, karena email dapat diawali angka. Tanpa JavaScript pilihan disembunyikan dan kolom teks tetap menerima keduanya. Tampilan dan tombol aktual papan ketik, termasuk tombol `@` atau `.com`, bergantung pada peramban, sistem, dan aplikasi keyboard.

Tes statis membaca input di template Blade dan memeriksa petunjuk email, telepon, angka, kata sandi, serta struktur dasar login. Tes Node/jsdom memeriksa pilihan keyboard, nilai yang dipertahankan, email berawalan angka, fokus, pemulihan halaman, dan fallback tanpa JavaScript. Tes ini bukan peramban sungguhan dan bukan jaminan seluruh bentuk template dinamis atau layout keyboard terliput. Perlu pemeriksaan manual pada perangkat Android dan iPhone, termasuk autofill/password manager, pembaca layar, tanggal, dan alur login setelah lingkungan uji siap. Tidak ada pengujian perangkat, endpoint, database, maupun `.env` pada tahap ini.

Pada penelusuran statis lanjutan, endpoint gambar bukti pembayaran, pratinjau desain, dan referensi pesanan memiliki pemeriksaan peran/kepemilikan dan header privat/no-store. Ini hanya pengamatan kode pada titik tersebut, bukan bukti seluruh jalur berkas aman atau uji akses lintas akun; pengujian otorisasi nyata dan penyimpanan tetap tertunda sampai lingkungan terisolasi tersedia.
