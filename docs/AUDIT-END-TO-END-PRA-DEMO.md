# Audit awal end-to-end pra-demo

Tanggal: 2026-12-21. Acuan kode: `16bc5a7`. Pembayaran provider nyata tetap ditunda atas keputusan pemilik. Ini audit awal berbasis penelusuran statis terarah, bukan sertifikasi keamanan atau bukti seluruh sistem telah diuji end-to-end. Tidak ada data pengguna yang diubah.

## Bukti dan batas

- Pemilik melaporkan login Google berhasil melalui laptop loopback dan HP tunnel dengan origin tetap; pemilik juga melaporkan rangkaian pembayaran demo sudah diuji dan aman. Ini laporan pengguna, bukan observasi independen atau bukti semua variasi.
- Tes `GoogleLocalCallbackTest` dilaporkan pemilik lulus 4 tes/34 assertion di PHP Windows. Tes frontend di sandbox pada audit ini lulus 96/96.
- Sandbox ini tidak memiliki PHP native maupun `vendor`, sehingga suite Laravel/PHP, browser nyata, database MySQL, email, scheduler, kondisi jaringan dan uji bersamaan tidak dijalankan pada audit ini. Suite native penuh terakhir yang tercatat hijau berada pada commit historis `de6878e`, bukan bukti suite penuh pada commit sekarang.
- Ruang lingkup ditinjau terarah: route dan peran, checkout, pembayaran demo, penghapusan akun dan melanjutkan unit; catatan audit sebelumnya dan rencana pengujian digunakan untuk area lain. Seluruh controller, dependensi dan semua kemungkinan jalur belum diperiksa menyeluruh.

## Temuan terkonfirmasi dari kode

### P1 — Tautan demo dapat digunakan tanpa login dan tanpa bukti

`routes/web.php:52-53` memasang route publik dengan throttle. `RentalPaymentSettingController.php:123-125,178-187` membatasi hanya local/testing, tetapi sengaja tidak memerlukan login dan menerima bukti kosong. `:208-223` memeriksa batas tagihan dan membuat pembayaran `pending`; halaman `:137-157` menampilkan informasi nominal/tagihan berdasarkan referensi dan unit. Siapa pun yang memperoleh atau menebak referensi/unit saat tunnel tersedia bisa mencoba melihat data tersebut dan mengirim konfirmasi pending. CSRF dan throttle bukan pemeriksaan pemilik; verifikasi admin mencegah perubahan otomatis menjadi lunas tetapi tidak mencegah spam, kebingungan, atau pencemaran data demo. Ini bukan jalur produksi asalkan APP_ENV benar, namun tunnel mengekspos aplikasi lokal. Perlu keputusan sebelum perubahan: apakah akses HP harus login pemilik atau memakai tautan acak terbatas waktu dan satu kali pakai, serta berapa data yang boleh ditampilkan.

### P1 — Kirim ulang pembayaran demo parsial dapat menjadi dua konfirmasi

`RentalPaymentSettingController.php:198-223` mengunci unit dan memeriksa sisa, tetapi setiap POST yang lolos membuat baris baru tanpa kunci idempotensi. Bila dua kali nominal parsial masih muat di sisa tagihan, pengulangan permintaan yang sama dapat menghasilkan dua pending; pembatasan total tidak sama dengan deduplikasi. Risiko: admin memverifikasi kiriman ganda karena menganggap dua pembayaran berbeda. Dampak dibatasi pada demo dan tetap menunggu admin; perlu token permintaan stabil dan pengujian retry/tab ganda sebelum mengklaim aman. Sementara itu admin harus memeriksa duplikasi dan tidak memverifikasi otomatis.

### P1 — Unit batal dapat dilanjutkan setelah akun pelanggan dihapus

