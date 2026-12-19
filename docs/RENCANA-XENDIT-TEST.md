# Integrasi Xendit — rancangan dan tahap uji

**Status: belum terintegrasi dan belum dapat menerima pembayaran.** Ada pembangun payload, pemeriksa token webhook, transport POST sesi dan rancangan tabel upaya yang belum dihubungkan ke route, UI, konfigurasi rahasia, ataupun endpoint webhook. Transport belum dipakai aplikasi; ia mengklasifikasikan hasil selain kandidat 201 yang diperiksa sebagai tidak diketahui dan tidak mengulangi POST. Kandidat sesi bukan bukti pembayaran. Pemeriksa token saja tidak memverifikasi asal transaksi, nominal, mata uang atau status pembayaran. Jangan gunakan live key atau menerima pembayaran pelanggan melalui fitur ini. Pembayaran manual yang ada tidak berubah.

### Fondasi tabel upaya yang belum aktif

- Migrasi `2026_12_04_000001_create_rental_xendit_attempts_table.php` dan model `RentalXenditAttempt` hanya menyediakan tempat menyimpan referensi internal, akun, ID sesi, nominal, mata uang, status lokal dan URL checkout terenkripsi. Relasi membatasi penghapusan unit yang memiliki riwayat. Tidak ada penulis, pencipta sesi, webhook, alokasi, pemroses kas, atau mekanisme rekonsiliasi yang terhubung. Nama status `reserved` **belum berarti** reservasi yang mencegah pembayaran ganda: jalur manual dan perubahan tagihan saat ini belum memperhitungkannya. Data contoh hanya boleh dipakai di lingkungan terisolasi; jangan memakainya untuk transaksi.
- Tabel membatasi environment ke `test` (untuk MySQL/MariaDB wajib SQL strict mode; SQLite memakai CHECK), referensi unik serta pasangan akun/environment/ID sesi unik bila ID sesi tidak NULL. Ini bukan bukti scope identitas Xendit, validasi field, jaminan idempotensi API, ataupun pencegahan dua upaya aktif per unit. Collation MySQL/MariaDB membedakan huruf besar/kecil; `utf8mb4_bin` masih dapat menganggap spasi akhir sama. Penulis nantinya wajib menolak nilai ambigu dan menegakkan seluruh invarian, bukan mengandalkan model/tabel saja.
- URL menggunakan enkripsi Laravel dengan `APP_KEY`, dan beberapa atribut disembunyikan dari serialisasi model; ini tidak mencegah akses melalui query langsung, log, debug atau orang yang punya akses server. Kunci aplikasi yang berubah tanpa rencana membuat URL lama tidak terbaca. Jangan mengganti `APP_KEY` sembarangan, dan jangan mencetak URL ataupun kredensial.
- Berkas migrasi ini berada di direktori migrasi biasa: **`php artisan migrate` akan menemukannya pada database yang sedang terhubung**, termasuk bila targetnya salah. Belum dijalankan pada database pengguna. Jangan jalankan hanya berdasarkan dokumen ini; pastikan target, backup, dan jadwal terlebih dahulu. Rollback menolak tabel yang berisi baris, tetapi pemeriksaan itu bukan perlindungan dari penulis bersamaan, `migrate:fresh`, drop manual, atau kehilangan database. Hentikan penulis, verifikasi backup dan siapkan prosedur pemulihan sebelum tindakan skema.
- Tes model Xendit dan tes baru alokasi voucher memakai `RefreshDatabase` yang dapat menjalankan `migrate:fresh`; kedua kelas tersebut menolak koneksi selain SQLite `:memory:` tanpa URL dan dengan foreign key aktif sebelum refresh. Pengaman serupa juga diterapkan pada tujuh kelas regresi voucher, ongkos, pembayaran, koreksi, refund dan tenggat lewat `tests/Support/RefreshSqliteDatabaseSafely.php`. Bila `SIMALUN_GUARDED_TEST_STORAGE` diisi, kelas-kelas itu juga memeriksa storage aktual sesuai direktori yang ditentukan; tanpa variabel tersebut, pengaman storage tidak aktif. Ini **bukan** perlindungan seluruh suite. SQLite tidak membuktikan collation atau row lock MySQL/MariaDB; uji khusus dengan database terisolasi dan dua koneksi masih diperlukan sebelum aktivasi.

Transport memakai daftar terbatas host checkout dari contoh dokumentasi Xendit; host baru atau respons yang berbeda akan ditolak sebagai tidak diketahui sampai ditinjau. Format key tidak memastikan test/live: pastikan mode akun melalui dashboard sebelum uji nyata. Jangan menghubungkannya sebelum reservasi, penyimpanan hasil ambigu dan rekonsiliasi tersedia. Pemeriksaan event dan seluruh logging/instrumentasi HTTP perlu mencegah pencatatan credential, header Authorization, tautan dan data pelanggan; klien ini saja bukan jaminan log aman.

