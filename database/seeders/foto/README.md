# Foto katalog (data contoh/pengembangan)

Taruh foto papan di sini, lalu jalankan:

```bash
php artisan db:seed --class=CatalogSeeder
```

- **Subfolder = kategori.** `foto/Wisuda/papan-wisuda-01.jpg` masuk kategori "Wisuda".
- **Nama berkas = nama produk.** `papan-wisuda-merah-01.jpg` → "Papan Wisuda Merah".
- **Harga** dibaca dari `katalog.csv` di folder ini bila ada
  (jalankan `php artisan simalun:import-catalog . --template` untuk membuatnya).
  Tanpa CSV, dipakai harga contoh Rp 150.000/hari — **hanya untuk pengembangan**.
- Format: jpg/jpeg/png/webp, maksimal 5 MB per foto.

Berkas di folder ini ikut ter-commit, jadi jangan taruh foto produksi yang besar
di sini. Panduan lengkap: `docs/IMPOR-KATALOG.md`.
