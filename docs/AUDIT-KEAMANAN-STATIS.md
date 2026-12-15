# Audit keamanan statis awal

## Cakupan dan batasan

Pemeriksaan ini meninjau sebagian kode rute, autentikasi, pemulihan kata sandi, profil, pembatasan peran, penanganan berkas, pembayaran, desain, notifikasi, dan keluaran tampilan. Ini **bukan audit menyeluruh** dan bukan bukti bahwa aplikasi bebas celah. Tidak ada pemindaian aktif, pengujian eksploitasi, pemeriksaan peramban, layanan eksternal, atau akses ke database pengguna. BugHunter belum dijalankan secara penuh karena provider AI dan scanner belum disiapkan.

Temuan di bawah didasarkan pada penelusuran kode; dampak aktual dan efektivitas perubahan masih perlu dikonfirmasi melalui tes otomatis dan pengujian di lingkungan terisolasi. Tingkat risiko adalah perkiraan awal, tergantung konfigurasi dan paparan aplikasi.

## Temuan dan perubahan

1. **Tinggi, bersyarat — host pada tautan reset kata sandi.** Tautan sebelumnya menggunakan host permintaan. Jika server menerima header Host atau X-Forwarded-Host yang dipalsukan dan korban mengikuti tautan yang dihasilkan, token dapat dikirim ke domain penyerang. Pembuatan tautan default sekarang menggunakan `app.url` (`APP_URL`), bukan host permintaan. Callback URL kustom Laravel tetap dihormati. Pastikan `APP_URL` benar untuk lingkungan masing-masing, termasuk HTTPS di produksi; nilai yang salah menyebabkan tautan reset salah. Pengaturan ini ditinjau nanti ketika konfigurasi lingkungan siap, bukan diubah dalam audit ini.
2. **Sedang — pembatasan reset per akun terlewati.** Controller memanggil `createToken` secara langsung sehingga melewati jeda broker yang dikonfigurasi 60 detik. Permintaan berulang dapat mengirim email dan membatalkan tautan sebelumnya; pembatasan per IP di rute tetap ada tetapi tidak menggantikan batas per akun. Controller sekarang memakai `sendResetLink` dari broker dan tetap menampilkan pesan umum.
3. **Rendah — kemungkinan enumerasi email pada pengiriman token reset.** Respons untuk akun tidak ditemukan berbeda dari token tidak valid. Kedua kegagalan sekarang memakai pesan token yang sama. Ini tidak membuktikan tidak ada jalur enumerasi lain atau perbedaan waktu respons.

Tes regresi ditambahkan untuk pembatasan per akun, keberlangsungan token awal, pesan umum, host palsu, dan respons token gagal. Lint sintaks PHP-WASM dilakukan pada berkas yang diubah; tes Laravel/PHPUnit belum dijalankan karena PHP native dan dependensi Composer tidak tersedia di lingkungan audit. Jangan menjalankan tes terhadap database yang belum dipastikan terisolasi; periksa konfigurasi pengujian dan overrides lingkungan terlebih dahulu.

## Tindak lanjut konfigurasi

- `TRUSTED_PROXIES` bawaan mempercayai semua proxy. Jika server dapat diakses langsung atau proxy tidak membersihkan header, alamat IP dan host terusan dapat dipalsukan, sehingga batas berbasis IP dan catatan audit tidak andal. Sebelum produksi, tentukan proxy yang benar dan batasi akses langsung di jaringan; jangan mengubah daftar secara spekulatif karena dapat mengganggu hosting yang sah.
- CSP belum diterapkan oleh middleware aplikasi. Ini peluang penguatan pertahanan, bukan bukti adanya XSS. Penerapannya perlu diuji terhadap skrip dan gaya aplikasi.
- Setelah backup serta konfigurasi siap, jalankan tes regresi di database uji yang terisolasi, lalu uji alur reset email secara manual di lingkungan uji. Lanjutkan audit otorisasi objek, unggahan, XSS, dan logika transaksi dengan pengujian terkontrol sebelum menyimpulkan tingkat keamanan.
