# Persiapan e2e lokal (belum diuji di browser)

Paket `e2e` 0.26.1 dan `@e2e-dev/web` 0.17.2 dikunci sebagai dev dependency. Konfigurasi menggunakan browser lokal, locator biasa, tanpa model AI, browser cloud, MCP, server otomatis, atau tunnel. `catalog.e2e.js` hanya smoke test tampilan body, bukan bukti pembayaran, keamanan, maupun konkurensi. Jangan menjalankannya terhadap data nyata.

Dokumentasi versi paket menyebut pengguna Windows perlu WSL untuk pengujian web dan Node 22.22.3 atau Node 24.8+; kompatibilitas setup ini dengan WSL/Windows pengguna belum diverifikasi. Browser dan server belum dipasang/dinyalakan oleh setup ini. Sebelum menjalankan tes nanti, siapkan aplikasi dan database uji terisolasi, pastikan server tes yang benar berjalan di `http://127.0.0.1:8000` dalam lingkungan yang dapat dijangkau browser, dan pastikan tidak ada server lain di alamat tersebut. Jangan gunakan tunnel atau server produksi. Port 8000 adalah target tetap; ubah konfigurasi secara sadar bila berbeda.

Dalam shell WSL, setelah dependensi dan browser lokal disiapkan serta server uji siap, jalankan:

```sh
export E2E_TELEMETRY_DISABLED=1
./node_modules/.bin/e2e list
./node_modules/.bin/e2e run
```

Perintah `list` hanya menemukan tes; bukan menjalankan browser. `run` ditunda sampai lingkungan terisolasi siap dan pengguna menyetujuinya. Paket menyebut variabel tersebut menonaktifkan telemetri dan pemeriksaan pembaruan; ini bukan jaminan seluruh dependensi tidak memiliki akses jaringan. `trace` dan video dimatikan; direktori `.e2e/` diabaikan Git karena keluaran lain dapat mengandung data sensitif. Jangan pernah memasukkan kredensial atau data pelanggan dalam tes, laporan atau issue publik.

Instalasi awal pada sandbox dilakukan dengan `npm install --ignore-scripts` dan tanpa menjalankan `npx e2e init`; wizard bawaan dapat membuat konfigurasi AI/MCP dan berkas tambahan. Instalasi ulang normal dapat menjalankan lifecycle script dependensi; tinjau dependensi terlebih dahulu. Jangan gunakan `npm.ps1` di PowerShell Windows; bila memang diperlukan gunakan `npm.cmd`. Pengujian ini tidak menyelesaikan audit keamanan, race pembayaran/admin, migrasi, atau uji QR dan tunnel yang ditunda.
