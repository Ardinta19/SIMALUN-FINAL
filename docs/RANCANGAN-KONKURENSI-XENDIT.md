# Rancangan integrasi Xendit: konkurensi dan rekonsiliasi

**Status: rancangan, belum diimplementasikan.** Belum ada endpoint webhook, transaksi gateway, pencatatan kas gateway, atau penguncian tambahan. Pembayaran manual yang sudah ada tetap berlaku. Dokumen ini tidak berarti integrasi siap digunakan.

## Fakta implementasi yang perlu dipertahankan

- Pembayaran manual `store()` mengunci `rental_order_units` dalam transaksi, lalu menghitung `payableAmount()` dan `allocatedNet()` (termasuk bukti pending), memeriksa DP pertama dan membuat bukti pending. Verifikasi juga mengunci unit, kemudian pembayaran, sebelum membuat pemasukan kas.
- `RentalPaymentDeadline::timelyCoverage()` menghitung pembayaran manual pending/verified berdasarkan `submitted_at`, dikurangi refund. Membuka atau membuat sesi gateway bukan bukti dana sudah dibayar dan tidak boleh dihitung sebagai pembayaran tepat waktu.
- `rental_payments.proof_path` wajib; halaman bukti, verifikasi, refund, koreksi dan laporan mengandalkan model manual. `FinanceEntry.created_by` boleh kosong, tetapi itu saja tidak membuat seluruh alur kas dan laporan otomatis aman untuk gateway.
- `DepositPolicy` menentukan batas pembayaran pertama dan `payableAmount()` bisa belum tersedia apabila ongkos belum disetujui. Status, tagihan, bukti pending, refund, tenggat dan pemilik dapat berubah setelah halaman dibuka.

## Invarian dan rancangan transaksi

1. **Tidak mengandalkan browser.** Nominal yang diminta pelanggan adalah permintaan, bukan keputusan; hak akses, unit, nilai tagihan, DP, tenggat dan alokasi dibaca ulang di server di bawah lock yang sama dengan pembayaran manual. Nilai dalam respons redirect tidak mengubah kas atau status pembayaran.
2. **Sesi eksternal adalah kewajiban yang mungkin bisa dibayar**, bukan sekadar pending manual. Unit lock saja tidak mencegah pelanggan membayar sesi yang sudah dibuka sebelumnya di Xendit. Karena itu seluruh pintu perubahan alokasi dan tagihan, termasuk manual, koreksi, refund, perubahan ongkos dan pembatalan, perlu aturan konsisten untuk sesi yang masih mungkin dibayar. Masing-masing jalur harus diinventaris dan diuji; menambahkan lock hanya di webhook tidak cukup.
3. **Tidak ada HTTP di dalam transaksi yang memegang row lock.** Tahap A mengunci unit, memvalidasi dan menyimpan upaya serta reservasi lokal; tahap B melakukan maksimal satu POST; tahap C mengunci dan menyimpan hasil. Transaksi lain wajib memperhitungkan reservasi itu. Proses yang terhenti antara tahap memerlukan pemulihan yang aman.
4. **Hasil POST yang ambigu bukan penolakan.** Timeout, putus koneksi, respons tak terduga, crash setelah POST atau sebelum penyimpanan hasil dapat berarti sesi sudah ada. Tandai perlu rekonsiliasi dan jangan otomatis POST lagi, melepaskan reservasi, atau menganggap tidak ada transaksi. Selesaikan dengan mekanisme pencarian/recovery yang benar-benar didukung Xendit; `reference_id` belum terbukti menjamin idempotensi. Jika tidak dapat ditentukan secara otomatis, perlu review operator dengan bukti dashboard tanpa rahasia.
5. **Tidak ada lock tanpa batas.** Reservasi harus punya prosedur operasional untuk sesi aktif, kedaluwarsa, dibatalkan dan tidak diketahui, termasuk pembayaran asynchronous yang masih bisa berhasil setelah sesi berakhir. Kedaluwarsa lokal saja bukan bukti bahwa provider tidak akan menerima atau menyelesaikan pembayaran. Kebijakan pelepasan baru dibuat setelah perilaku tiap status/event dikonfirmasi.
6. **Dana masuk tidak boleh hilang dari pembukuan.** Pembayaran yang tervalidasi tetapi terlambat, untuk unit batal, melebihi sisa, duplikat lintas sesi atau bertentangan dengan bukti manual masuk antrean rekonsiliasi yang terlihat admin; jangan diam-diam membuangnya, mengubah status unit, membuat refund fiktif, atau otomatis mengalokasikannya tanpa aturan. Bedakan catatan dana aktual dan alokasi ke tagihan agar konflik tetap tercatat.
7. **Idempotensi enforced oleh database**, bukan `exists()` sebelum insert saja. Identitas pembayaran/capture dan lingkungan/akun yang tepat perlu dikonfirmasi untuk jenis event yang dipakai; uniknya diterapkan sesuai scope ID Xendit. Event yang sama atau urutan berbeda tidak boleh membuat pemasukan atau alokasi kedua. Penerimaan event harus durable sebelum HTTP 2xx dan dapat diproses ulang setelah crash.
8. **Urutan kunci dan transaksi konsisten.** Untuk operasi yang menyentuh keduanya, kunci unit sebelum catatan pembayaran/upaya; audit seluruh jalur terkait untuk menghindari deadlock dan penghitungan dari snapshot lama. Keunikan kas terkait gateway harus dijamin; tidak cukup mengandalkan index non-unique `finance_entries(source_type, source_id)` yang sekarang ada. MySQL dengan dua koneksi nyata tetap diperlukan karena SQLite tidak membuktikan perilaku row lock.
9. **Biaya dan refund** dicatat terpisah dari tagihan pelanggan berdasarkan data penyedia yang bisa direkonsiliasi. Tidak ada biaya yang ditambahkan aplikasi ke tagihan. Catatan refund manual tidak membuktikan dana telah dikembalikan oleh Xendit.

