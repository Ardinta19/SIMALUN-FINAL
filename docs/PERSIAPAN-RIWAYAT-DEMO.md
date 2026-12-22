# Riwayat fiktif untuk demo lokal

`LocalDemoHistorySeeder` adalah alat opt-in, tidak dipanggil `DatabaseSeeder`. Ia dirancang hanya untuk `APP_ENV=local` dengan driver MySQL dan database bernama persis `siberkah_xendit_uji_local`, atau SQLite in-memory saat `testing`. Nama database bukan bukti bahwa datanya aman: pastikan database benar-benar berisi data uji, buat backup terlebih dulu, dan jangan gunakan pada data asli. Tidak menghapus data, tidak mengubah pengaturan pembayaran dan tidak membuat akun. Alat ini menolak dijalankan ulang bila menemukan salah satu penanda riwayat; jangan menjalankannya bersamaan dari beberapa proses. Transaksi dan penjaga ini belum diuji pada MySQL sesungguhnya.

Akun `customer@test.com` dan `admin@test.com` yang aktif serta sedikitnya tiga produk aktif berharga harus sudah ada. Alat menambah tiga pesanan fiktif bertanda `DEMO-HISTORY`, setiap unit sudah dikembalikan dan lunas melalui satu pembayaran fiktif tanpa berkas. Setiap pembayaran memiliki tepat satu catatan kas `rental_payment` terkait. Tiga catatan kas manual berpenanda `[DEMO-RIWAYAT]` terpisah: pemasukan jasa non-sewa Rp150.000, pengeluaran bahan Rp90.000, dan pengeluaran operasional transportasi Rp45.000. Pemasukan non-sewa bukan pembayaran dari tiga pesanan tadi; jangan mencatat pembayaran yang sama sebagai pemasukan manual. Tanggal pesanan dan pembayaran dibentangkan beberapa hari ke belakang, sehingga mungkin berada pada periode bulan sebelumnya. Riwayat ini adalah contoh, bukan bukti transaksi atau uang sungguhan.

Sebelum menjalankan terhadap database demo: jalankan dulu tes `LocalDemoHistorySeederTest` pada SQLite in-memory; buat backup database demo; hentikan sementara penulis aplikasi dan tunnel; pastikan database target dan akun di salinan lokal. Jangan jalankan `migrate:fresh`, `db:seed` tanpa `--class`, atau perintah purge. Setelah semua prasyarat diverifikasi, jalankan satu kali:

```powershell
& $php artisan db:seed --class=LocalDemoHistorySeeder
```

Jika penanda sudah ada, alat menolak seluruh transaksi; jangan hapus penanda atau data untuk memaksa pengulangan. Periksa pesanan, pembayaran dan buku kas melalui aplikasi. Riwayat bertambah pada database yang ada, tidak dibuat otomatis saat Git pull.

**Keamanan tunnel:** akun `UserSeeder` memakai kata sandi yang tersedia publik di kode. Jika akun tersebut masih memakai kata sandi bawaan, siapa pun yang menemukan tunnel dapat masuk, termasuk sebagai admin. Ganti kata sandi akun demo dengan kata sandi unik sebelum mengaktifkan tunnel, batasi paparan dan pakai data fiktif; jangan tempel kata sandi atau `.env` ke chat. Route demo lama juga memiliki risiko duplikasi POST dan dapat dijangkau secara publik dalam mode lokal. Tutup tunnel setelah sesi. Perubahan ini tidak mengaktifkan Xendit ataupun link aman prototipe.
