# Menghapus data: pesanan uji vs data katalog

Dua hal berbeda, dan mencampurnya berbahaya:

| Kebutuhan | Alat | Akibat |
| --- | --- | --- |
| Mengosongkan **riwayat pesanan** untuk UAT dari nol | `php artisan rental:purge-orders` | pesanan, unit, pembayaran, desain, riwayat hilang; **katalog, voucher, universitas, akun tetap** |
| Menghapus **satu** papan/kategori/voucher/paket yang salah input | tombol Hapus di panel | hanya baris itu; ditolak bila sudah dipakai pesanan |
| Mengulang **seluruh** basis data dari nol | `php artisan migrate:fresh --seed` | **semua** hilang, termasuk katalog dan akun — jangan pada basis data berisi data |

## 1. Mengosongkan riwayat sewa di lingkungan uji

**Berhenti jika belum yakin database dan storage benar-benar khusus uji.**
`APP_ENV=local` saja tidak membuktikan database yang terhubung bukan produksi.
Cadangkan database dengan alat yang sesuai (misalnya ekspor dari pengelola MySQL)
dan cadangkan storage secara terpisah. Verifikasi cadangan dapat dipulihkan.
Hentikan scheduler dan pastikan tidak ada pengguna/proses lain yang menulis pesanan
selama pembersihan. Jangan jalankan `migrate:fresh` atau seeder.

Di PowerShell dari folder proyek, **setelah versi perintah ini diperbarui dan
pengujian lulus**, periksa dampak tanpa menghapus:

```powershell
php artisan rental:purge-orders --dry-run --with-notifications
```

Tabel menampilkan jumlah baris yang diperiksa; baris relasi yang terhapus
melalui cascade tidak dirinci satu per satu. Pastikan database dan angka sesuai.
Jangan mengirim isi `.env`, informasi akun, atau bukti pembayaran ke chat.
Setelah yakin dan tersedia cadangan, perintah interaktif berikut menghapus data:

```powershell
php artisan rental:purge-orders --with-notifications
```

Jawab **no** jika ragu. Jangan gunakan `--force` untuk menghindari konfirmasi.
Perintah menghapus semua pesanan sewa beserta unit, pembayaran, koreksi,
pengembalian dana, pratinjau, referensi, penilaian terkait, dan peristiwa sewa.
Catatan kas yang berasal dari pembayaran/pengembalian sewa ikut dihapus;
**catatan kas manual dan audit admin tetap ada**. `--with-notifications` hanya
menghapus notifikasi bertipe `RentalUpdate`; notifikasi lain tetap ada.

Akun, kategori, papan, varian, paket, item tambahan, universitas, voucher, dan
pengaturan pembayaran dipertahankan. Kuota `used_count` dikurangi sebesar jumlah
catatan pemakaian sewa yang terhapus, bukan direset sembarangan; penggunaan
modul lain tetap diperhitungkan. Jika hitungan kurang dari catatan sewa, proses
gagal dan transaksi dibatalkan. Bila data sebelumnya sudah tidak konsisten,
jangan memperbaikinya dengan menebak: lakukan pemeriksaan terpisah.

**Berkas fisik** bukti pembayaran, pratinjau desain, dan referensi tidak
dihapus dari storage oleh perintah ini. Baris pesanan di database hilang,
tetapi berkas lama masih ada. Jangan menghapus folder storage secara massal:
folder yang sama mungkin memuat katalog atau berkas lain. Penanganan berkas
memerlukan inventaris dan keputusan terpisah.

Pilihan tambahan `--keep-finance` mempertahankan catatan kas sewa; jangan
memakainya bila memang ingin menghapus catatan pembayaran sewa. Perintah tidak
mereset nomor otomatis atau menghapus kas manual dan audit.

### Menggunakan kembali Gmail dari satu akun uji yang telah dihapus

Akun yang dihapus melalui profil memakai soft delete: email, nomor HP dan
identitas Google masih melekat. Login Google di aplikasi ini **tidak membuat
akun baru**; akun baru harus didaftarkan lewat formulir terlebih dahulu.

Setelah memastikan lingkungan uji dan cadangan, serta setelah tes perubahan
perintah lulus, jalankan secara interaktif:

```powershell
php artisan user:release-deleted-test-identity
```

Masukkan email akun yang telah dihapus **hanya di terminal sendiri**. Periksa
identitas yang ditampilkan dan jawab **no** jika bukan akun yang tepat. Jika
menjawab yes, email, nomor HP, kaitan Google dan token reset lama dilepaskan
dari satu akun pelanggan yang sudah soft-delete. Akun lama tetap terhapus dan
barisnya tetap tersimpan untuk riwayat/audit; ini tidak memulihkan atau menghapus
akunnya secara permanen. Akun aktif, akun admin, serta akun yang sebelumnya
dinonaktifkan admin tidak dapat diproses. Tidak ada opsi tanpa konfirmasi.

