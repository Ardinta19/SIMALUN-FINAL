# Mengisi katalog dari folder foto

Katalog bisa diisi tanpa mengetik satu per satu di panel admin: taruh fotonya di
satu folder, jalankan satu perintah, selesai. Ada dua jalur — pilih yang cocok.

| | Jalur A — foto masuk Git | Jalur B — foto tetap di komputer kamu |
| --- | --- | --- |
| Cocok untuk | foto contoh/pengembangan, atau minta saya (agen) menyusun nama & deskripsi | **data produksi** dengan foto asli |
| Foto masuk repo? | ya (`database/seeders/foto/`) | tidak pernah |
| Yang menjalankan impor | saya, di sandbox, lalu hasilnya di-commit | kamu, di mesin sendiri (Windows/MySQL) |

---

## Jalur A — push folder foto ke branch ini

Branch: `arena/abd2ecb2-simalun-final`. Jalankan di PowerShell, di folder
proyek (`berkah-preview`):

```powershell
cd C:\path\ke\berkah-preview

# 1. Pastikan di branch yang benar dan sudah sinkron
git switch arena/abd2ecb2-simalun-final
git pull --ff-only origin arena/abd2ecb2-simalun-final

# 2. Salin folder fotomu ke sini (subfolder = kategori)
#    contoh: database\seeders\foto\Wisuda\papan-wisuda-merah-01.jpg
mkdir database\seeders\foto
Copy-Item -Recurse "C:\foto-katalog\*" database\seeders\foto\

# 3. Tambahkan HANYA folder itu — jangan `git add .`
git add database\seeders\foto
git status

# 4. Commit & push
git commit -m "Tambah foto katalog"
git push origin arena/abd2ecb2-simalun-final
```

Aturan yang membuat ini aman:

- **`git add database\seeders\foto` saja.** `git add .` bisa ikut menarik
  berkas lain yang belum selesai dikerjakan.
- **Format:** `.jpg`, `.jpeg`, `.png`, atau `.webp`; maksimal **5 MB/foto**
  (batas unggahan panel admin). Idealnya sisi terpanjang ≤ 1600 px — importer
  mengecilkannya sendiri bila GD tersedia.
- **Nama berkas = nama produk.** `papan-wisuda-merah-01.jpg` → “Papan Wisuda
  Merah”. Nomor urut di ujung dibuang. Pemisah `-`/`_` menjadi spasi.
- **Subfolder = kategori.** `foto/Wisuda/…` masuk kategori “Wisuda”;
  `foto/Acara/…` masuk “Acara”. Foto di akar folder masuk kategori `--kategori`
  (bawaan: “Katalog”).
- **Harga tidak boleh dikarang.** Kalau tidak ada `katalog.csv`, importer berhenti
  dan menyebut nomor baris yang harga belum diisi.
- Bila repo terasa berat (> ±50 MB foto), pakai Jalur B.

Setelah push, saya akan: membaca foldernya, menyusun `katalog.csv` (nama,
kategori, ukuran, deskripsi), meminta konfirmasi harga dari kamu, lalu
meng-commit hasilnya sehingga katalog di mesinmu tinggal `git pull` +
`php artisan db:seed --class=CatalogSeeder` (atau impor langsung).

Kalau `git push` ditolak (`non-fast-forward`):

```powershell
git pull --rebase origin arena/abd2ecb2-simalun-final
git push origin arena/abd2ecb2-simalun-final
```

---

## Jalur B — impor di mesin sendiri (foto tidak masuk Git)

Semua dilakukan lokal; tidak ada foto yang dikirim ke mana pun.

```powershell
# 0. Dependensi & tautan storage
composer install
php artisan storage:link

# 1. Susun kerangka CSV dari isi folder (nama & kategori sudah ditebak)
php artisan simalun:import-catalog "C:\foto-katalog" --template

# 2. Buka C:\foto-katalog\katalog.csv di Excel, isi kolom harga (dan koreksi nama)
#    Simpan sebagai CSV UTF-8 (bukan "CSV (Comma delimited)" versi lama).

# 3. Lihat rencananya dulu — tidak menulis apa pun
php artisan simalun:import-catalog "C:\foto-katalog" --dry-run

# 4. Jalankan sungguhan
php artisan simalun:import-catalog "C:\foto-katalog" --force
```

