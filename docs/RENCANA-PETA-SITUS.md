# Rencana perbaikan peta situs (`/sitemap.xml`)

Ditulis 2026-11-22 · branch `arena/abd2ecb2-simalun-final`

Status: **L2, L3, L4, dan L6 sudah dieksekusi** (lihat §9.163). Yang belum: L1 (butuh tiga baris error dari pemilik) dan L5 (robots.txt dinamis).

---

## 1. Apa yang ada sekarang (dibaca langsung dari kode)

| Bagian | Isi |
| --- | --- |
| Rute | `Route::get('/sitemap.xml', [RentalCatalogController::class, 'sitemap'])->name('sitemap')` — publik, tanpa middleware |
| Pengambilan data | `RentalProduct::where('is_active', true)->whereHas('category', is_active)->orderByDesc('updated_at')->get(['id','updated_at'])` |
| Tampilan | `resources/views/catalog/sitemap.blade.php` — `<urlset>` 0.9, satu `<url>` untuk beranda, satu per papan |
| Isi per URL | `<loc>` absolut dari `route()`, `<lastmod>` dari `updated_at` (`toAtomString()`), `<changefreq>`, `<priority>` |
| Header | `Content-Type: application/xml; charset=UTF-8`, `Cache-Control: public, max-age=3600` |
| robots.txt | Statis, `Allow: /` + 20 baris `Disallow`, **tanpa** baris `Sitemap:` (disengaja; alamatnya absolut, domain tidak diketahui dari berkas statis) |
| Tes | `SitemapTest` (2 tes: rute/berkas/namespace, dan isi), `UiDefaultsTest` (§robots.txt) |

**Kesimpulan penting:** berkas XML-nya sendiri tidak melanggar spesifikasi — deklarasi XML di byte 0,
namespace benar, `&` pada URL sudah di-escape Blade, `lastmod` memakai format ISO 8601 dengan offset.
Jadi "3 error" hampir pasti datang dari **tiga URL bernilai** (atau tiga keluhan alat pemeriksa),
bukan dari bentuk XML-nya.

---

## 2. "3 error" itu apa? Empat kandidat, dari yang paling mungkin

Saya belum bisa memastikan karena tidak ada teks error-nya. Urutan di bawah adalah dugaan
berdasarkan kode yang ada, masing-masing dengan cara membuktikannya dalam hitungan detik.

| # | Yang tertulis di alat pemeriksa | Penyebab yang mungkin dari sisi kita | Cara memastikan |
| --- | --- | --- | --- |
| **A** | "URL tidak dapat dirayapi" / "Dialihkan" / "404" pada **3 URL** — dan 3 itu = jumlah papan aktif | `<loc>` memakai `http://localhost` (APP_URL bawaan) atau `http://` padahal situs di `https://`; proxy TLS tidak dipercaya sehingga `route()` menghasilkan skema salah | Buka `/sitemap.xml`, lihat awalan setiap `<loc>`. Kalau `http://localhost`, ini penyebabnya. |
| **B** | "Sitemap tidak tercantum di robots.txt" | `public/robots.txt` statis tidak punya baris `Sitemap:` | Lihat `public/robots.txt` |
| **C** | "URL tidak diizinkan robots.txt" pada 3 URL | Tidak mungkin dari aturan sekarang (`Allow: /`), kecuali ada aturan baru di server | Cocokkan `Disallow` dengan `loc` |
| **D** | "Deklarasi XML tidak di awal berkas" / "Sitemap tidak dapat dibaca" | Whitespace/BOM sebelum `<?xml` (dari server, bukan Blade) atau `Content-Type` ditimpa middleware | `curl -sI` + `curl -s` lalu lihat byte pertama |

Catatan jujur: kalau error-nya dari **Google Search Console**, labelnya biasanya
"Tidak dapat dirayapi", "Ditemukan — belum diindeks", atau "Dialihkan", dan selalu **per URL**.
Jumlah 3 yang sama dengan jumlah papan aktif sangat mengarah ke kandidat **A**.

---

## 3. Rencana satu putaran (6 langkah, satu commit)

Semua langkah di bawah bisa dikerjakan berurutan dalam satu putaran dan diakhiri satu
`git commit && git push`. Langkah yang butuh data darimu hanya L1.

### L1 · Diagnostik (5 menit, di mesinmu) — **butuh 3 baris darimu**

```powershell
Copy-Item .env .env.backup -ErrorAction SilentlyContinue
Select-String -Path .env -Pattern '^APP_URL'
Start-Process http://127.0.0.1:8000/sitemap.xml          # lihat awalan <loc>
Invoke-WebRequest http://127.0.0.1:8000/sitemap.xml | Select-Object -Expand Content | Select-Object -First 12
```

Tempelkan: (1) tiga baris error dari alat pemeriksa, (2) dari mana error itu muncul
(Search Console / validator daring / browser), (3) nilai `APP_URL`.

### L2 · Isi peta situs: hanya URL yang benar-benar hidup

- Saring papan aktif **dan** kategori aktif **dan** `updated_at` tidak null.
- Tambah `whereHas('category')` tetap, plus buang papan yang kategorinya nonaktif
  (sudah ada) **dan** yang `updated_at`-nya null (belum pernah disimpan / data impor).