## Temuan awal: voucher dan ongkos dapat memengaruhi unit lain

**Perlu diperbaiki dan diuji sebelum integrasi gateway maupun penggunaan transaksi usaha yang mengandalkan voucher cakupan ongkos.** Ini adalah pembacaan kode dan demonstrasi pembagian nominal, bukan bukti bahwa data pengguna mengalami masalah.

- `RentalOrderController::quoteTransport()` (saat gratis) dan `approveTransport()` mengunci unit yang sedang diubah lalu memanggil `RentalVouchers::redistribute()`. Untuk voucher yang mencakup ongkos, metode itu membaca dan menyimpan potongan **seluruh unit aktif pesanan**, bukan hanya unit yang dikunci pertama. Ia membaca `verifiedNet()` tiap unit tetapi tidak terlebih dahulu secara eksplisit mengunci seluruh unit terdampak. Pembayaran manual pada unit lain dan perubahan ongkos paralel karenanya perlu dianalisis bersama urutan lock produk/unit/pesanan; lock satu unit saja bukan perlindungan lintas unit. Risiko race/deadlock ini masih perlu direproduksi dengan dua koneksi MariaDB.
- Batas `$headroom` saat ini dihitung sebagai **jumlah gabungan**, sedangkan `allocate()` membagi potongan menurut bobot sewa/ongkos tanpa membatasi potongan berdasarkan pembayaran pada **masing-masing** unit. Contoh aritmetika: dua unit sewa Rp100.000, voucher 10% mencakup ongkos; potongan awal tiap unit Rp10.000 dan unit A telah dibayar Rp90.000. Setelah ongkos Rp100.000 pada unit B disetujui, basis dan potongan total menjadi Rp300.000 dan Rp30.000. Pembagian saat ini memberi potongan sewa A Rp15.000, sehingga tagihan A Rp85.000 meskipun A sudah dibayar Rp90.000. Contoh pembagian ini diperiksa langsung pada `allocate()`, belum melalui uji alur Laravel/database. Bukti pending dan sesi gateway yang masih dapat dibayar menambah kasus yang harus diputuskan.
- Sebelum menyalakan gateway: rancang batas per unit dan aturan penanganan sisa potongan ketika unit tidak lagi memiliki ruang, dengan kebijakan bisnis yang konsisten. Audit pembacaan/penulisan seluruh unit dan tentukan urutan penguncian global yang juga cocok dengan operasi lain yang mengunci produk, unit, voucher, pesanan, dan pembayaran; jangan sekadar menambahkan lock kedua setelah lock unit awal. Uji perhitungan dan operasi manual dahulu, termasuk beberapa unit, bukti pending, verifikasi/refund, ongkos gratis/berbayar dan rollback; lalu uji interleaving dua koneksi serta gateway secara terisolasi. Jangan otomatis menghapus data atau mengubah saldo historis.
- `tests/Diagnostics/RentalVoucherSafetyDiagnosticTest.php` menyatakan invarian yang diharapkan untuk bukti verified dan pending; tes ini **diharapkan gagal** pada implementasi lama dan belum dijalankan dengan Laravel. Lokasinya tidak termasuk suite Unit/Feature standar di `phpunit.xml`, tetapi menjalankan seluruh direktori `tests` secara eksplisit dapat menemukannya. Tes memakai `RefreshDatabase` dengan pengaman SQLite `:memory:`; jangan jalankan tes atau migrasi terhadap database katalog. Setelah perbaikan, ubah menjadi tes regresi biasa dan pastikan lulus.

