# Panduan demo alur sewa

## Batas demo

- Gunakan hanya lingkungan dan akun demo yang memang sudah disiapkan, dengan database **dan storage terpisah** dari data penting. Pembuatan pesanan, bukti, notifikasi, dan entri kas mengubah data; jangan mencobanya pada database pengguna yang belum diizinkan untuk pengujian tulis.
- Jangan kirim uang sungguhan atau memakai kredensial provider nyata. Pembayaran yang dapat diperlihatkan adalah **pencatatan bukti dan verifikasi manual**, bukan transfer atau konfirmasi dari bank. Pengembalian dana adalah pencatatan manual, bukan pengiriman uang otomatis.
- Prototipe alur Xendit test sudah ada di kode tetapi seluruh gerbang tetap tidak aktif, termasuk untuk pelanggan. Tidak ada jaminan pembayaran otomatis, settlement, webhook, rekonsiliasi, atau refund provider.
- Jangan menjalankan migrasi, seeder, reset, purge, pembersihan storage, atau perubahan `.env` sebagai bagian demo. Pertahankan cadangan database, storage, dan konfigurasi yang ada.

## Urutan presentasi yang dapat dilakukan pada lingkungan demo terisolasi

1. **Katalog dan keranjang:** buka produk, pilih tanggal dan jumlah, lalu perlihatkan rincian pesanan. Tanggal dan stok bergantung pada data serta waktu lingkungan demo.
2. **Checkout pelanggan:** isi penerima, ucapan, dan metode serah-terima, lalu kirim. Perlihatkan bahwa unit menunggu konfirmasi dan tanggal ditahan sesuai aturan aplikasi.
3. **Admin:** konfirmasi unit. Jika menggunakan pengantaran dengan penawaran manual, tunjukkan penawaran dan persetujuan pelanggan sebelum pembayaran; ongkos, diskon, dan jadwal bergantung pada data yang dipilih.
4. **Pelanggan:** kirim gambar bukti dummy dan nominal uji. **Admin** memverifikasi bukti; perlihatkan catatan kas yang terbentuk. Bukti atau saldo yang terlihat bukan bukti perpindahan dana sungguhan.
5. **Desain:** admin unggah gambar dummy, pelanggan menyetujui, dan admin memajukan progres. Sebelum serah terima, tunjukkan bahwa tagihan harus lunas dan terverifikasi.
6. **Selesai:** admin mencatat serah terima dan pengembalian; pelanggan melihat riwayat unit. Jangan tampilkan data pribadi, rahasia, isi `.env`, atau bukti transaksi asli.

Jika sarana demo tidak aman atau tidak tersedia, tunjukkan tampilan atau bukti uji yang telah tersedia tanpa mengubah data yang ada. Jangan mengklaim demo ini sebagai bukti kesiapan produksi.

## Bukti yang sudah diperiksa pada salinan sementara

- `RentalDemoJourneyTest` menjalankan dua kasus serial melalui route Laravel dari keranjang sampai pengembalian, termasuk penolakan bayar sebelum konfirmasi, dua bukti manual, privasi, persetujuan desain, larangan serah terima sebelum lunas, verifikasi dan kas. Kedua kasus lulus **2 tes/85 assertion** dengan tabel upaya tersedia dan dengan tabel tidak ada; database hanya SQLite `:memory:` dan storage dimock.
- Empat puluh satu kelas feature tambahan yang dipilih untuk checkout, stok, pelanggan, admin, pembayaran, progres, desain, scheduler, dan purge lulus **167 tes/1.781 assertion** pada salinan SQLite in-memory. Ini pilihan regresi, bukan keseluruhan suite.
- Tes frontend Node lulus **79/79**, dan `vite build` pada salinan sementara berhasil. Audit npm pada lockfile menghasilkan **0 advisory** saat diperiksa; hasilnya dapat berubah.
- PHPUnit fitur di atas menggunakan PHP-WASM serta adaptasi sementara pada `RefreshDatabase` di vendor salinan karena jalur normal crash pada lingkungan ini. Ini bukan hasil PHPUnit asli di PHP native, bukan uji browser nyata, dan bukan bukti locking atau konkurensi MariaDB. Pemeriksaan aktual pada instalasi demo, foto, login, scheduler, dan alur presentasi masih belum dibuktikan di lingkungan ini.