`ProfileController.php:216-230` membolehkan hapus akun jika tidak ada unit pending/confirmed yang belum kembali; unit cancelled tidak dihitung. `RentalOrderController.php:1174-1208` memeriksa status, tenggat, stok dan pembayaran untuk resume, tetapi tidak terlihat memeriksa apakah pelanggan sudah soft-delete/nonaktif. Rangkaian serial: batalkan unit yang memenuhi syarat resume, hapus akun pelanggan, admin lanjutkan sebelum batas; pesanan bisa aktif lagi tanpa pelanggan aktif. Perlu tes regresi dan kebijakan eksplisit apakah resume ditolak atau akun dipulihkan terlebih dahulu.

### P2 — Perlindungan admin terakhir tidak cukup untuk dua penghapusan paralel

`ProfileController.php:196-213` mengunci masing-masing baris user, lalu menghitung jumlah admin aktif tanpa kunci bersama. Dua admin yang menghapus akun masing-masing secara paralel berpotensi sama-sama melihat lebih dari satu admin dan menghapus keduanya. Ini risiko konkurensi yang disimpulkan dari struktur kode; interleaving dan perilaku database sebenarnya belum diuji. Penyelesaian memerlukan koordinasi yang sama pada seluruh jalur penghapusan/nonaktif/perubahan peran, serta tes multi-koneksi database yang sesuai.

## Risiko dan cakupan yang masih memerlukan pembuktian

1. **Checkout dan stok:** checkout mempunyai lock user dan produk (`RentalOrderController.php:172-193`) dan penanganan pengulangan pesanan, tetapi ini tidak membuktikan seluruh kombinasi dua pelanggan, ubah jadwal, pembatalan, timeout dan admin berjalan bersamaan. Uji pada database dan isolasi yang akan dipakai dengan dua koneksi/proses, bukan SQLite saja.
2. **Pembayaran manual, koreksi dan refund:** verifikasi dua admin, upload ulang, perubahan nominal/status saat review, pembatalan dan entri kas perlu diuji serial serta bersamaan. Pengembalian saat ini pencatatan manual, bukan transfer otomatis.
3. **Voucher dan scheduler:** cek batas pemakaian, persaingan klaim dan pembatalan, serta deadline saat scheduler terlambat atau mati. Belum ada bukti menyeluruh untuk lock/snapshot/deadlock dalam laporan ini.
4. **Hak akses dan privasi:** route membedakan tamu, customer dan admin, tetapi daftar route bukan bukti semua controller memvalidasi kepemilikan. Uji silang dua customer untuk pesanan/unit, bukti, gambar desain/referensi, alamat, notifikasi dan dokumen, termasuk ID yang diganti manual dan tautan lama.
5. **Data akun dan berkas:** catatan lama menyebut risiko race avatar/database-filesystem dan identitas soft-delete yang masih berbenturan unique email/telepon/Google ID; belum diverifikasi ulang pada audit ini. Reset sandi, logout lintas tab, penghapusan akun, upload gagal dan cleanup perlu diuji.
6. **Akses tunnel:** `APP_ENV=local` dan `TRUSTED_PROXIES=*` bukan konfigurasi produksi. Tunnel lokal dapat mengekspos fitur demo dan data uji kepada publik; batasi akses dengan mekanisme tepercaya, gunakan database/storage dan akun khusus demo, jangan pakai data atau pembayaran sungguhan, matikan sesudah demo. Jangan mengekspos debug atau rahasia. `SESSION_SECURE_COOKIE=false` dipakai agar loopback HTTP dapat dites, bukan rekomendasi produksi.
7. **Ketergantungan dan deployment:** audit versi dependensi, backup/restore, session/cache, logging, worker dan pengaturan keamanan masih harus dilakukan di lingkungan target. Jangan menyimpulkan semua aman dari tes UI atau smoke saja.

## Rencana lanjutan yang disarankan