## Keputusan yang sudah disepakati

- Mulai di **test mode**, dengan halaman checkout yang disediakan Xendit. Metode yang tampil bergantung pada dukungan dan aktivasi kanal untuk akun, mata uang, negara, nominal, dan ketentuan Xendit; jangan menjanjikan semua metode pasti tersedia.
- Pembayaran manual tetap tersedia. Biaya gateway ditanggung usaha; jumlah tagihan pelanggan tidak dinaikkan oleh aplikasi. Perlu memeriksa pengaturan biaya Xendit dan tampilan tiap kanal, karena perilaku penyedia dan biaya yang tercatat dapat berbeda. Biaya tidak boleh ditebak atau dianggap nol hanya karena belum ada laporan.
- Website pengembangan masih di Windows. Tidak diperlukan alamat publik untuk unit test atau webhook palsu; webhook Xendit nyata membutuhkan endpoint HTTPS yang bisa diakses Xendit. Jangan mengekspos server dan database lokal secara publik tanpa memahami risikonya.

## Keadaan aplikasi sekarang

- Pembayaran terikat **unit**, nominal DP pertama dan cicilan tunduk pada `DepositPolicy`, ketersediaan sisa tagihan memperhitungkan bukti yang menunggu, dan pembayaran terverifikasi menghasilkan catatan kas.
- Kolom `rental_payments.proof_path` saat ini wajib; controller dan beberapa tampilan menganggap pembayaran memiliki bukti dan diverifikasi oleh admin. Jangan memasukkan pembayaran gateway ke tabel itu tanpa merancang migrasi, UI, aturan otorisasi, dan buku kas. Perubahan perlu tes terhadap pembayaran manual yang ada.
- Tenggat memakai `submitted_at` dan bukti pending. Waktu sesi dibuat **tidak sama** dengan waktu uang dibayar: sesi aktif/ditinggalkan tidak boleh otomatis dianggap bukti dana diterima atau menahan pembatalan. Pembayaran sukses yang terlambat, dibatalkan, melebihi tagihan, atau berbarengan dengan pembayaran manual harus dicatat dan direkonsiliasi tanpa diam-diam membuang uang masuk.

Rincian invarian penguncian, kegagalan ambigu dan skenario lintas pembayaran manual/gateway ada di [RANCANGAN-KONKURENSI-XENDIT.md](RANCANGAN-KONKURENSI-XENDIT.md); dokumen tersebut adalah rancangan, bukan fitur aktif.

## Persiapan MariaDB terpisah

Pengguna menyiapkan `berkah_uji_konkurensi` terpisah pada MariaDB port 3306. Pemeriksaan hanya-baca melalui phpMyAdmin dan koneksi Laravel melaporkan 0 tabel/view; **ini bukan bukti bahwa hak akses dapat melihat setiap objek** dan bukan izin untuk menggunakan database katalog. Jangan menunjuk aplikasi pelanggan, scheduler atau worker ke database uji.

`tools/prepare-mariadb-concurrency-test.php` adalah rancangan persiapan skema uji yang **belum dijalankan pada MariaDB**. Skrip hanya menyediakan migrasi biasa (`migrate`, tanpa `fresh`, `rollback` atau `seed`) setelah memeriksa konfirmasi eksplisit, environment `testing`, konfigurasi tanpa cache/URL/socket, nama skema dan server, datadir yang ditentukan operator, storage sementara di luar aplikasi, InnoDB/strict mode, serta inventaris objek dan advisory lock. Beberapa migrasi normal lama tetap memuat operasi `DROP` untuk modul lama: jangan jalankan bila skema tidak benar-benar baru/kosong. Inventaris bergantung hak akses dan advisory lock tidak menghentikan penulis lain yang tidak mengikutinya. Hentikan penulis lain, verifikasi target secara independen, dan lakukan backup yang sesuai sebelum tindakan skema.

Unit test `tests/Unit/MariaDbIsolationGuardTest.php` pada Windows lulus **33 tes / 33 assertion** tanpa warning. Tes ini tidak menghubungi database dan tidak membuktikan bahwa skrip persiapan bekerja dengan Laravel/MariaDB. Skrip belum diuji pada MariaDB; jangan jalankan sampai diperiksa lebih lanjut dan tindakan migrasi disetujui secara jelas.

Jika migrasi gagal, DDL MariaDB bisa meninggalkan skema sebagian terisi: **jangan otomatis menjalankan ulang, rollback, `migrate:fresh`, atau menghapus skema**. Periksa penyebab dan status terlebih dahulu. Sebaliknya, status migrasi berhasil saja juga belum cukup: migrasi lama `2026_11_22_000000_drop_laundry_module_tables` menangkap sejumlah exception perubahan skema sebagai warning dan tetap melanjutkan, sehingga hasil skema perlu diverifikasi. Belum ada tes dua koneksi atau uji Xendit nyata.

## Tahapan sebelum diaktifkan