Hasilnya langsung terlihat di `/admin/katalog` dan `/`.

### Tanpa CSV sama sekali

Bila semua papan berharga sama dan namanya cukup diambil dari nama berkas:

```powershell
php artisan simalun:import-catalog "C:\foto-katalog" --harga=225000 --stok=2 --force
```

Nama produk hasil tebakan harus **berbeda di dalam kategori yang sama**.
Misalnya `papan-wisuda-01.png` dan `papan-wisuda-02.png` keduanya menjadi
“Papan Wisuda” karena nomor akhir dibuang. Importer menolak seluruh rencana
sebelum menulis data, bukan menebak apakah itu dua produk atau dua foto produk
sama. Jalankan `--template`, lalu beri nama berbeda di CSV untuk produk
terpisah; atau gabungkan kedua path dengan `|` pada satu baris jika keduanya
foto produk yang sama. Jangan menimpa CSV yang sudah Anda isi; `--template`
akan meminta konfirmasi jika file sudah ada, sedangkan `--force` menimpanya.

---

## Format `katalog.csv`

Pemisah `,` atau `;` (dikenali otomatis). Header opsional; bila tidak ada,
kolom dibaca menurut urutan di bawah.

| Kolom | Isi | Contoh |
| --- | --- | --- |
| `berkas` | path foto relatif terhadap folder; beberapa foto dipisah `\|` | `Wisuda/papan-wisuda-01.jpg\|Wisuda/papan-wisuda-02.jpg` |
| `kategori` | nama kategori (dibuat bila belum ada) | `Wisuda` |
| `nama` | nama produk | `Papan Wisuda Akrilik` |
| `ukuran` | opsional | `60x120 cm` |
| `deskripsi` | opsional | `Akrilik bening, bunga segar` |
| `harga` | angka saja; `Rp 225.000` juga diterima | `225000` |
| `satuan` | `day`/`hari` atau `event`/`acara` | `day` |
| `stok` | jumlah unit | `3` |
| `varian` | `Nama:#rrggbb`, dipisah `;`; boleh `=berkas.jpg` | `Merah:#c0392b;Biru:#1f6feb=putih-02.jpg` |
| `stok_varian` | stok tiap warna, dipisah `\|`, sejajar dengan urutan `varian` | `2\|4` |

Contoh dua baris:

```csv
berkas,kategori,nama,ukuran,deskripsi,harga,satuan,stok,varian,stok_varian
,Jumbo,Jumbo Standing Vertikal,,Rangka standing vertikal,135000,day,20,Pink 1:#e46a8b=07_pink.png;Biru:#3f7fc1=10_biru.png,3|5
Acara/papan-acara-01.jpg|Acara/papan-acara-02.jpg,Acara,Papan Acara Standing,80x180 cm,Standing bunga segar,350000,event,1,,
```

Bila `stok_varian` diisi, tiap warna memakai stok sendiri dan **stok produk
dijumlahkan** dari situ (angka di kolom `stok` diabaikan). Bila kosong, semua
warna mewarisi stok produk.

## Opsi perintah

| Opsi | Arti |
| --- | --- |
| `--template` | tulis `katalog.csv` contoh dari isi folder lalu berhenti |
| `--manifest=PATH` | pakai CSV lain (bawaan: `<folder>/katalog.csv`) |
| `--kategori=`, `--harga=`, `--satuan=`, `--stok=` | nilai bawaan untuk baris yang belum mengisinya |
| `--alt=` | teks alternatif untuk semua foto (aksesibilitas) |
| `--replace` | bersihkan galeri lama produk itu sebelum menambah foto |
| `--dry-run` | tampilkan rencana, tidak menulis apa pun |
| `--force` | jangan minta konfirmasi (untuk skrip) |

## Sifat impor

- **Idempoten.** Produk dicari berdasarkan (kategori, nama); path foto tujuan
  diturunkan dari nama produk + nama berkas. Dijalankan dua kali tidak
  menggandakan produk, foto, maupun varian.
