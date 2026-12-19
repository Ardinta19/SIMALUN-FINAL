# Integrasi Xendit — rancangan dan tahap uji

**Status: belum terintegrasi dan belum dapat menerima pembayaran.** Ada pembangun payload, pemeriksa token webhook, dan transport POST sesi yang belum dihubungkan ke route, UI, database, konfigurasi rahasia, ataupun endpoint webhook. Transport belum dipakai aplikasi; ia mengklasifikasikan hasil selain kandidat 201 yang diperiksa sebagai tidak diketahui dan tidak mengulangi POST. Kandidat sesi bukan bukti pembayaran. Pemeriksa token saja tidak memverifikasi asal transaksi, nominal, mata uang atau status pembayaran. Jangan gunakan live key atau menerima pembayaran pelanggan melalui fitur ini. Pembayaran manual yang ada tidak berubah.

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