Kemudian daftar akun baru melalui `/daftar` dengan data milik sendiri dan email
tersebut; setelah berhasil, keluar dan pilih **Masuk dengan Google** dengan
akun Google yang sama. Jika aplikasi menunjukkan masalah, berhenti dan catat
pesan tanpa mengirim email atau data rahasia. Jalankan tes terkait sebelum
menggunakan perintah pada data lokal; hasil tes yang ditambahkan belum
merupakan bukti browser atau OAuth sesungguhnya.

## 2. Tombol Hapus di panel

Semua hapus memakai satu pola: **dua langkah**.

```
[ Hapus papan ▾ ]  →  "Papan Mawar beserta 2 warna dan 1 paket durasinya
                        akan dihapus permanen, termasuk fotonya."
                        [ Ya, hapus papan ]
```

Tidak ada `confirm()` bawaan peramban: teksnya tidak bisa menjelaskan akibat, tidak bisa digayakan, dan diblokir sebagian peramban. Bila sesuatu tidak boleh dihapus, tombolnya **tidak dirender** dan alasannya yang tampil.

### Matriks hapus

| Data | Boleh dihapus bila | Bila tidak | Alasan teknis |
| --- | --- | --- | --- |
| Kategori | belum berisi papan | nonaktifkan | `rental_products.rental_category_id` = `restrictOnDelete` |
| Papan | belum pernah dipesan | nonaktifkan | `rental_order_units.rental_product_id` = `restrictOnDelete`; riwayat menunjuk ke sini |
| Warna papan | tidak menahan tanggal | nonaktifkan | stok per warna harus bisa ditelusuri |
| Paket durasi | belum dipakai unit | nonaktifkan | `rental_order_units.rental_duration_package_id` = `restrictOnDelete` |
| Item tambahan | belum dipakai unit | nonaktifkan | `rental_order_unit_addons.rental_addon_id` |
| Voucher | belum pernah dipakai | nonaktifkan | `rental_voucher_usages` = `cascadeOnDelete`; catatan pemakaian tidak boleh hilang diam-diam |
| Universitas & tarif | selalu boleh | — | pesanan menyimpan salinan nama + tarifnya sendiri |
| Catatan kas manual | `source_type = manual` | — | catatan dari pembayaran sewa bersumber dari pesanan (403) |
| QRIS / instruksi bayar | ada tombol hapus QRIS | — | baris pengaturan hanya satu |

Prinsipnya: **data yang sudah menyentuh uang atau riwayat tidak dihapus; ia dinonaktifkan.** Menonaktifkan sudah cukup untuk menyembunyikannya dari katalog dan checkout.

## 3. Yang sengaja **tidak** punya tombol hapus

| Data | Alasan | Jalan keluarnya |
| --- | --- | --- |
| Pesanan & unit | riwayat uang dan serah terima; menghapusnya membuat buku kas dan rekap tidak bisa dipertanggungjawabkan | batalkan unit (tetap tercatat) atau `rental:purge-orders` bila memang seluruh riwayat uji |
| Pembayaran, koreksi, pengembalian dana | bukti transaksi | koreksi/kembalikan dana lewat panel, jangan hapus |
| Catatan kas dari pembayaran sewa | lahir dari pesanan, bukan dari buku kas (403 bila dipaksa) | perbaiki lewat koreksi pembayaran |
| Akun pengguna | jejak audit "siapa mengubah apa" menunjuk ke akun | `php artisan user:edit` (nonaktifkan), `php artisan user:restore` |
| Notifikasi | riwayat pemberitahuan | `php artisan rental:prune-notifications` |

**Catatan keamanan `user:edit`:** Jangan gunakan perintah ini untuk mengganti email atau kata sandi sampai temuan invalidasi Google/token/sesi pada `docs/AUDIT-KEAMANAN-STATIS.md` diperbaiki dan diuji. Penonaktifan tidak menjamin request yang sedang berjalan langsung berhenti, dan perintah belum menjaga agar selalu ada admin aktif. Pastikan tujuan, backup, dan akun admin lain sebelum operasi akun.

## 4. Setelah purge: pastikan aplikasi siap dipakai lagi

1. `/admin/sewa` → daftar kosong, antrean berangka 0.
2. `/` dan `/admin/katalog` → papan, warna, paket dan item tambahan masih ada.
3. `/admin/voucher-sewa` → voucher tetap ada; pastikan hitungan pemakaian sesuai data yang dipertahankan.
4. `/admin/buku-kas` → kosong bila catatan sewa ikut dihapus; saldo awal tidak terpengaruh.
5. Buat satu pesanan uji dari katalog sampai selesai.
