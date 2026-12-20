# Rencana uji paralel voucher dan pembayaran MariaDB

## Status dan batas bukti

- Database uji `berkah_uji_konkurensi` terpisah dari database katalog. Migrasi biasa telah dijalankan dengan persetujuan; jangan menjalankan ulang, `migrate:fresh`, rollback skema, atau menghapus database.
- `tools/check-mariadb-row-lock.php` telah lulus pada Windows/MariaDB dengan dua koneksi fisik. Tes ini hanya menguji row lock pada satu baris `migrations`.
- `tests/Feature/MariaDbVoucherAllocationTest.php` pada Windows/MariaDB lulus **3 tes / 27 assertion**: pembayaran pending, verified, dan penolakan ketika potongan tidak dapat ditampung. Tes memakai satu koneksi dan transaksi luar yang di-rollback; **bukan** pengujian interleaving konkurensi.
- Rencana di bawah **belum diimplementasikan atau dijalankan**. Tidak membuktikan keamanan seluruh jalur voucher, pembayaran, atau gateway Xendit.

## Aturan keselamatan harness

1. Hanya opt-in eksplisit, environment testing, dan database uji di server yang diverifikasi dengan pengaman target; tolak cache konfigurasi, DB URL/socket/prefix/read-write override, target lain, datadir lain dan storage yang tidak terisolasi. Verifikasi **setiap** koneksi/proses, termasuk ID koneksi berbeda; jangan mencetak kredensial.
2. Jangan gunakan `RefreshDatabase`, `migrate:fresh`, seeder, `TRUNCATE`, rollback skema, atau pembersihan otomatis. Sebelum menulis, verifikasi semua tabel yang digunakan InnoDB dan inventaris trigger yang terlihat. Ini tidak menggantikan penghentian penulis lain atau menutup keterbatasan privilege metadata.
3. Dua proses membutuhkan fixture yang sudah **commit** agar terlihat di keduanya. Buat fixture baru berpenanda unik hanya di database uji, jangan menyentuh data lain, dan biarkan fixture untuk pemeriksaan; jelaskan efek ini dan minta persetujuan tindakan menulis sebelum eksekusi. Kegagalan dapat meninggalkan fixture/data parsial. Jangan hapus otomatis.
4. Gunakan storage sementara terpisah untuk bukti pembayaran palsu, notification/mail palsu, cache dan sesi array; tidak ada jaringan eksternal atau permintaan ke Xendit. Jika suatu jalur membutuhkan efek file, jelaskan dan verifikasi lokasinya. Jangan memakai `Storage::fake()` tanpa audit karena ia dapat membersihkan direktorinya.
5. Beri batas waktu untuk setiap proses, lock dan barrier. Pastikan hasil gagal, timeout, proses putus, atau hak inspeksi lock yang kurang menghasilkan **gagal/tidak dapat disimpulkan**, bukan lulus. Laporkan tahap, bukan DSN, data pribadi, atau rahasia; periksa manual sebelum mengulang.

## Interleaving pertama: pembayaran mendahului persetujuan ongkos

Siapkan pesanan dua unit A/B, voucher 10% mencakup ongkos; harga sewa masing-masing Rp100.000, potongan awal masing-masing Rp10.000, ongkos B Rp100.000 menunggu disetujui. Tidak ada pembayaran untuk A pada awal tes.

1. Proses pembayaran menggunakan jalur aplikasi yang sebenarnya, mengunci unit A dan membuat bukti pending Rp90.000. Tahan transaksinya **setelah insert dan sebelum commit** dengan barrier yang dapat diobservasi.
2. Proses persetujuan ongkos B menggunakan jalur aplikasi yang sebenarnya. Pastikan ia benar-benar mencapai permintaan lock pada unit yang ditahan, dan bahwa server melaporkan ia sedang menunggu transaksi pembayaran. Jangan menganggap pesan "proses mulai" atau jeda waktu sebagai bukti menunggu.
3. Lepas barrier dan commit proses pembayaran; tunggu proses persetujuan selesai. Baca ulang hasil dari koneksi baru setelah keduanya selesai.
4. Buktikan tepat satu bukti pending Rp90.000, ongkos B disetujui, potongan total Rp30.000 tetap utuh dan tagihan A tidak lebih kecil dari Rp90.000. Buktikan potongan yang tidak aman berpindah ke unit dengan kapasitas; jangan menganggap status HTTP saja cukup.

## Interleaving kedua: persetujuan ongkos mendahului pembayaran

Gunakan fixture **baru**, dengan A belum memiliki pembayaran. Proses persetujuan mengunci seluruh unit pesanan, lalu berhenti pada barrier sebelum commit. Proses pembayaran A benar-benar mencapai dan menunggu lock unit. Setelah persetujuan commit, pembayaran dilanjutkan memakai nominal yang akan melampaui tagihan A pasca-redistribusi; jalur aplikasi harus menolaknya tanpa meninggalkan bukti/berkas liar. Uji juga nominal yang masih sah pada fixture terpisah. Nilai tagihan, potongan dan pembayaran dibaca ulang setelah proses selesai; tidak menyimpulkan keberhasilan dari urutan log saja.

## Bukti urutan, snapshot, dan kegagalan

- Worker perlu melaporkan koneksi aktual dan penanda tepat sebelum query lock. Orkestrator harus memverifikasi relasi penunggu/pemegang di metadata InnoDB (misalnya `INNODB_TRX` dan `INNODB_LOCK_WAITS`) dengan batas waktu. Periksa kecocokan versi MariaDB dan privilege; jika metadata tidak tersedia atau lock wait tidak terlihat, hasil tidak dapat disimpulkan. Penanda dan penundaan saja tidak membuktikan query sudah menunggu di server.
- Periksa isolation level sesi dan pertimbangkan snapshot `REPEATABLE READ`: `allocatedNet()` memakai pembacaan agregat biasa. Rancang skenario yang membedakan snapshot yang dibuat sebelum lock dan pembacaan setelah lock. Jangan menyebutnya bug atau aman sebelum jalur aplikasi dan urutan baca ditelusuri serta direproduksi.
- Periksa hasil saat transaksi ditolak, deadlock, lock timeout atau worker mati: tidak boleh ada klaim lulus, pengulangan POST gateway, ataupun pembersihan otomatis yang menghilangkan bukti. Uji ini belum mencakup sesi gateway, koreksi/refund, pembatalan unit, atau semua urutan lock produk/voucher/pesanan.
