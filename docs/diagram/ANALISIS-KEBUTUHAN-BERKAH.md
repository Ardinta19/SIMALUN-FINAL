# Analisis kebutuhan dan diagram — Berkah Kreatif

**Snapshot analisis:** kode branch pada commit `0171477`, ditinjau secara statis. Dokumen ini adalah rancangan **as-is untuk demo sewa papan**, bukan sertifikasi keamanan, kesiapan produksi, atau bukti semua fungsi telah diuji pada perangkat dan database produksi. Terdapat modul/artefak laundry lama di repositori; tidak otomatis termasuk ruang lingkup demo ini. Kebutuhan di bawah adalah rumusan ulang untuk dikonfirmasi pemilik, bukan pengganti persetujuan formal.

**Koreksi setelah dua SRS Berkah Kreatif dilampirkan:** perbandingan lama dengan `srs-simalun-kelompok2.pdf` di bawah hanya menjelaskan dokumen laundry yang tersimpan di repositori; bukan identitas dari kedua SRS Berkah Kreatif tersebut. Analisis terbaru dan perbedaan aturan terdapat di `PERBANDINGAN-SRS-SIBERKAH-DAN-SISTEM.md`. Diagram sekarang adalah ringkasan as-is, bukan bukti pemenuhan menyeluruh SRS-SIBERKAH.

## Dokumen dan sumber yang diperiksa

- `docs/srs-simalun-kelompok2.pdf`: SRS awal **SIMALUN/Azka Laundry**, terutama hlm. 3, 5–10, 12–13. Hlm. 12–13 berisi *ringkasan tekstual* use case/flow, bukan file draw.io yang dapat diedit. SRS ini tidak boleh dipresentasikan sebagai spesifikasi terkini Berkah Kreatif tanpa revisi ruang lingkup.
- `docs/project-charter.pdf`: charter proyek laundry awal; konteks historis, bukan bukti ruang lingkup sewa saat ini.
- `docs/ALUR-PEMESANAN.md`, `docs/ANALISIS-ALUR-PENGGUNA.md`, `docs/VOUCHER-SEWA.md`, `docs/AUDIT-END-TO-END-PRA-DEMO.md` dan `docs/AUDIT-BUGHUNTER-LANJUTAN.md`: alur dan catatan terdahulu; beberapa mencantumkan commit lama sehingga klaimnya perlu dicocokkan ulang.
- `routes/web.php`, `app/Http/Controllers/RentalOrderController.php`, `RentalPaymentController.php`, `RentalPaymentSettingController.php`, `RentalCashBookController.php`, `RentalCatalogController.php`, `RentalFeedbackController.php`, `app/Support/UnitPaymentState.php`, `app/Services/RentalPaymentDeadline.php`, `RentalProgressController.php`, `app/Notifications/RentalUpdate.php`, serta tampilan `resources/views/rental/`: rujukan implementasi alur demo.

## Perbandingan SRS lama dan cakupan demo sekarang

| SRS lama | Kesesuaian untuk sewa papan bunga | Rujukan / konsekuensi |
|---|---|---|
| Laundry, layanan per kg, tarif reguler/express dan zona | **Tidak sesuai** dengan proses sewa papan bunga yang menjadi fokus demo. Pilihan produk, tanggal, paket, kuantitas, ongkos dan detail per unit menggantikannya. | `RentalOrderController`, `RentalCatalogController`, `RentalOrderUnit::payableAmount()` |
| Tiga aktor customer/admin/driver, penugasan driver dan COD | **Jangan digambarkan sebagai fitur demo sewa yang sudah ada**. Alur sewa yang ditinjau menggunakan pengunjung, pelanggan dan admin; tidak ditemukan proses penugasan driver/COD dalam rute sewa yang ditinjau. Ini tidak menyimpulkan semua kode laundry lama telah dihapus. | Grup `role:customer` dan `role:admin` di `routes/web.php` |
| Tracking cucian real-time oleh driver | Diganti pemantauan progres unit sewa dan pembaruan ringkas yang dikendalikan server. **Polling tidak menjanjikan update instan**. | `RealtimeController`, `RentalProgressController`, `bk-realtime.js` |
| Email otomatis untuk seluruh perubahan status | Notifikasi sewa yang ditinjau berbasis database; tautan WhatsApp tidak sama dengan pengiriman otomatis. Email auth/reset terpisah. Jangan menjanjikan notifikasi transaksi via email atau WhatsApp otomatis. | `app/Notifications/RentalUpdate.php` |
| Pembayaran COD diverifikasi driver; laporan PDF/Excel | Alur sewa yang ditinjau menggunakan bukti yang diverifikasi admin; buku kas memiliki ekspor **CSV**. Jangan klaim PDF/Excel atau pembayaran otomatis berhasil. | `RentalPaymentController`, `RentalCashBookController` |
| Gateway tidak termasuk | Xendit memiliki kode dan fitur uji berpagar, tetapi pembayaran nyata **ditunda**; jangan digambarkan aktif dalam demo. | `config/xendit.php`, `app/Support/XenditTestFeature.php` |
| Target 3 detik/50 pengguna/ukuran 2 MB | Ini target lama laundry, **bukan hasil pengukuran demo saat ini**. Perlu disepakati ulang dan dibuktikan dengan pengujian. | SRS hlm. 9; belum ada bukti beban untuk snapshot ini |

