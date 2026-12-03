# Menjalankan SIMALUN di komputer sendiri (Windows)

Panduan singkat ketika `php artisan` berhenti dengan pesan seperti:

```
SQLSTATE[HY000] [2002] No connection could be made because the target machine
actively refused it (Connection: mysql, Host: 127.0.0.1, Port: 3306, ...)
```

**Artinya:** tidak ada server MySQL/MariaDB yang mendengarkan di `127.0.0.1:3306`.
Ini bukan kesalahan aplikasi — Laravel hanya tidak menemukan servernya.

Kenapa yang gagal lebih dulu justru `optimize:clear`: `.env` memakai
`CACHE_STORE=database`, sehingga perintah itu mencoba `DELETE FROM cache` ke
MySQL yang sedang mati.

---

## 1. Nyalakan MySQL

Pilih salah satu yang kamu pakai:

| Alat | Langkah |
| --- | --- |
| XAMPP | Buka **XAMPP Control Panel** → baris **MySQL** → **Start** (status harus hijau) |
| Laragon | **Start All** |
| MySQL sebagai layanan Windows | PowerShell **sebagai Administrator**: `net start mysql` (nama bisa `mysql80`, `MySQL80`, lihat langkah 2) |

## 2. Pastikan port 3306 benar-benar terbuka

```powershell
Test-NetConnection 127.0.0.1 -Port 3306 | Select-Object TcpTestSucceeded
```

Harus `True`. Kalau masih `False`:

```powershell
Get-Service *mysql*                 # nama layanan yang terpasang
netstat -ano | findstr :3306        # ada yang memakai port ini?
```

- Kalau port 3306 dipakai proses lain (mis. MySQL lain di port yang sama),
  hentikan salah satunya: `net stop <nama-layanan>`.
- Kalau XAMPP menolak start karena "port 3306 in use", tutup layanan MySQL
  lain lebih dulu, baru Start lagi.

## 3. Pastikan basis datanya ada

Nama basis data di proyek ini dibaca dari `.env` (`DB_DATABASE`). Untuk contoh
`berkah_preview_dev`:

```powershell
mysql -u root -e "SHOW DATABASES;"
mysql -u root -e "CREATE DATABASE berkah_preview_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

(Kalau `mysql` tidak dikenali, jalankan dari folder `C:\xampp\mysql\bin` atau
pakai phpMyAdmin di http://localhost/phpmyadmin.)

## 4. Siapkan skema dan data

```powershell
php artisan optimize:clear
php artisan migrate
```

`php artisan migrate --seed` hanya untuk basis data **kosong**; pada basis data
yang sudah berisi data UAT, `migrate` saja.

## 5. Tautkan folder unggahan

Foto papan disimpan di `storage/app/public`, sedangkan peramban memintanya dari
`/storage/…`. Tanpa tautan, **semua foto tampil rusak** meski berkasnya ada:

```powershell
php artisan storage:link
```

Tautan ini tidak ikut Git, jadi harus dibuat sekali di setiap pemasangan.

Kalau `php artisan storage:link` menjawab **"link already exists" tetapi foto
tetap rusak**, jalankan pemeriksaan:

```powershell
php artisan media:check
```

Perintah ini memisahkan tiga penyebab yang tampak sama di peramban:

| Hasil `media:check` | Artinya | Tindakan |
| --- | --- | --- |
| `public/storage menunjuk …` (peringatan) | Tautan ada, tetapi menunjuk folder lain (sisa pemasangan lama / junction ke proyek lain) | Hapus `public\storage`, lalu `php artisan storage:link` |
| `Berkas tidak ada: Papan #3 …` | Record di basis data menunjuk foto yang tidak ada di mesin ini (basis data disalin, foto terhapus) | Unggah ulang foto lewat panel katalog — etalase menampilkan bidang kosong, bukan ikon gambar rusak |
| `Jenis: folder biasa (bukan tautan)` | `public/storage` adalah folder sungguhan — mungkin sisa pemasangan lama, atau dibuat manual. Berkasnya ada di `storage/app/public`, tetapi tidak dilayani server | `Remove-Item public\storage -Recurse -Force`, lalu `php artisan storage:link` |
| `public/storage belum ada` | Tautan belum dibuat | `php artisan storage:link` |

Pemeriksaan tambahan tanpa artisan:

```powershell
Get-Item public\storage | Format-List LinkType, Target, Attributes
Get-ChildItem storage\app\public -Recurse -File | Select-Object -First 10 FullName
```
Kalau Windows menolak membuat symlink, jalankan terminal **sebagai
Administrator**, atau aktifkan **Developer Mode**, atau pakai junction:

```powershell
cmd /c mklink /J public\storage storage\app\public
```

## 6. Jalankan

```powershell
php artisan serve
```

Buka http://127.0.0.1:8000 (etalase) dan http://127.0.0.1:8000/admin (panel).
Setelah mengubah CSS/JS, tekan **Ctrl+Shift+R** sekali.

## 7. Periksa peta situs

```powershell
php artisan sitemap:check
```

Perintah ini menyebut URL mana yang tidak absolut, ganda, ber-`lastmod` salah,
tidak membalas 200, atau justru dilarang `robots.txt`. Kalau keluarannya
"Basis data tidak bisa dihubungi", kembali ke langkah 1.

`php artisan test` **tidak** memerlukan MySQL: `phpunit.xml` memakai SQLite di
memori (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`). Karena itu pengujian
bisa hijau sementara halaman di browser masih galat — dan sebaliknya.

Suite penuh membutuhkan lebih dari batas PHP 128 MB pada hasil pengujian
Windows yang dilaporkan. `phpunit.xml` memakai `tests/bootstrap.php` untuk
memberi proses PHPUnit batas minimal 512 MB; batas yang sudah lebih tinggi atau
tidak terbatas tetap dipertahankan. Ini tidak mengubah `php.ini`, proses web,
atau perintah Artisan lain. `php artisan test` menjalankan PHPUnit sebagai
proses baru, jadi `php -d memory_limit=512M artisan test` saja tidak menjamin
batas proses anak ikut berubah. Bootstrap hanya berlaku bila konfigurasi
PHPUnit proyek digunakan (bukan jika diganti dengan `--bootstrap` sendiri).

Jika masih muncul kehabisan memori, kirim perintah lengkap dan nama tes terakhir
yang tercetak; lokasi alokasi yang gagal belum tentu sumber konsumsi memori.

---

## Kalau tidak ingin bergantung pada MySQL sama sekali

Untuk sekadar melihat tampilan, cache dan sesi bisa dipindah ke berkas:

```dotenv
CACHE_STORE=file
SESSION_DRIVER=file
QUEUE_CONNECTION=sync
```

Tetapi **halaman tetap membutuhkan basis data** untuk memuat papan, pesanan, dan
buku kas — jadi ini hanya menghilangkan galat `optimize:clear`, bukan
membuat aplikasi berjalan tanpa basis data.
