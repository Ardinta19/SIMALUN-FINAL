# Foto katalog Berkah Kreatif

Folder ini berisi **katalog nyata**: 52 foto dalam 7 subfolder (Convex,
Flowerboard, Jumbo, Akrilik, Flowerbox, Gelombang, Mirror) dan `katalog.csv`
yang mendefinisikan 14 produk, 46 varian warna, harga, serta stok.

Pasang ke basis data dengan:

```bash
php artisan db:seed --class=CatalogSeeder
```

- **Subfolder = kategori.** `foto/Wisuda/papan-wisuda-01.jpg` masuk kategori "Wisuda".
- **Nama berkas = nama produk.** `papan-wisuda-merah-01.jpg` → "Papan Wisuda Merah".
- **Harga, varian, dan stok** dibaca dari `katalog.csv` di folder ini.
  Menambah foto baru: jalankan `php artisan simalun:import-catalog . --template`
  untuk membuat/menyegarkan kerangka CSV, isi harganya, lalu impor lagi.
- Format: jpg/jpeg/png/webp, maksimal 5 MB per foto.

Berkas di folder ini ikut ter-commit, jadi jangan taruh foto produksi yang besar
di sini. Panduan lengkap: `docs/IMPOR-KATALOG.md`.