## Aktor dan batas sistem

- **Pengunjung:** melihat katalog dan ketersediaan, menggunakan keranjang sesi, mendaftar/masuk; pemegang tautan apresiasi dapat memberi suka tanpa akun.
- **Pelanggan:** akun terautentikasi untuk checkout, pesanan/unit miliknya, pembayaran, desain, profil/alamat, rating dan aksi terkait yang memenuhi syarat.
- **Admin:** mengelola pesanan/unit, katalog dan pendukung, desain, verifikasi pembayaran, buku kas, notifikasi, jadwal, audit dan pengaturan pembayaran sesuai otorisasi.
- **Penerima tautan demo lama:** jalur lokal/testing tanpa login yang terpisah dari aplikasi pembayaran nyata. URL bukan bukti transaksi. Ada risiko aksi berulang dan paparan tunnel; tidak digambarkan sebagai aktor pembayaran nyata. Prototipe tautan aman berpagar default mati dan belum siap diaktifkan hanya berdasarkan diagram ini.
- Google adalah penyedia autentikasi eksternal bila dikonfigurasi; bukan aktor bisnis utama pada diagram ringkas. **Xendit tidak dimasukkan sebagai aktor aktif demo.**

## Kebutuhan fungsional (usulan yang diturunkan dari kode saat ini)

| ID | Kebutuhan / aturan utama | Rujukan pemeriksaan |
|---|---|---|
| KF-01 | Pengunjung dapat melihat, mencari dan memfilter katalog serta melihat detail produk. | `routes/web.php`, `RentalCatalogController` |
| KF-02 | Pengunjung dapat memeriksa ketersediaan dan mengelola keranjang; keranjang tidak menjamin atau menahan stok. | `RentalAvailability`, `RentalCartController` |
| KF-03 | Pengunjung dapat mendaftar dan masuk; Google login adalah sign-in untuk akun terdaftar sesuai aturan penautan. | `Auth/RegisterController`, `Auth/GoogleAuthController` |
| KF-04 | Pelanggan yang masuk dapat checkout dengan detail unit, opsional voucher dan referensi, disertai validasi dan pemeriksaan ulang ketersediaan. | `RentalOrderController`, `RentalVoucherController` |
| KF-05 | Admin dapat memeriksa, mengonfirmasi atau membatalkan unit sesuai kondisi; pembatalan/kelanjutan tunduk pada aturan dan stok. | `RentalOrderController` |
| KF-06 | Jika ongkos diperlukan dan belum pasti, admin dapat mengirim penawaran dan pelanggan menyetujui/menolak; pembayaran menunggu ongkos disetujui. | `RentalOrderController`, `RentalOrderUnit::payableAmount()` |
| KF-07 | Pelanggan dapat mengirim nominal dan bukti sesuai status, saldo serta tenggat; admin dapat memverifikasi atau menolak. Pengiriman belum berarti lunas. | `RentalPaymentController`, `UnitPaymentState` |
| KF-08 | Admin dapat mengatur QRIS dan instruksi. QRIS statis admin bukan QR demo lokal; konfirmasi demo lokal bukan transaksi bank/e-wallet. | `RentalPaymentSettingController`, `resources/views/rental/unit.blade.php` |
| KF-09 | Pembayaran terverifikasi menambah catatan kas terkait; admin dapat mencatat pemasukan non-sewa dan pengeluaran manual, melihat periode serta mengekspor CSV. Pemasukan manual meminta konfirmasi bukan pembayaran sewa. | `RentalPaymentController`, `RentalCashBookController` |
| KF-10 | Admin dapat mengunggah pratinjau; pelanggan memberi persetujuan/revisi. Perkembangan unit mengikuti penjaga desain dan pembayaran. | `RentalDesignController`, `RentalProgressController` |
| KF-11 | Pelanggan dapat memantau status dan riwayat unit sendiri; admin dapat memajukan progres serta mencatat pengembalian sesuai aturan. | `RealtimeController`, `RentalProgressController` |
| KF-12 | Pelanggan dapat mengelola profil dan alamat miliknya; aksi perubahan jadwal, pembatalan dan pesan ulang mengikuti syarat status. | `ProfileController`, `CustomerAddressController`, `RentalOrderController` |
| KF-13 | Admin dapat mengelola kategori, produk, varian, paket, item tambahan, voucher, universitas serta pengaturan pembayaran. | grup admin di `routes/web.php` |
| KF-14 | Pelanggan dapat memberi rating sesuai syarat dan membagikan tautan apresiasi; pengunjung pemegang tautan aktif dapat memberi suka. | `RentalFeedbackController` |
| KF-15 | Admin/pelanggan dapat melihat notifikasi dalam aplikasi; admin dapat melihat jadwal dan audit sesuai hak akses. | `NotificationController`, `RentalScheduleController`, rute audit |