1. Sepakati desain akses tautan demo dan perbaiki tiga temuan pertama dengan regresi otomatis; pastikan QR HP tetap dapat dipakai tanpa memindai layar sendiri dan tetap pending hingga verifikasi admin.
2. Susun matriks perilaku pelanggan/admin: dua tab, double submit, refresh/back, kirim form lama, ganti URL/ID, hak akses silang, deadline tepat batas, kehilangan koneksi dan retry, pembatalan/ubah jadwal/revisi desain/pembayaran. Untuk setiap kasus catat hasil di database, UI, notifikasi, kas dan audit log.
3. Jalankan suite PHP penuh pada salinan uji terisolasi di Windows setelah memastikan phpunit menggunakan database test, lalu uji browser laptop/HP dan minimal dua akun pelanggan serta dua admin. Catat versi commit, DB, hasil dan kasus gagal; jangan menjalankan perintah reset/migrasi terhadap data penting.
4. Rancang pengujian dua proses MySQL/MariaDB pada database dan storage khusus uji untuk stok, voucher, pembayaran dan admin terakhir, termasuk rollback/deadlock. SQLite tidak membuktikan locking MySQL.
5. Telusuri bagian tersisa secara sistematis (auth, upload, peran, seluruh state transition, dependensi, scheduler dan deployment). Laporkan temuan dengan bukti, tingkat keyakinan, regresi dan risiko tersisa. Baru setelah itu simpulkan tingkat kesiapan demo, bukan jaminan bebas celah.

## Tindak lanjut awal — 2026-12-21

Perubahan pada jalur resume kini mengunci user pemilik sebelum produk dan unit, lalu menolak akun yang dihapus, nonaktif, atau bukan customer. Ini dimaksudkan untuk menyelaraskan dengan kunci user pada hapus profil; tes serial ditambahkan untuk akun nonaktif, terhapus, dan dipulihkan. Tes PHP serta interleaving dua koneksi belum dijalankan di sandbox. Pemeriksaan jalur alternatif yang mengaktifkan kembali unit masih diperlukan; jangan menyatakan masalah konkurensi selesai.

Dua masalah demo (akses publik dan pengulangan parsial), serta perlindungan admin terakhir paralel, **belum diperbaiki**. Jangan gunakan demo publik dengan data penting atau menganggap masalah tersebut ditutup. Solusi demo perlu mempertahankan QR antarperangkat, nominal terpilih, bukti opsional dan pending admin, tetapi mengikat otorisasi dan permintaan berulang secara server-side; token URL perlu dipertimbangkan terhadap kebocoran URL, penyimpanan, kedaluwarsa, retry dan pembatalan. Perlindungan admin harus mencakup semua jalur operator/nonaktif/perubahan peran, bukan hanya halaman profil.

Alat yang diminta ditinjau lewat metadata dan README, bukan dijalankan: Agentic Bug Hunter commit `82f4512ec432765297c36e6b3ef7dc3fe5a58be2` adalah alat Python `bughunter` untuk recon/pengujian aktif dan provider AI, dengan dependensi serta alat eksternal opsional. Perintah `npx e2e init` menunjuk paket npm `e2e` 0.26.1 dari `e2e-inc/e2e`, bukan CLI repo tersebut. Belum ada penilaian supply-chain penuh, konfigurasi target terisolasi, atau persetujuan untuk mengirim kode/data ke layanan eksternal; jangan menjalankan installer atau scan aktif pada tunnel/data nyata. Alternatif yang sudah dijalankan lokal adalah suite frontend 96/96 dan `npm audit` seluruh dependensi lockfile: 0 advisory dilaporkan pada saat pemeriksaan; ini tidak memeriksa PHP atau membuktikan bebas celah. Langkah berikutnya: tes PHPUnit native, composer audit di lingkungan yang tersedia, uji hak akses dan browser terisolasi, serta uji konkurensi MySQL terpisah.

Uji native Windows pertama atas `RentalResumptionTest` pada `7b7dc58`: 1 lulus, 1 gagal. Penyebab fixture: `is_active` tidak fillable sehingga `$customer->update([...])` tidak mengubah status; test diperbaiki memakai assignment eksplisit dan memastikan nilai tersimpan sebelum melanjutkan. Hasil run setelah perbaikan masih menunggu; kegagalan awal tidak membuktikan pengaman berfungsi ataupun rusak.
