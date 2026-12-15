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

## Tindak lanjut konfigurasi

- `TRUSTED_PROXIES` bawaan mempercayai semua proxy. Jika server dapat diakses langsung atau proxy tidak membersihkan header, alamat IP dan host terusan dapat dipalsukan, sehingga batas berbasis IP dan catatan audit tidak andal. Sebelum produksi, tentukan proxy yang benar dan batasi akses langsung di jaringan; jangan mengubah daftar secara spekulatif karena dapat mengganggu hosting yang sah.
- CSP belum diterapkan oleh middleware aplikasi. Ini peluang penguatan pertahanan, bukan bukti adanya XSS. Penerapannya perlu diuji terhadap skrip dan gaya aplikasi.
- Setelah backup serta konfigurasi siap, jalankan tes regresi di database uji yang terisolasi, lalu uji alur reset email secara manual di lingkungan uji. Lanjutkan audit otorisasi objek, unggahan, XSS, dan logika transaksi dengan pengujian terkontrol sebelum menyimpulkan tingkat keamanan.
