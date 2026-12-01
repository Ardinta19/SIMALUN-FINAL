# Editor: kenapa ada "Problems" padahal kodenya benar

Dokumen ini menjawab satu keluhan yang wajar muncul begitu proyek dibuka di
VS Code: tab **Problems** menampilkan belasan galat di

```
storage/framework/views/0b019811b28bca8edcdc60be42de2a48.php
```

padahal tidak ada satu pun berkas dengan nama itu di repo.

## Apa isi folder itu

`storage/framework/views/` adalah **hasil kompilasi Blade**. Setiap kali
halaman dirender, Laravel mengubah `resources/views/**/*.blade.php` menjadi PHP
biasa, menamainya dengan hash, dan menyimpannya di sana. Berkas itu:

- dibuat ulang otomatis setiap view berubah;
- tidak pernah masuk git (`storage/framework/views/.gitignore` berisi `*`);
- boleh dihapus kapan saja — Laravel akan mengompilasi ulang.

Jadi hash di nama berkas itu tidak berarti apa-apa bagi Anda; sumbernya tetap
`resources/views/...`.

## Kenapa 20 dari 22 masalah itu **palsu**

Intelephense memeriksa berkas PHP tanpa tahu bahwa berkas itu lahir dari Blade.
Tiga contoh yang berulang:

| Pesan | Sebenarnya |
| --- | --- |
| `Undefined variable '$__env'` | Blade menyuntikkan `$__env` (objek view) ke setiap hasil kompilasi. Variabel itu memang tidak ada di teks berkas. |
| `Undefined variable '$date'`, `$receiving`, `$returning` | Berasal dari `@foreach($tanggal as $date)` di view. Blade menuliskannya sebagai `foreach (… as $date)` di dalam situasi yang tidak bisa dilacak Intelephense. |
| `Undefined method 'user'` | `auth()->user()` di dalam direktif; tipenya baru diketahui saat runtime. |

Tidak satu pun dari ketiganya bisa muncul saat halaman dibuka. Yang benar-benar
menghasilkan galat hanyalah **sintaks PHP** hasil kompilasi — dan itu yang
dijaga alat kita sendiri.

## Kenapa 2 sisanya dulu nyata

```
Syntax error: unexpected token 'endif'  (…, ln 121 dan ln 307)
```

Itu adalah hasil kompilasi **sebelum** perbaikan `795fcba`:

- `3ff6b7083f1…` → `rental/return-sheet.blade.php`;
- `daefb0cf6ed6…` → `rental/vouchers.blade.php`.

Keduanya sudah diperbaiki di sumbernya (`WIB@if(...)` → `WIB @if(...)`, karena
Blade hanya mengenali direktif yang didahului batas kata). Berkas kompilasi
lama tetap tertinggal sampai dibersihkan.

## Membersihkan sekali

```bash
php artisan view:clear
```

Setelah itu dua galat `endif` hilang. Galat palsu `$__env` akan muncul lagi
begitu halaman dibuka (karena berkas kompilasi dibuat ulang), jadi langkah
kedua di bawah ini yang membuatnya berhenti mengganggu.

## Supaya tidak kembali (sudah disiapkan di repo)

`.vscode/settings.json` sudah memuat pengecualian untuk Intelephense:

```json
"intelephense.files.exclude": [
  "**/storage/framework/views/**",
  "**/storage/framework/cache/**",
  "**/storage/framework/sessions/**",
  "**/storage/logs/**",
  "**/public/build/**",
  "**/node_modules/**",
  "**/vendor/**"
]
```

Ditambah `files.watcherExclude` (agar VS Code tidak memantau ribuan berkas
`vendor/`) dan `search.exclude` (agar Ctrl+Shift+F tidak menelusuri hasil
kompilasi). Buka ulang folder proyek di VS Code, lalu jalankan
**Developer: Reload Window** sekali.

Berkas itu kini **ikut repo** — `.gitignore` dikecualikan khusus untuk
`settings.json` dan `extensions.json`, sedangkan isi `.vscode` lain tetap
diabaikan.

`.vscode/extensions.json` merekomendasikan dua ekstensi: Intelephense (PHP) dan
Laravel Blade (penyorotan sintaks `*.blade.php`).

### Memakai editor lain

| Editor | Setelan yang sama |
| --- | --- |
| PhpStorm | Settings → Directories → tandai `storage/framework/views`, `vendor`, `node_modules` sebagai **Excluded** |
| Neovim / LSP lain | tambahkan `storage/framework/view*` ke `root_dir` exclusion pada klien PHP Anda |
| Sublime / TextMate | sembunyikan folder `storage/framework/views` dari sidebar |

## Cara memeriksa sintaks Blade yang **benar**

Intelephense tidak bisa memeriksa Blade dengan tepat. Untuk itu ada dua jalur
yang dipakai repo ini:

```bash
php artisan test --filter=BladeDirectiveBalanceTest   # keseimbangan direktif
php tools/lint-blade.php                              # kompilasi asli + php -l
```

`tools/lint-blade.php` memakai `BladeCompiler` asli aplikasi, lalu menjalankan
`php -l` pada hasil kompilasinya — persis tahap yang dulu memunculkan
`unexpected token "endif"`. Hasil terakhir di repo ini: **90 view, 0 galat**.