## Kebutuhan nonfungsional (target/aturan dan status bukti)

| ID | Kebutuhan yang diusulkan | Bukti / status |
|---|---|---|
| KNF-01 | Akses fungsi dan data dibatasi autentikasi, peran dan kepemilikan; permintaan perubahan web memakai perlindungan CSRF. | Middleware dan pemeriksaan controller ada; sebagian tes serial lulus, **audit belum menyeluruh**. |
| KNF-02 | Data privat dan unggahan dibatasi berdasarkan hak akses; validasi tipe dan ukuran harus diterapkan pada jalur terkait. | Ada rute privat dan tes akses/unggahan; cakupan semua media dan konfigurasi belum dibuktikan. |
| KNF-03 | Aplikasi harus dapat digunakan di laptop dan HP, dengan teks terbaca dan navigasi dapat dipakai. | Ada CSS responsif dan perbaikan statis; **belum ada verifikasi visual semua halaman/perangkat**. |
| KNF-04 | Status, jumlah tagihan dan kas harus konsisten terhadap aturan server; pengulangan dan transaksi paralel tidak boleh menciptakan data salah. | Ini target; tes serial tertentu lulus, namun concurrency MySQL dan jalur demo lama **belum terbukti aman**. |
| KNF-05 | Waktu dan tenggat bisnis ditampilkan dalam WIB; server adalah otoritas status/tenggat. | Perhitungan ada dalam `RentalPaymentDeadline`; countdown di browser perkiraan, tidak menjamin aksi diperbolehkan. |
| KNF-06 | Pengingat dan pemrosesan otomatis bergantung pada scheduler yang berjalan; pemberitahuan transaksi dasar tersedia di dalam aplikasi. | `routes/console.php`, `RentalUpdate`; penyampaian real-time instan dan email transaksi tidak dijanjikan. |
| KNF-07 | Penggunaan demo melindungi data nyata dan dipisahkan dari pembayaran sungguhan; tunnel ditutup setelah demo dan akun demo menggunakan kata sandi unik. | Pengaturan lokal/testing dan flag ada; tunnel tetap publik, URL demo lama sensitif, belum siap dinyatakan aman untuk produksi. |
| KNF-08 | Pencatatan harus dapat ditinjau, dan pencadangan/pemulihan diperlukan sebelum manipulasi data. | Ada audit dan ekspor kas CSV; backup/restore dan retensi belum diuji dalam tugas ini. |
| KNF-09 | Performa dan kapasitas perlu memiliki target terukur yang disepakati, metode uji, kondisi jaringan dan beban. | Angka lama 3 detik/50 pengguna/2 MB **belum dibuktikan** dan tidak diasumsikan terpenuhi. |

## Diagram dan cara membuka

Buka `berkah-kreatif-usecase-flowchart.drawio` di diagrams.net / draw.io melalui **File → Open From → Device**. File XML tidak dikompresi dan terdiri dari sebelas halaman yang dapat diedit:

1. Use case pengunjung.
2. Use case pelanggan: pesanan.
3. Use case pelanggan: akun dan komunikasi.
4. Use case admin: operasional pesanan.
5. Use case admin: pengelolaan usaha.
6. Flowchart pemesanan dan konfirmasi unit.
7. Flowchart pembayaran dan verifikasi.
8. Flowchart buku kas admin.
9. Flowchart desain dan progres unit.
10. Flowchart tenggat dan kelanjutan.
11. Flowchart pembatalan oleh pelanggan.

Panah pada use case adalah asosiasi, bukan urutan waktu. Flowchart adalah penyederhanaan: setiap unit dapat memiliki status, ongkos, desain dan pembayaran berbeda; tidak semua cabang pembatalan, revisi, refund, koreksi atau penjadwal digambarkan. Status unit (`pending`/`confirmed`/`cancelled`), progres (`waiting`/`production`/`ready`/`handed_over`/`returned`) dan status pembayaran (`pending`/`verified`/`rejected`) adalah konsep berbeda. Pembayaran dan desain tidak harus selalu berlangsung berurutan. Tidak ada angka SLA yang dijanjikan oleh diagram. XML dan referensi antar elemen diperiksa secara struktural; tata letak juga diperiksa melalui pratinjau statis buatan, tetapi tampilan aktual di draw.io **belum diverifikasi**.