## Skenario yang harus diuji sebelum fitur diaktifkan

| Kejadian | Hasil yang harus dibuktikan |
| --- | --- |
| Dua permintaan sesi serentak atau sesi dan bukti manual bersamaan | Keputusan alokasi konsisten; tidak ada dua link yang dibiarkan dapat dibayar di luar kebijakan. |
| POST berhasil di provider tetapi respons hilang / proses mati | Status tidak diketahui, tidak otomatis POST ulang; rekonsiliasi menemukan sesi atau menahan untuk review. |
| Webhook datang sebelum respons POST selesai disimpan | Event tersimpan dan dapat dicocokkan kemudian, tanpa kehilangan pemasukan atau mengalokasikan dua kali. |
| Event sama atau berbeda urutan; worker berhenti sesudah menulis | Pemrosesan ulang aman; maksimum satu pencatatan untuk transaksi unik, konflik tercatat. |
| Sesi ditinggalkan saat tenggat | Tidak dianggap pembayaran tepat waktu; pembatalan serta penanganan pembayaran yang menyusul tetap aman. |
| Unit batal, ongkos berubah atau manual terverifikasi saat sesi dapat dibayar | Pembayaran sesungguhnya tidak hilang; masuk rekonsiliasi bila tidak aman dialokasikan. |
| Jumlah, mata uang, akun, environment atau ID tidak cocok | Tidak mengubah tagihan/kas sebagai pembayaran tervalidasi; tersimpan atau ditangani sebagai insiden sesuai kebijakan data. |
| Provider gagal, biaya aktual dan refund | Tidak mengaku pembayaran/refund berhasil tanpa bukti; biaya aktual direkonsiliasi terpisah. |

## Pertanyaan yang wajib ditutup sebelum implementasi aktif

- Kontrak resmi untuk menemukan sesi saat POST ambigu, termasuk pagination/filter dan jaminan idempotensi, atau prosedur manual bila tidak tersedia.
- Event dan field resmi yang membuktikan pembayaran berhasil untuk kanal yang diaktifkan, identitas unik payment/capture dan cara memverifikasi account/test mode; `payment_session.completed` dan redirect saja tidak disamakan dengan semua detail transaksi.
- Perilaku pembatalan/kedaluwarsa sesi ketika pembayaran asynchronous sudah dimulai; kapan dana tidak mungkin lagi tiba dan reservasi bisa dilepas.
- Kebijakan bisnis untuk penanganan uang terlambat/berlebih, pengembalian, notifikasi dan hak admin; tetap catat kewajiban/dana tanpa menganggap pengembalian selesai.
- Mekanisme operasi webhook dan rekonsiliasi di Windows/test dengan HTTPS publik yang aman, serta lingkungan database **dan storage** terpisah.