- `lastmod` beranda = `updated_at` terbaru di antara papan; per papan = miliknya sendiri.
- Hapus `<changefreq>` dan `<priority>`: Google menyatakan keduanya **diabaikan**; menyimpannya
  hanya menambah kolom yang membingungkan saat diperiksa alat lain. (Bisa dibatalkan kalau
  kamu ingin tetap ada — tidak memengaruhi validitas.)

### L3 · Alamat absolut yang benar

- Paksa skema mengikuti permintaan: `URL::forceScheme('https')` **hanya** saat `app()->isProduction()`
  dan `config('app.url')` berawalan `https`, di `AppServiceProvider::boot()`.
- Tambahkan tes: di lingkungan produksi tiruan, setiap `<loc>` berawalan `https://`.
- Ini memperbaiki kandidat **A** tanpa menyentuh berkas XML.

### L4 · Header & cache: berhenti menyajikan daftar basi

Penyebab "404 pada 3 URL" yang paling sering terlewat: papan dinonaktifkan, tetapi sitemap
masih **ter-cache satu jam** sehingga URL mati masih ditawarkan.

- `ETag` dari `max(updated_at)` + jumlah URL, dan `Last-Modified` dari `updated_at` terbaru.
- `Cache-Control: public, max-age=300, stale-while-revalidate=3600` (turun dari 3600 ke 300 detik).
- Balas `304` bila `If-None-Match` cocok.

### L5 · robots.txt: jujur soal `Sitemap:`

Berkas statis tidak tahu domain, jadi baris `Sitemap:` tidak bisa benar dari sana. Dua pilihan,
pilih satu saat eksekusi:

- **(a) tetap statis** — tanpa baris `Sitemap:`; pendaftaran lewat Search Console (kondisi sekarang), atau
- **(b) rute dinamis** `GET /robots.txt` yang menulis `Sitemap: {absolute}`, **disertai** menghapus
  `public/robots.txt` (kalau tidak, server web menyajikan berkas statis lebih dulu) dan
  **memindahkan** pemeriksaan `UiDefaultsTest` dari berkas ke respons.

Rekomendasi saya: **(b)**, karena itu menghilangkan satu kelas error ("sitemap tidak tercantum
di robots.txt") untuk selamanya dan tidak lagi bergantung pada ingatan pemilik saat menyalin berkas.
Risikonya kecil tetapi nyata: kalau server produksi punya aturan khusus untuk `/robots.txt`,
rute itu bisa tertutup. Karena itu eksekusinya harus disertai tes + catatan deploy.

### L6 · Tes & verifikasi (dijalankan sebelum commit)

Tes baru di `tests/Feature/SitemapTest.php`:

1. **XML well-formed** — `simplexml_load_string($response->getContent())` tidak `false`.
2. **Semua `<loc>` absolut, unik, dan satu domain** — tidak ada `localhost` pada `APP_URL` produksi.
3. **`<lastmod>` format W3C** — `YYYY-MM-DDTHH:MM:SS+07:00`, tidak ada yang kosong.
4. **Papan nonaktif, kategori nonaktif, dan `updated_at` null tidak terdaftar.**
5. **`ETag` & `304`** — permintaan kedua dengan `If-None-Match` membalas `304`.
6. **robots.txt** (kalau pilihan b)** — memuat `Sitemap: ` absolut, tetap memuat seluruh `Disallow` lama,
   dan tetap tidak menyebut "belum dibuat otomatis".

Lalu `php artisan test --filter='Sitemap|UiDefaults'`, `php artisan optimize:clear`, dan satu commit:
`Peta situs: URL absolut, lastmod akurat, ETag, robots dinamis`.

---

## 4. Definisi selesai (acceptance)

- [ ] `/sitemap.xml` lolos validator XML (tanpa error, tanpa warning bentuk).
- [ ] Setiap `<loc>` bisa dibuka dan membalas **200** (bukan 301/302/404) di lingkungan pemasangan.
- [ ] Tidak ada URL papan nonaktif di dalamnya, termasuk dalam 5 menit setelah admin menonaktifkan.
- [ ] Alat pemeriksa yang tadi melaporkan 3 error melaporkan **0 error** setelah `git pull` + `optimize:clear`.
- [ ] `php artisan test` tetap hijau (target: 626 lulus + tes baru).
- [ ] `docs/AUDIT-RITME-VISUAL-DAN-GERAK.md` mendapat §9.163 berisi keputusan + alasan.

## 5. Yang **tidak** akan saya ubah

- Tidak menambah `<image:image>`, halaman pesanan/akun/admin tetap tidak didaftarkan.
- Tidak menyentuh `SitemapTest` lama selain menambah tes baru (tes lama tetap jadi penjaga regresi).
- Tidak memindahkan `robots.txt` ke rute **kecuali** L5(b) dipilih.

## 6. Kalau kamu ingin lebih cepat

Cukup balas tiga baris error itu. Kalau ternyata error-nya memang kandidat **A** (URL `localhost`/
`http`), L2–L4 sudah cukup dan bisa saya kerjakan + uji dalam satu putaran tanpa mengubah robots.txt.
