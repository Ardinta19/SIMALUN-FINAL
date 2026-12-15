# Persiapan Agentic Bug Hunter untuk Berkah Kreatif

Dokumen ini menjelaskan persiapan **opsional** untuk audit keamanan. Aplikasi Laravel tidak memerlukan BugHunter agar dapat berjalan. Panduan dan contoh konfigurasi di repositori ini tidak memasang alat, mengaktifkan MCP, menghubungkan AI, atau menjalankan pemeriksaan secara otomatis.

## 1. Batas dan keselamatan

- Lakukan pengujian hanya pada aset yang dimiliki atau secara eksplisit diizinkan, sesuai ruang lingkup yang disetujui. `target.com` dalam contoh upstream adalah placeholder, bukan target yang boleh otomatis diperiksa.
- `recon` dan `hunt` dapat melakukan pemindaian atau mengirim banyak permintaan. Walaupun diarahkan ke sistem sendiri, tindakan tersebut dapat mengubah data, membuat akun/pesanan/notifikasi, atau membebani layanan. Pengujian aktif memerlukan lingkungan dan database khusus uji, backup, izin, serta persetujuan terpisah sebelum dijalankan. Jangan arahkan ke produksi atau database lama.
- `127.0.0.1` menunjuk komputer tempat alat dijalankan. Sistem lokal di laptop tidak otomatis dapat diakses dari sandbox agen. Jangan mengasumsikan semua komponen recon bekerja offline atau membatasi diri hanya ke alamat lokal.
- Provider AI cloud dapat menerima informasi yang dimasukkan atau dikumpulkan alat dan dapat dikenakan biaya, batas penggunaan, atau kebijakan penyimpanan. Pelajari pengaturannya; gunakan data fiktif dan jangan kirim isi `.env`, kata sandi, API key, APP_KEY, token, data pelanggan, atau dokumen privat. Memilih provider lokal mengurangi pengiriman ke cloud, tetapi komponen lain masih dapat memakai jaringan.
- Temuan otomatis adalah dugaan hingga diverifikasi. Jangan menganggap semua aman hanya karena tidak ada temuan; alat tambahan yang tidak tersedia dapat menyebabkan cakupan berkurang.
- Untuk kondisi pemulihan saat ini, database, storage dan `.env` lama masih akan diperiksa dari backup. Jangan menjalankan migrasi, seeder, impor katalog, `key:generate`, scheduler, `recon`, atau `hunt` terhadap data tersebut hanya untuk menyiapkan alat.

## 2. Periksa kesiapan di Windows