- **Fotonya dikecilkan** ke sisi terpanjang 1600 px (JPEG mutu 82) bila GD
  tersedia, lalu disimpan di `storage/app/public/catalog/photos/`.
- **Stok varian = stok produk.** Papan dengan tiga warna tetap tiga unit, bukan
  sembilan. Bagi stoknya di panel bila perlu.
- **Stok tidak diturunkan diam-diam** bila masih ada pesanan yang menahan
  tanggal — peringatannya dicetak di akhir.
- **Harga tidak pernah dikarang.** Baris tanpa harga ditolak dengan nomor baris.

## Data contoh untuk pengembangan

`php artisan db:seed --class=CatalogSeeder` membaca `database/seeders/foto/`.
Tanpa `katalog.csv`, dipakai harga contoh **Rp 150.000/hari** — hanya untuk
pengembangan, bukan harga jual.

## Bila ada masalah

| Gejala | Sebab & solusi |
| --- | --- |
| `Tidak ada foto di folder …` | ekstensinya bukan jpg/jpeg/png/webp, atau path salah kutip |
| `baris N (…): harga belum diisi` | isi kolom `harga`, atau jalankan dengan `--harga=` |
| `foto "…" tidak ditemukan` | kolom `berkas` memakai path relatif terhadap folder; periksa ejaan/garis miring |
| Foto tampil 403/404 di web | `php artisan storage:link` (Windows: jalankan PowerShell sebagai administrator, atau `php artisan storage:link --relative`) |
| Foto disalin apa adanya | GD tidak aktif di PHP (`php -m | findstr gd`); impor tetap jalan, hanya tak diperkecil |
| CSV dari Excel kacau | simpan ulang sebagai **CSV UTF-8**; importer sudah menangani BOM dan `;` |

---

## Katalog Berkah Kreatif (52 foto, 14 produk)

Katalog yang sekarang ada di repo berasal dari
`database/seeders/foto/` dan manifest
`katalog.csv` di folder yang sama. Strukturnya:

| Kategori | Produk | Warna (varian) | Harga | Satuan |
| --- | --- | --- | --- | --- |
| Convex | Convex Lotus Strawberry Matcha · Convex King and Queen Brown Sugar · Convex Butterfly Fresh Milk | — (tiap desain berbeda bentuk) | 150.000 | per acara |
| Flowerboard | Flowerboard Strawberry Matcha · King and Queen Brown Sugar · Butterfly Fresh Milk | — | 100.000 | per acara |
| Jumbo | Jumbo Standing Vertikal | 7 | 135.000 | per hari |
| Jumbo | Jumbo Tripod Horizontal | 11 | 135.000 | per hari |
| Akrilik | Akrilik Gantung | 10 | 135.000 | per acara |
| Flowerbox | Flowerbox Gelombang | 6 | 100.000 | per acara |
| Gelombang | Gelombang Pita | 6 | 100.000 | per acara |
| Mirror | Mirror Standing Jumbo | 2 | 150.000 | per hari |
| Mirror | Mirror Kubah | 2 | 100.000 | per acara |
| Mirror | Mirror Petak | 2 | 100.000 | per acara |

Stok per warna diacak 1–5 (total 174 unit) dan stok produk = jumlah stok
warnanya. Harga diambil dari badge pada nama berkas (`150K`, `135K`, `100K`).

Memasang di mesin sendiri:

```powershell
php artisan storage:link

# Cara terpendek: seeder katalog (membaca katalog.csv di folder itu)
php artisan db:seed --class=CatalogSeeder

# Atau lewat perintah impor, dengan pratinjau lebih dulu
php artisan simalun:import-catalog database/seeders/foto --dry-run
php artisan simalun:import-catalog database/seeders/foto --force
```

Mengulang perintah ini aman: produk dicocokkan lewat (kategori, nama), foto lewat
path tujuan. Bila nanti ada foto resolusi lebih tinggi dengan nama berkas yang
sama, jalankan dengan `--replace` untuk mengganti galeri tanpa mengubah harga,
varian, maupun pesanan yang sudah ada.