1. Pastikan backup dapat dipulihkan dan siapkan salinan aplikasi, database **dan storage** uji yang terpisah. Jangan jalankan migrasi terhadap database lama. Gunakan akun Xendit dan kredensial test terpisah; jangan menyalin rahasia ke chat, Git, log atau screenshot. Jangan mengganti APP_KEY aplikasi lama sembarangan.
2. Rancang pencatatan upaya pembayaran yang unik, status, nominal, mata uang, pemilik dan identitas Xendit; buat migrasi baru saja dan uji rollback/pemulihan. Buat aturan untuk membuat, menggunakan ulang, membatalkan dan merekonsiliasi sesi, termasuk ketika respons pembuatan timeout tetapi Xendit mungkin sudah memprosesnya. Jangan menganggap `reference_id` otomatis menjamin idempotensi atau mengulang POST sampai jaminan tersebut dikonfirmasi dari dokumentasi/tes Xendit.
3. Kunci dan periksa unit, DP, jumlah, hak akses, pembayaran manual pending, dan perubahan tagihan. Jangan menahan transaksi database selama panggilan jaringan. Tentukan penanganan pembayaran ganda, pembatalan atau perubahan setelah tautan dibuat dan pembayaran aktual datang belakangan.
4. Implementasikan webhook server-to-server dengan verifikasi token Xendit, validasi lingkungan/akun, ID sesi dan pembayaran, jumlah serta mata uang. Tahan duplikasi dan event yang datang tidak berurutan; proses secara idempotent, jangan percaya return URL browser sebagai bukti pembayaran. Respons sukses hanya setelah event disimpan/diproses dengan aman. Sediakan rekonsiliasi untuk webhook terlambat/hilang dan kegagalan setelah pembayaran berhasil.
5. Integrasikan kas, pemberitahuan, tampilan pelanggan/admin, tenggat, pembatalan dan pengembalian. Refund pada aplikasi saat ini mencatat pengembalian manual, bukan otomatis mengirim uang; jangan menampilkan refund Xendit berhasil tanpa hasil penyedia. Hitung pendapatan bruto dan biaya gateway terpisah sesuai laporan/settlement yang diverifikasi.
6. Jalankan unit/integration test tanpa jaringan termasuk webhook palsu, transaksi ganda, timeout ambigu, pembayaran terlambat dan race dengan bukti manual. Lanjutkan uji dua koneksi MySQL serta test mode Xendit yang nyata pada lingkungan terisolasi. Verifikasi kanal, fee, webhook, jumlah dan kas dengan bukti yang tidak mengandung rahasia.
7. Sebelum produksi: review keamanan, backup dan rollback, kunci terbatas, HTTPS, pengelolaan secret, monitoring dan rekonsiliasi; aktivasi live memerlukan keputusan eksplisit terpisah. `APP_ENV=local` atau nama kunci saja bukan bukti suatu key aman; periksa environment di dashboard Xendit.

## Sumber resmi yang digunakan

- [Payment Session overview](https://docs.xendit.co/docs/payment-sessions-overview)
- [Create a session](https://docs.xendit.co/apidocs/create-session)
- [Migrate from legacy Payment Links](https://docs.xendit.co/docs/migrate-to-payment-session)
- [Handling webhooks](https://docs.xendit.co/docs/handling-webhooks)
- [Pre-integration checklist](https://docs.xendit.co/docs/payments-integration-setup)

Xendit dapat mengubah API dan ketentuan; verifikasi kembali terhadap dokumentasi dan dashboard yang berlaku saat implementasi maupun sebelum live.

## Hasil pengujian Windows yang dilaporkan

Pada commit `9024314`, pengguna melaporkan 1.163 tes lulus dan 10 gagal. Tujuh kegagalan ditindaklanjuti di kode/tes: tanggal fixture keranjang kedaluwarsa, pemindai rute salah membaca metode request, satu teks pemulihan berbahasa Inggris, dua tes label validasi tanpa nama kolom, dan dua tes tema gelap untuk tombol keyboard login. Pengguna kemudian melaporkan suite PHPUnit penuh pada commit `1dfdc46`: **1.188 tes, 9.107 assertions, lulus**. Ini tidak membuktikan konkurensi MySQL, webhook sungguhan, kanal Xendit atau integrasi pembayaran yang belum dibuat.

Tiga kegagalan lain berasal dari `.env.example` yang tidak ditemukan pada salinan Windows. Berkas contoh ini terlacak Git dan berbeda dari `.env` rahasia; pulihkan hanya berkas contoh yang memang hilang, tanpa menimpa `.env`. Jangan menjalankan ulang tes yang memakai database sampai konfigurasi pengujian, variabel proses dan kemungkinan config cache dipastikan mengarah ke database terisolasi. `phpunit.xml` mengusulkan SQLite `:memory:`, tetapi override lingkungan atau konfigurasi cache dapat mengubah hasilnya.