Di PowerShell dari direktori proyek:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tools\bughunter-check.ps1
```

`-ExecutionPolicy Bypass` pada perintah ini hanya berlaku untuk proses PowerShell yang menjalankan skrip pemeriksaan, bukan perubahan kebijakan Windows secara permanen. Skrip hanya memeriksa apakah executable ada di PATH. Ia tidak memeriksa kecocokan versi, menguji provider, atau menjamin seluruh alat dan dependensinya berfungsi. Program lain juga dapat bernama `httpx`; pastikan produk dan versinya sebelum digunakan. `uv` dan `pipx` adalah alternatif; keduanya tidak wajib dipasang bersamaan.

Jika CLI belum terpasang dan pengguna ingin memasangnya di komputer sendiri, salah satu opsi dari dokumentasi upstream adalah:

```powershell
uv tool install agentic-bug-hunter==6.0.2
```

Atau gunakan `pipx install agentic-bug-hunter==6.0.2` bila memilih pipx. Penginstalan dilakukan di lingkungan pengguna, bukan sebagai dependensi PHP atau Node proyek; baca dokumentasi dan kebijakan paket terlebih dahulu. Versi 6.0.2 dipilih sebagai versi yang telah diperiksa CLI-nya di sandbox, bukan jaminan keamanan atau kompatibilitas selamanya. Sumber: https://github.com/Awarexone/Agentic-Bug-Hunter dan https://pypi.org/project/agentic-bug-hunter/6.0.2/ .

Periksa CLI yang dipasang:

```powershell
bughunter --help
bughunter mcp doctor
bughunter mcp tools
```

Perintah `mcp doctor` dan `mcp tools` adalah pemeriksaan lokal, bukan pemindaian target. `bughunter setup` baru digunakan bila pengguna ingin memilih provider. Setup dapat menulis konfigurasi lokal dan beberapa provider memerlukan akun. Jangan menempelkan kredensial dalam chat atau repositori. Ollama memerlukan aplikasi dan model yang dipasang terpisah; cloud memerlukan koneksi dan mungkin akun/biaya. Ketersediaan layanan dan batas gratis dapat berubah.

Dokumentasi upstream juga menyertakan installer shell untuk alat tambahan. **Jangan menjalankan installer itu secara otomatis atau langsung melalui `curl | bash`.** Tinjau sumber, dependensi, tujuan instalasi dan dampaknya dahulu. Beberapa komponen memakai shell/Go atau alat eksternal dan belum diverifikasi pada PowerShell Windows. Pemasangan CLI saja tidak memastikan seluruh fitur recon/hunt tersedia.

## 3. Contoh konfigurasi MCP

`tools/bughunter-mcp-opencode.example.json` adalah **contoh untuk format klien OpenCode**, bukan konfigurasi aktif Arena.ai atau Laravel. Contoh ini default `enabled: false` dan `BBHUNT_MCP_APPROVE: 0`; tidak mengandung kredensial. Untuk klien lain, ikuti format dan dokumentasi klien tersebut. Mengubah contoh di repositori tidak otomatis menghubungkan MCP ke agen apa pun.

Jika pengguna kemudian memilih integrasi, pasang dan verifikasi CLI pada mesin klien, salin hanya bagian konfigurasi yang sesuai ke lokasi konfigurasi pribadi klien, lalu tinjau sebelum mengaktifkan. Pertahankan persetujuan eksplisit dan ruang lingkup; jangan mengandalkan satu variabel konfigurasi sebagai satu-satunya pengaman. Jangan commit file konfigurasi pribadi atau kredensial.

## 4. Catatan ruang lingkup sebelum pengujian aktif

Isi dan setujui secara terpisah, tanpa rahasia:

- Pemilik/pemberi izin dan pihak penguji: belum ditentukan.
- Aset dan alamat lingkungan uji yang diizinkan: belum ditentukan.
- Aset yang dikecualikan: produksi, layanan dan akun pihak lain, serta database lama; tinjau juga integrasi eksternal.
- Database, storage, akun, notifikasi, pembayaran dan email khusus uji: belum dipastikan terisolasi.
- Jenis pengujian dan larangan, batas laju, waktu pelaksanaan dan prosedur berhenti: belum ditentukan.
- Lokasi backup dan rencana pemulihan: belum ditentukan.
- Persetujuan serta penanggung jawab: belum diberikan untuk pemindaian aktif.

Tinjau setiap perintah dan fitur yang hendak dijalankan. Tidak ada alamat target default pada repositori ini. Alat tidak dijalankan hanya dengan membuka proyek atau menjalankan skrip pemeriksaan.

## 5. Hasil dan privasi

Lokasi hasil alat dapat berbeda menurut versi dan cara menjalankannya. `.gitignore` mengecualikan beberapa direktori keluaran umum (`recon`, `findings`, `hunt-memory`, dan `.bughunter`) pada akar proyek sebagai perlindungan tambahan. **Git ignore bukan pengamanan data:** file yang sudah terlanjur dilacak Git tetap dilacak, dan keluaran di lokasi lain mungkin tidak terabaikan. Periksa `git status` sebelum commit dan simpan laporan secara aman.

Jika temuan perlu dibagikan, hilangkan kredensial, data pribadi, token, tautan privat dan data pelanggan. Dokumentasikan lingkungan, langkah yang benar-benar dilakukan, hasil aktual, dampak, bukti yang tersedia dan batasannya. Jangan memasukkan bukti yang dibuat ulang sebagai bukti pengujian lama.
