# Pengujian black-box lanjutan — peta fungsi dan skenario rinci

Dokumen ini **melanjutkan** `docs/PANDUAN-BLACKBOX-PEMULA.md` (BB-01–BB-38); jangan mengulang nomor. Di sini ada BB-39–BB-91 (53 kasus), disusun dari rute, controller, tampilan dan tes yang tersedia pada branch. Hasil yang diharapkan merupakan dugaan berbasis kode, **bukan bukti hasil pengujian browser**. Tidak ada kasus baru yang sudah dinyatakan lulus.

## 1. Logika pengujian dan keselamatan

1. Uji **normal** (data valid), **negatif** (tidak valid/akses ditolak), dan **batas** (misalnya sisa refund, stok, tanggal) sebagai kasus yang bisa dicatat terpisah. Bila form sudah mencegah input, itu dapat memenuhi syarat “dicegah atau ditolak”; jangan mencoba menyiasatinya dengan mengubah kode/database.
2. Ikuti `docs/PANDUAN-BLACKBOX-PEMULA.md` bagian A–C. Gunakan **database, file storage, akun, produk, notifikasi dan data kas khusus uji**, bukan pelanggan atau transaksi nyata. C/D adalah akun sekali pakai; P1/P2 dari dokumen awal, P3–P13 adalah unit/pesanan uji berbeda sesuai prasyarat masing-masing. Label P bukan nomor yang harus diketik.
3. Setiap tindakan menyimpan, menghapus, membatalkan, mengubah pembayaran, menonaktifkan akun, mengunggah atau menjalankan scheduler benar-benar mengubah data. Jangan lakukan sebelum pengelola memastikan isolasi. Tidak ada transfer uang, WhatsApp sungguhan, data penerima asli, atau QRIS asli dalam pengujian ini.
4. P1 dipakai alur utama; jangan memakai P1 untuk kasus yang membatalkan, mengoreksi atau me-refund. Jika suatu prasyarat tidak ada, **Terhalang**; jangan mengubah database langsung demi memaksakan kondisi. Tindakan negatif didahulukan sebelum tindakan yang valid bila diminta.
5. **Lulus** hanya jika seluruh hasil suatu kasus cocok; **Gagal** jika berbeda; **Terhalang** jika prasyarat/fitur belum tersedia; **Belum diuji** jika belum dilakukan. Jika ada bagian yang terhalang, jangan tandai seluruh kasus lulus. Kasus yang berisi beberapa langkah harus dicatat per langkah: Lulus/Gagal/Terhalang/Belum diuji. Status keseluruhan Gagal bila ada kegagalan; jika belum semuanya dikerjakan tanpa kegagalan, Terhalang bila ada halangan, selain itu Belum diuji. Catat tindakan terakhir, kondisi awal, hasil dan bukti aman.
6. Jangan kirim isi `.env`, password, APP_KEY, token, tautan reset/OAuth/apresiasi lengkap, isi log, bukti transfer, email atau nomor. Akun Google/SMTP harus dikendalikan penguji. Cabut kredensial yang sempat terpapar sebelum dipakai lebih lanjut dan tangani APP_KEY dengan mempertimbangkan data terenkripsi.
7. Link contoh `/admin/katalog` berarti alamat dasar aplikasi (contoh `http://127.0.0.1:8000`) diikuti path. `{id}` pada rute berarti aplikasi yang menyediakannya lewat tombol—jangan mengetik `{id}`. Sesi Admin, Pelanggan A/B, dan Tamu harus terpisah agar tidak tertukar.

## 2. Peta cakupan fungsional dan urutan

| Area | Kasus | Halaman utama / batas |
| --- | --- | --- |
| Katalog publik, filter, warna, stok, keranjang | BB-01, 03–04, 23, 47, 54–56, 80–81 | `/`, detail, `/keranjang`; gunakan stok/tanggal uji |
| Pendaftaran, masuk, Google, reset | BB-02, 27–32, 83–85 | `/login`, `/forgot-password`, layanan Google dan email uji |
| Profil, kata sandi, avatar, penonaktifan | BB-39–44 | `/profile/edit`; akun sekali pakai untuk hapus |
| Alamat | BB-33, 45–46 | `/customer/addresses`; hanya alamat fiktif |
| Katalog dan perlengkapan admin | BB-23, 35, 50–59, 79 | `/admin/katalog`, `/admin/universitas`, `/admin/item-tambahan` |
| Checkout, paket, voucher, tambahan, foto referensi | BB-05–06, 20, 22, 55, 57–60, 79, 81 | `/checkout` dan pesanan uji |
| Konfirmasi, desain, perubahan data, ongkos | BB-07–10, 21, 60–64, 82 | detail unit pelanggan/admin |
| Pembayaran, koreksi, refund dan kas | BB-11, 13, 24, 26, 36, 38, 66–71, 75–76 | hanya simulasi, bukan transfer |
| Pembatalan, pengembalian, jadwal, pesan ulang | BB-14, 16–17, 25, 64–65, 72–74, 86–88 | rincian unit/lembar; perlu kondisi yang tepat |
| Penilaian, suka, ringkasan, privasi | BB-15, 47–49, 60, 82, 90 | tautan dan gambar hanya milik akun uji |
| Notifikasi, realtime, akses dan audit | BB-08, 12, 34, 37, 49, 77–78, 82, 90 | pemeriksaan dasar, bukan audit keamanan menyeluruh |
| Scheduler, impor dan tampilan | BB-18, 86–91 | runner/impor hanya di lingkungan terisolasi |

**Penting:** tabel adalah peta kerja, bukan sertifikat semua fungsi. Nomor tepat dan syarat per kasus ada pada judulnya; tindakan non-UI dapat memerlukan pengelola. BB-01–BB-38 ada di dokumen pemula; BB-39–BB-91 ada di sini. Tidak semua kombinasi, upload, race condition, backup, recovery, beban atau deploy tercakup.

## 3. Kasus tambahan satu per satu


### BB-39 — Ubah nama profil pelanggan

**Peran dan laman:** Pelanggan A · /profile/edit → Data pribadi.

**Prasyarat:** Database uji; A masuk; catat nama awal secara privat.

1. Buka /profile/edit dan temukan Data pribadi.
2. Ubah hanya Nama lengkap menjadi nama fiktif lain; jangan mengubah email atau nomor.
3. Pilih Simpan data pribadi. Buka /customer/profile, lalu kembali ke /profile/edit.

**Hasil yang diharapkan:** Nama baru tetap tampil di profil dan form; data akun lain tidak berubah.

**Yang dicatat:** Tuliskan apakah nama baru bertahan; tidak perlu mengirim nama asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-40 — Nomor HP profil sudah dipakai

**Peran dan laman:** Pelanggan B · /profile/edit → Data pribadi.

**Prasyarat:** A dan B berbeda; masing-masing memiliki nomor uji; jangan gunakan nomor orang lain.

1. Masuk sebagai B; buka /profile/edit.
2. Ubah Nomor HP menjadi nomor uji milik A dengan format yang disediakan form; simpan.
3. Periksa pesan dan buka lagi profil B.

**Hasil yang diharapkan:** Perubahan ditolak karena nomor sudah dipakai; nomor B semula tidak berubah.

**Yang dicatat:** Pesan validasi saja; jangan kirim nomor.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-41 — Ubah kata sandi saat masuk

**Peran dan laman:** Pelanggan A · /profile/edit → Ganti kata sandi → /login.

**Prasyarat:** Akun uji dapat diakses; perubahan memengaruhi cara masuk. Simpan kedua kata sandi secara privat.

1. Isi kata sandi saat ini dengan nilai yang salah, isi kata sandi baru dan konfirmasinya, lalu pilih Perbarui kata sandi.
2. Periksa penolakan; kemudian isi kata sandi saat ini dengan benar dan kata sandi baru dengan konfirmasi sama, lalu simpan.
3. Keluar, coba masuk dengan kata sandi lama sekali, lalu dengan kata sandi baru.

**Hasil yang diharapkan:** Kata sandi saat ini yang salah ditolak tanpa perubahan; yang benar memperbarui kata sandi. Kata sandi lama gagal dan kata sandi baru berhasil.

**Yang dicatat:** Laporkan hanya berhasil/gagal tiap langkah; jangan kirim kata sandi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-42 — Foto profil: unggah dan hapus

**Peran dan laman:** Pelanggan A · /profile/edit → Data pribadi.

**Prasyarat:** Akun dan penyimpanan uji; gambar JPG/PNG kecil fiktif ≤2 MB; jangan gunakan foto orang.

1. Pilih gambar pada pengaturan foto, lalu simpan data pribadi.
2. Buka /customer/profile dan periksa gambar.
3. Kembali ke edit, pilih Hapus foto profil dan konfirmasi bila diminta.
4. Buka profil lagi.

**Hasil yang diharapkan:** Foto uji terlihat setelah disimpan; setelah dihapus tampilan kembali ke avatar bawaan. Tidak ada foto akun lain berubah.

**Yang dicatat:** Catat apakah foto muncul dan hilang; jangan kirim foto pribadi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-43 — Nonaktifkan akun pelanggan khusus uji

**Peran dan laman:** Pelanggan C sekali pakai · /profile/edit → Hapus akun.

**Prasyarat:** BAHAYA: hanya database uji, akun C yang boleh dinonaktifkan, kata sandi diketahui, tanpa pesanan aktif; bukan A/B/admin atau akun produksi.

1. Masuk sebagai C, buka Hapus akun dan coba kata sandi salah pada kontrol Nonaktifkan akun.
2. Pastikan ditolak dan masih masuk.
3. Lalu isi kata sandi C yang benar dan konfirmasi penonaktifan.
4. Coba masuk kembali sebagai C.

**Hasil yang diharapkan:** Kata sandi salah tidak menonaktifkan; kata sandi benar menonaktifkan akun dan mengakhiri sesi. C tidak dapat masuk kembali. Data transaksi tidak otomatis dianggap terhapus.

**Yang dicatat:** Catat hasil tanpa membagikan sandi; jangan menonaktifkan ulang akun yang sama.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-44 — Cegah nonaktifkan akun dengan pesanan berjalan

**Peran dan laman:** Pelanggan D sekali pakai · /profile/edit → Hapus akun.

**Prasyarat:** Database uji; D memiliki unit pending/confirmed yang belum returned; sandi D diketahui. Jangan gunakan akun nyata.

1. Masuk sebagai D, buka Hapus akun.
2. Isi sandi D yang benar dan konfirmasi.
3. Periksa pesan dan kembali ke pesanan D.

**Hasil yang diharapkan:** Akun tidak dinonaktifkan; pesan menjelaskan masih ada pesanan berjalan, sesi dan akses pesanan tetap tersedia.

**Yang dicatat:** Catat pesan dan status; jangan batalkan pesanan nyata demi kasus ini.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-45 — Jadikan alamat lain sebagai alamat utama

**Peran dan laman:** Pelanggan A · /customer/addresses.

**Prasyarat:** A memiliki dua alamat fiktif uji; catat yang utama sebelum mulai.

1. Buka daftar alamat A dan lihat penanda Alamat utama.
2. Pada alamat uji yang belum utama, tekan Jadikan utama.
3. Buka kembali daftar dan /customer/profile.

**Hasil yang diharapkan:** Alamat yang dipilih menjadi utama; penanda berpindah dan hanya satu alamat menjadi utama.

**Yang dicatat:** Catat label uji dan penanda, bukan alamat atau nomor.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-46 — Hapus alamat utama uji

**Peran dan laman:** Pelanggan A · /customer/addresses.

**Prasyarat:** BAHAYA: hanya alamat fiktif A, minimal dua alamat uji; jangan gunakan alamat asli.

1. Buka daftar dan catat dua label uji dan alamat mana yang utama.
2. Pada alamat utama uji pilih Hapus alamat dan konfirmasi Ya, hapus alamat.
3. Periksa daftar dan penanda alamat utama.

**Hasil yang diharapkan:** Alamat yang dihapus tidak ada di daftar; jika alamat lain masih ada, salah satunya menjadi utama.

**Yang dicatat:** Catat label saja dan jumlah sebelum/sesudah.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-47 — Suka dan batalkan suka produk

**Peran dan laman:** Pelanggan A · / → kartu atau detail produk aktif.

**Prasyarat:** Produk aktif khusus uji yang belum disukai A; catat hitungan awal; akun A masuk.

1. Buka produk uji dan lihat tombol/ikon suka serta hitungan awal.
2. Tekan kontrol suka sekali dan catat keadaan dan hitungannya.
3. Tekan lagi untuk membatalkan dan periksa keadaan/hitungan.

**Hasil yang diharapkan:** Suka A bertambah satu bila sebelumnya belum suka, lalu kembali ke hitungan semula ketika dibatalkan; tidak perlu reload otomatis.

**Yang dicatat:** Catat angka awal, setelah, dan sesudah pembatalan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-48 — Tautan suka untuk tamu dan privasi

**Peran dan laman:** Pelanggan A · /sewa → detail pesanan uji → Suka publik; jendela tamu · tautan itu.

**Prasyarat:** Pesanan uji milik A; sesi tamu terpisah. Tautan mengandung token: tetap privat dan jangan mengirimnya keluar.

1. Buka detail pesanan uji, tekan Buat tautan suka, dan salin tautannya secara lokal ke jendela tamu.
2. Periksa isi halaman tamu lalu tekan Beri suka; periksa hitungan.
3. Tekan Batalkan suka dan periksa hitungan lagi.
4. Kembali ke A, pilih Nonaktifkan tautan, lalu buka ulang tautan yang sama di tamu.

**Hasil yang diharapkan:** Tamu dapat menyukai tanpa login, lalu membatalkan; halaman tidak menampilkan rincian/identitas pemilik. Setelah dinonaktifkan tautan lama tidak dapat diakses.

**Yang dicatat:** Catat angka dan apakah akses ditolak, tanpa membagikan URL/token.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-49 — Buka ringkasan pesanan dan privasinya

**Peran dan laman:** Pelanggan A/Admin · ringkasan P1; pelanggan B · URL yang sama.

**Prasyarat:** P1 uji milik A; A dan B sesi terpisah. Jangan bagikan alamat URL.

1. Dari detail P1, A memilih **Ringkasan cetak**. Periksa produk, nominal dan status menggunakan data uji.
2. Admin membuka P1 dan memilih **Ringkasan cetak**, lalu memeriksa isinya.
3. Buka alamat ringkasan yang sama di sesi B.

**Hasil yang diharapkan:** A dan admin dapat melihat ringkasan pesanan milik A; B tidak dapat melihat isinya. Jika kontrol tidak tersedia, tandai terhalang.

**Yang dicatat:** Catat akses berhasil/ditolak; jangan kirim ringkasan atau URL.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-50 — Kategori katalog: tambah dan ubah

**Peran dan laman:** Admin · /admin/katalog → Kategori.

**Prasyarat:** Database uji, kategori bernama fiktif unik.

1. Isi Nama kategori uji dan pilih Tambah kategori.
2. Temukan barisnya, buka Ubah kategori, ubah nama uji dan pilih Simpan nama.
3. Buka lagi halaman katalog admin.

**Hasil yang diharapkan:** Kategori muncul dan nama baru bertahan; kategori lainnya tidak berubah.

**Yang dicatat:** Catat nama uji dan pesan tampilan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-51 — Kategori yang masih berisi papan tidak dapat dihapus

**Peran dan laman:** Admin · /admin/katalog → Kategori.

**Prasyarat:** Kategori uji berisi minimal satu produk uji; jangan lakukan pada data asli.

1. Temukan kategori uji dan periksa bahwa masih ada papan.
2. Cari kontrol hapus: bila dinonaktifkan, catat penjelasannya; bila tersedia, coba sesuai konfirmasi.
3. Periksa kembali kategori dan papan uji.

**Hasil yang diharapkan:** Kategori berisi papan tidak terhapus; antarmuka mencegah tindakan atau server menolak dan memberi alasan.

**Yang dicatat:** Catat kontrol atau pesan; jangan memindahkan/menghapus produk asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-52 — Produk katalog: tambah dan ubah

**Peran dan laman:** Admin · /admin/katalog → Tambah papan.

**Prasyarat:** Kategori uji tersedia; database dan file uji; produk baru belum digunakan pesanan.

1. Buka Tambah papan; isi nama fiktif, kategori uji, harga, satuan dan stok yang valid sesuai form.
2. Pilih Simpan papan. Cari papan baru di daftar admin dan di katalog tamu.
3. Ubah satu deskripsi atau harga melalui kontrol edit dan simpan; buka kembali produk.

**Hasil yang diharapkan:** Produk valid muncul di admin dan katalog publik jika aktif; perubahan tersimpan. Tidak mengubah produk lain.

**Yang dicatat:** Catat nama uji, harga awal dan harga baru; tidak gunakan foto asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-53 — Stok tidak bisa dikurangi saat ada reservasi

**Peran dan laman:** Admin · /admin/katalog → ubah papan.

**Prasyarat:** Papan khusus uji memiliki unit pesanan pending/confirmed yang menahan tanggal dan stok awal lebih dari nol.

1. Catat stok papan uji.
2. Coba ubah stok ke angka yang lebih kecil melalui form edit lalu simpan.
3. Periksa pesan dan stok yang tersimpan.

**Hasil yang diharapkan:** Pengurangan ditolak selama ada pesanan yang menahan tanggal; stok lama tidak berubah.

**Yang dicatat:** Catat status pesanan uji, stok awal dan pesan tanpa membatalkan pesanan asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-54 — Varian warna uji: tambah dan nonaktifkan

**Peran dan laman:** Admin · /admin/katalog → papan uji → Tambah warna baru.

**Prasyarat:** Produk khusus uji; stok dan perubahan hanya pada data uji.

1. Buka Tambah warna baru pada papan uji; isi nama warna, warna dan stok valid lalu pilih Tambah warna.
2. Buka katalog sebagai tamu dan periksa pilihan warna.
3. Kembali ke admin, gunakan Nonaktifkan warna pada varian uji; periksa pilihan di katalog lagi.

**Hasil yang diharapkan:** Varian baru yang aktif terlihat dan dapat dipilih; setelah nonaktif tidak tersedia untuk pilihan baru. Produk lain tetap.

**Yang dicatat:** Catat warna uji dan status sebelum/sesudah.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-55 — Paket durasi dan kesesuaian tanggal

**Peran dan laman:** Admin · /admin/katalog → papan uji → Tambah paket baru; pelanggan · /checkout.

**Prasyarat:** Papan uji dan rentang tanggal tersedia; tidak perlu menyelesaikan checkout.

1. Admin membuat paket uji berdurasi dua hari dengan harga uji dan menyimpan.
2. Pelanggan menambahkan papan ke keranjang, membuka checkout, dan memilih paket tersebut.
3. Di lingkungan terisolasi, pilih tanggal tidak sesuai dan kirim checkout untuk memeriksa validasi; pengiriman yang dicegah tidak boleh membuat pesanan. Kemudian gunakan tanggal yang sesuai dan kirim jika siap membuat pesanan uji. Perhatikan bahwa kedua tanggal dihitung inklusif.

**Hasil yang diharapkan:** Paket aktif dapat dipilih; sistem mencegah/menolak rentang yang tidak sesuai. Rentang yang sesuai tidak mendapat galat ketidakcocokan durasi.

**Yang dicatat:** Catat durasi, tanggal uji dan pesan; jangan membuat pesanan jika belum siap.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-56 — Galeri foto produk uji

**Peran dan laman:** Admin · /admin/katalog → papan uji → Tambah foto ke galeri.

**Prasyarat:** Papan dan penyimpanan uji; gambar JPG/PNG fiktif yang valid; tidak memakai foto pelanggan.

1. Unggah satu gambar uji melalui Tambah foto ke galeri.
2. Atur gambar itu sebagai foto utama bila kontrol tersedia dan simpan.
3. Buka detail produk dari katalog tamu dan periksa foto.

**Hasil yang diharapkan:** Foto uji tercatat dan dapat dibuka di galeri; pilihan foto utama terlihat sesuai peraturan tampilan produk.

**Yang dicatat:** Catat apakah foto terlihat; jangan kirim gambar atau informasi pribadi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-57 — Item tambahan: tambah dan masuk tagihan

**Peran dan laman:** Admin · /admin/item-tambahan; pelanggan A · /checkout → P3.

**Prasyarat:** Database uji; papan aktif; buat item tambahan uji dengan harga sederhana. P3 pesanan terpisah dari P1.

1. Admin buat item tambahan uji dengan harga Rp12.000 dan simpan.
2. Pelanggan A menambah satu papan, membuka checkout, memilih dua item itu, lalu melengkapi data uji.
3. Sebelum mengirim periksa pilihan; jika lingkungan benar-benar uji, kirim sekali dan buka P3.
4. Periksa rincian tambahan pada unit P3.

**Hasil yang diharapkan:** P3 menampilkan dua item tambahan dan nilainya Rp24.000; tagihan unit memperhitungkan nilai tambahan sesuai rincian. Tidak ada transfer.

**Yang dicatat:** Catat jumlah, harga per item dan subtotal; jangan kirim nomor pesanan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-58 — Harga item tambahan tidak mengubah pesanan lama

**Peran dan laman:** Admin · /admin/item-tambahan; pelanggan A · detail P3.

**Prasyarat:** BB-57 berhasil membuat P3 dengan dua item seharga Rp12.000; semua data uji.

1. Catat nilai item pada P3.
2. Admin mengubah harga item uji menjadi Rp20.000 dan menyimpan.
3. Buka kembali P3 dan periksa nilai tambahan yang sudah tersimpan. Buat keranjang baru dan periksa harga item pada checkout baru tanpa mengirimnya.

**Hasil yang diharapkan:** Harga pada pesanan lama P3 tetap Rp12.000 per item/Rp24.000 total; harga baru dipakai untuk pilihan baru sesuai aturan.

**Yang dicatat:** Catat angka sebelum/sesudah; jangan ubah item sebenarnya.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-59 — Item tambahan sudah terpakai tidak dapat dihapus

**Peran dan laman:** Admin · /admin/item-tambahan.

**Prasyarat:** BB-57 telah memakai item tambahan uji dalam P3.

1. Cari item uji yang dipakai P3.
2. Lihat kontrol hapus atau penjelasan, lalu coba hapus hanya jika kontrol tersedia.
3. Periksa item dan pesanan uji masih ada.

**Hasil yang diharapkan:** Item yang sudah dipakai tidak bisa dihapus; admin dapat menonaktifkan sebagai alternatif. Riwayat P3 tetap ada.

**Yang dicatat:** Catat apakah kontrol dinonaktifkan atau pesan penolakan ditampilkan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-60 — Foto referensi pesanan hanya untuk pemilik dan admin

**Peran dan laman:** Pelanggan A · /checkout dan P4; Admin/B · detail/URL referensi.

**Prasyarat:** Gambar referensi fiktif tanpa data pribadi; P4 terpisah; sesi A, admin dan B; penyimpanan uji.

1. A menambahkan gambar pada Foto referensi desain saat checkout P4 dan mengirim sekali.
2. Admin membuka gambar pada detail P4; pemilik A juga mencoba dari halaman yang menyediakan kontrol.
3. Salin URL gambar secara privat lalu buka di sesi B.

**Hasil yang diharapkan:** Unggahan valid tersimpan; admin dan pemilik berwenang dapat melihatnya melalui fitur yang tersedia; B tidak dapat melihat gambar. Jika kontrol pemilik tidak ditampilkan, catat bagian itu terhalang.

**Yang dicatat:** Catat akses tiap peran; jangan bagikan gambar atau URL.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-61 — Pemilik mengubah detail unit sebelum pengerjaan

**Peran dan laman:** Pelanggan A · /sewa → detail unit P5.

**Prasyarat:** Unit P5 uji sudah dikonfirmasi, masih menunggu pengerjaan, belum ada pembayaran terverifikasi dan desain belum disetujui.

1. Catat ucapan dan nama penerima uji yang lama.
2. Pada bagian Jadwal, ucapan, dan serah terima ubah ucapan atau nama menjadi data fiktif baru.
3. Pilih Simpan perubahan data unit. Buka kembali unit dan lihat riwayat; admin periksa perubahan.

**Hasil yang diharapkan:** Data baru tersimpan dan tercatat di riwayat; admin dapat melihat pembaruan. Tanggal dan nomor pesanan tidak berubah.

**Yang dicatat:** Catat perubahan uji dan status awal; jangan bagikan data penerima asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-62 — Detail unit tidak dapat diubah setelah pembayaran terverifikasi

**Peran dan laman:** Pelanggan A · /sewa → detail unit P6.

**Prasyarat:** P6 khusus uji memiliki pembayaran bersih terverifikasi lebih dari nol (belum dikembalikan seluruhnya). Jangan paksa permintaan jika form tidak tersedia.

1. Buka detail P6 dan periksa apakah kontrol ubah data disediakan.
2. Jika ditawarkan, coba mengubah ucapan dan menyimpannya; jika tidak ditawarkan, catat kondisi itu.
3. Periksa kembali ucapan dan riwayat.

**Hasil yang diharapkan:** Perubahan data unit tidak berhasil setelah pembayaran terverifikasi; form dicegah atau server menolak. Data lama tetap.

**Yang dicatat:** Catat bentuk penolakan dan status; jangan membuat pembayaran nyata.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-63 — Tolak ongkos dan minta penawaran baru

**Peran dan laman:** Admin dan pelanggan A · detail unit P7 dengan antar/jemput.

**Prasyarat:** P7 uji memerlukan ongkos, belum disetujui/bayar, admin sudah mengirim penawaran.

1. A membuka penawaran ongkos dan mencatat nominal uji.
2. A mencoba menolak tanpa catatan; amati validasi.
3. Isi alasan uji, pilih Tolak dan minta penawaran baru.
4. Admin periksa pemberitahuan/riwayat lalu kirim penawaran baru; A periksa nominal baru.

**Hasil yang diharapkan:** Alasan wajib dicegah/ditolak bila kosong; penolakan tercatat, penawaran lama tidak dianggap disetujui dan pembayaran menunggu ongkos baru disetujui.

**Yang dicatat:** Catat penawaran lama, alasan uji dan penawaran baru.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-64 — Tarik pengajuan perubahan jadwal

**Peran dan laman:** Pelanggan A dan Admin · detail unit P8.

**Prasyarat:** Unit uji aktif memiliki pengajuan jadwal yang masih menunggu dan belum diputuskan.

1. Catat tanggal lama dan tanggal usulan.
2. Sebagai A pilih kontrol untuk menarik pengajuan.
3. Periksa tanggal pada unit dan periksa notifikasi/admin.

**Hasil yang diharapkan:** Pengajuan tertarik; tanggal lama tetap berlaku dan admin mendapat informasi pengajuan ditarik. Jika sudah diputuskan, jangan mengharapkan dapat ditarik.

**Yang dicatat:** Catat tanggal dan status pengajuan, bukan nomor pesanan nyata.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-65 — Pesan ulang unit yang dibatalkan

**Peran dan laman:** Pelanggan A · detail unit P2 yang dibatalkan → checkout.

**Prasyarat:** P2 uji dibatalkan; produk dan warna masih aktif dan tersedia; keranjang A disiapkan.

1. Buka unit P2 dan pilih kontrol pesan ulang jika tersedia.
2. Periksa unit yang ditambahkan dan halaman checkout.
3. Periksa tanggal lama tidak otomatis menjadi tanggal baru; tentukan tanggal yang tersedia jika ingin meneruskan.

**Hasil yang diharapkan:** Produk/warna yang masih tersedia dimasukkan kembali; pengguna diminta memilih tanggal baru. Ini belum membuat pesanan baru sampai checkout dikirim.

**Yang dicatat:** Catat produk dan status tanggal tanpa mengirim pesanan lagi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-66 — Admin menolak bukti pembayaran

**Peran dan laman:** Admin · /admin/sewa → unit P9 → Pembayaran; pelanggan A · unit P9.

**Prasyarat:** Bukti gambar uji menunggu verifikasi pada unit terpisah; belum ada transfer nyata.

1. Admin mencoba Tolak bukti tanpa alasan dan amati validasi.
2. Isi alasan uji, pilih Tolak bukti.
3. Pelanggan membuka detail unit dan memeriksa status serta alasan.

**Hasil yang diharapkan:** Bukti kosong-alasan tidak ditolak hingga alasan diisi; bukti kemudian berstatus ditolak dan alasan terlihat; tidak tercatat sebagai pembayaran terverifikasi.

**Yang dicatat:** Catat status dan alasan fiktif; jangan bagikan bukti.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-67 — Verifikasi bukti berkelompok

**Peran dan laman:** Admin · /admin/sewa → panel verifikasi bukti.

**Prasyarat:** Dua bukti uji berbeda berstatus menunggu dan layak diverifikasi; data/penyimpanan uji. Verifikasi benar-benar menulis kas.

1. Catat masing-masing nominal dan status awal kedua bukti.
2. Centang dua bukti yang layak dalam panel; periksa jumlah terpilih.
3. Pilih Verifikasi pilihan sekali.
4. Buka rincian hasil dan buku kas pada periode yang sesuai.

**Hasil yang diharapkan:** Kedua bukti yang valid berubah menjadi terverifikasi; satu pemasukan terkait per bukti dan ringkasan hasil tampil. Perlakuan bukti yang tidak lagi layak belum teruji pada langkah ini; jangan menganggapnya lulus.

**Yang dicatat:** Catat dua status dan jumlah pemasukan; tidak melakukan transfer.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-68 — Koreksi nominal pembayaran terverifikasi

**Peran dan laman:** Admin · /admin/sewa → rincian unit P10 → Pembayaran.

**Prasyarat:** Pembayaran uji sudah terverifikasi, ada catatan kas terkait; pilih nominal baru positif yang tidak melampaui sisa tagihan dan belum ada refund yang dilanggar.

1. Catat nominal lama, tagihan, dan baris pemasukan kas.
2. Buka Koreksi nominal pembayaran, isi nominal baru yang valid dan alasan uji, lalu pilih Simpan koreksi.
3. Periksa riwayat koreksi pada unit dan nominal pemasukan di buku kas; pelanggan periksa rincian.

**Hasil yang diharapkan:** Nominal dan catatan kas terkait diperbarui; riwayat lama→baru dan alasan tersedia; tidak dibuat pemasukan duplikat.

**Yang dicatat:** Catat angka lama/baru dan jumlah baris kas, tanpa data pribadi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-69 — Tolak koreksi nominal yang tidak berubah atau terlalu besar

**Peran dan laman:** Admin · detail pembayaran terverifikasi uji P11.

**Prasyarat:** P11 uji dan total/sisa diketahui. Jangan gunakan pembayaran nyata.

1. Buka Koreksi nominal pembayaran, isi nominal sama dengan nilai sekarang dan alasan uji; coba simpan.
2. Kemudian coba nominal yang melampaui tagihan sesuai batas form; jika browser mencegah, catat.
3. Periksa lagi nominal dan buku kas.

**Hasil yang diharapkan:** Koreksi yang sama atau melebihi batas ditolak/dicegah; nominal dan baris kas tidak berubah.

**Yang dicatat:** Catat pesan/batas serta angka sebelum/sesudah.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-70 — Catat pengembalian dana sebagian

**Peran dan laman:** Admin · detail pembayaran terverifikasi uji P12 → Catat pengembalian dana; /admin/buku-kas.

**Prasyarat:** Satu-satunya pembayaran terverifikasi unit uji sebesar Rp100.000, belum ada refund; tidak ada uang sungguhan. Simulasikan pengembalian hanya dalam data uji sebelum mencentang konfirmasi. Pengembalian di aplikasi adalah pencatatan manual, bukan transfer.

1. Buka Catat pengembalian dana pada bukti uji; isi Rp40.000 dan alasan fiktif.
2. Centang konfirmasi dan pilih Catat pengembalian sekali.
3. Periksa riwayat unit, jumlah pembayaran bersih, dan buku kas periode saat ini.
4. Periksa rincian yang dilihat pelanggan A.

**Hasil yang diharapkan:** Pengembalian Rp40.000 tercatat satu kali; pembayaran bersih berkurang menjadi Rp60.000 dan satu pengeluaran terkait muncul di buku kas. Tidak membuktikan uang berpindah.

**Yang dicatat:** Catat angka dan jumlah baris saja; jangan kirim bukti pembayaran.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-71 — Tolak pengembalian melebihi sisa

**Peran dan laman:** Admin · detail pembayaran uji P12.

**Prasyarat:** BB-70 berhasil; dari Rp100.000 telah dicatat refund Rp40.000 sehingga sisa refund Rp60.000.

1. Pada pembayaran yang sama coba isi refund Rp60.001 dan alasan uji.
2. Jika browser mencegah input, catat; jika bisa dikirim, amati penolakan.
3. Periksa riwayat dan buku kas.

**Hasil yang diharapkan:** Refund berlebih dicegah/ditolak; jumlah refund tetap Rp40.000 dan tidak muncul pengeluaran baru.

**Yang dicatat:** Catat nominal dan hasil validasi; jangan menyiasati pembatasan browser.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-72 — Admin membatalkan karena kesalahan penjual

**Peran dan laman:** Admin · /admin/sewa → detail unit P13; pelanggan A · unit P13.

**Prasyarat:** P13 khusus uji, belum diserahkan; jangan gunakan P1 yang sedang dipakai.

1. Pada unit P13 buka Batalkan unit.
2. Pilih tanggung jawab penjual, isi alasan fiktif, lalu konfirmasi tindakan jika ditawarkan.
3. Periksa status dan riwayat di admin serta pelanggan.

**Hasil yang diharapkan:** Unit dibatalkan dan alasan/tanggung jawab tercatat; bila ada pembayaran, pengembalian ditindaklanjuti secara manual, bukan transfer otomatis.

**Yang dicatat:** Catat status, tanggung jawab dan arahan tanpa mengirim data pesanan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-73 — Pengembalian beberapa papan

**Peran dan laman:** Admin · /admin/jadwal-sewa → bagian papan belum ditandai kembali.

**Prasyarat:** Minimal dua unit uji yang sudah diserahkan dan memenuhi syarat kembali; database uji.

1. Buka /admin/jadwal-sewa dan cari bagian papan belum ditandai kembali. Lembar cetak pengembalian terpisah dan bukan form untuk mengubah status.
2. Perhatikan bahwa kotak mungkin sudah tercentang; hapus centang pada semua unit lain. Centang hanya dua unit uji yang sudah diserahkan.
3. Periksa ulang pilihan, lalu pilih **Tandai pilihan kembali** satu kali.
4. Periksa hasil serta detail masing-masing unit.

**Hasil yang diharapkan:** Dua unit yang dipilih dan memenuhi syarat ditandai kembali dan perubahan tercatat per unit. Perlakuan unit yang tidak lagi memenuhi syarat belum teruji pada langkah ini; jangan menganggapnya lulus.

**Yang dicatat:** Catat jumlah berhasil/dilewati serta status awal/akhir tanpa data nyata.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-74 — Lembar jadwal harian

**Peran dan laman:** Admin · /admin/jadwal-sewa → lembar harian.

**Prasyarat:** Unit uji terkonfirmasi memiliki tanggal penerimaan yang diketahui; harus ada serah terima pada hari itu agar tautannya muncul.

1. Buka halaman jadwal sewa, tampilkan bulan dengan tanggal penerimaan unit, dan cari kartu tanggal tersebut.
2. Pilih **Lembar serah terima** pada kartu tanggal itu. Tautan hanya muncul jika ada unit serah terima hari itu; lembar ini bukan lembar pengembalian.
3. Bandingkan unit dan tanggal dengan rincian admin.

**Hasil yang diharapkan:** Lembar untuk tanggal yang dipilih terbuka dan menampilkan unit uji yang sesuai; data lain tidak berubah.

**Yang dicatat:** Catat tanggal uji dan kecocokan; tidak perlu mencetak data pribadi.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-75 — Pengaturan pembayaran uji

**Peran dan laman:** Admin · /admin/pengaturan-pembayaran-sewa.

**Prasyarat:** Hanya lingkungan uji dengan storage uji; jangan mengubah QRIS atau nomor usaha produksi. Gunakan gambar bertuliskan QRIS UJI yang bukan kode pembayaran.

1. Buka Pengaturan pembayaran, isi instruksi fiktif dan nomor uji sesuai format yang diminta.
2. Unggah gambar uji dan pilih Simpan pengaturan.
3. Buka kembali halaman lalu buka bagian Pembayaran pada unit uji yang sudah terkonfirmasi, ongkos disetujui jika perlu, dan masih dapat mengirim pembayaran.

**Hasil yang diharapkan:** Instruksi uji tersimpan dan gambar uji tersedia pada halaman pembayaran yang memerlukannya; tidak ada pembayaran atau pesan yang dikirim.

**Yang dicatat:** Catat apakah gambar dan teks tampil; jangan bagikan nomor atau QRIS asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-76 — Validasi pengaturan pembayaran

**Peran dan laman:** Admin · /admin/pengaturan-pembayaran-sewa.

**Prasyarat:** Lingkungan uji; catat pengaturan uji awal; file gambar fiktif.

1. Isi nomor WhatsApp tidak sesuai format dan coba simpan.
2. Jika ada QRIS uji, coba memilih unggah baru sekaligus hapus QRIS, lalu simpan.
3. Periksa pesan dan keadaan sebelumnya.

**Hasil yang diharapkan:** Nomor dengan format salah ditolak; unggah dan hapus secara bersamaan ditolak; pengaturan valid sebelumnya tidak berubah.

**Yang dicatat:** Catat pesan tanpa membagikan nomor atau gambar.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-77 — Audit aktivitas admin

**Peran dan laman:** Admin · /admin/audit.

**Prasyarat:** Sudah ada tindakan uji yang diaudit, misalnya tambah universitas pada BB-35 atau item tambahan pada BB-57.

1. Buka /admin/audit setelah satu tindakan uji.
2. Temukan entri berdasarkan waktu dan jenis tindakan menggunakan filter yang tersedia.
3. Bandingkan dengan tindakan yang baru dilakukan.

**Hasil yang diharapkan:** Jejak tindakan uji tercatat dengan jenis/waktu yang sesuai. Jangan menyimpulkan semua tindakan lain otomatis sudah diaudit.

**Yang dicatat:** Catat hanya jenis tindakan dan waktu, tanpa data atau nilai rahasia.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-78 — Pencarian pesanan admin dan pelanggan

**Peran dan laman:** Admin · /admin/sewa; pelanggan A · /sewa.

**Prasyarat:** Minimal dua pesanan uji yang dapat dibedakan oleh istilah pencarian; jangan gunakan data asli.

1. Sebagai admin cari istilah yang cocok satu pesanan uji dan catat hasilnya.
2. Cari istilah yang tidak ada dan periksa keadaan kosong.
3. Sebagai A cari pesanan milik A dan periksa bahwa pesanan B tidak terlihat.

**Hasil yang diharapkan:** Pencarian mengembalikan hasil sesuai filter, keadaan kosong jelas, dan pelanggan hanya dapat melihat pesanannya sendiri.

**Yang dicatat:** Catat istilah uji dan jumlah hasil tanpa nomor pesanan asli.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-79 — Item tambahan nonaktif tidak dipilih untuk checkout baru

**Peran dan laman:** Admin · /admin/item-tambahan; pelanggan A · /checkout.

**Prasyarat:** Item tambahan uji aktif yang belum dipilih untuk checkout baru; perubahan hanya pada lingkungan uji.

1. Nonaktifkan item uji melalui panel admin.
2. Sebagai A buat keranjang baru dan buka checkout.
3. Cari item uji pada daftar tambahan.

**Hasil yang diharapkan:** Item yang dinonaktifkan tidak ditawarkan untuk checkout baru; pesanan lama yang pernah memakainya tetap menyimpan rincian lama.

**Yang dicatat:** Catat status item dan apakah muncul; periksa P3 bila tersedia.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-80 — Halaman produk di luar ketersediaan

**Peran dan laman:** Tamu · / → detail papan uji.

**Prasyarat:** Produk aktif khusus uji dengan varian berstok nol, dan setidaknya satu varian aktif dengan stok tersedia.

1. Buka produk uji dan temukan warna berstok nol.
2. Amati keterangan dan apakah warna tersebut dapat dipilih.
3. Jika UI mengizinkan pemilihan, coba masukkan warna kosong ke keranjang dan catat validasinya.

**Hasil yang diharapkan:** Warna berstok nol tidak dapat dimasukkan ke keranjang; sistem menandai tidak tersedia atau memberikan alasan. Ketersediaan pada tanggal penuh perlu diuji terpisah saat tanggal dipilih.

**Yang dicatat:** Catat varian uji dan hasil; jika tidak ada kondisi kosong, terhalang.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-81 — Tamu diminta masuk sebelum checkout

**Peran dan laman:** Tamu · / → /keranjang → checkout.

**Prasyarat:** Sesi tamu terpisah; produk uji aktif; keranjang tamu kosong untuk memudahkan.

1. Tambahkan produk uji ke keranjang sebagai tamu.
2. Dari keranjang coba lanjut ke checkout tanpa login.
3. Masuk menggunakan pelanggan A dan periksa keranjang pada sesi browser yang sama.

**Hasil yang diharapkan:** Checkout membutuhkan login pelanggan; setelah masuk keranjang pada browser yang sama tetap tersedia. Tidak membuat pesanan tanpa konfirmasi checkout.

**Yang dicatat:** Catat halaman tujuan dan apakah isi keranjang bertahan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-82 — Autorisasi gambar pratinjau desain

**Peran dan laman:** Admin/A/B · gambar pratinjau desain unit uji.

**Prasyarat:** P1 atau unit uji memiliki pratinjau; B adalah pelanggan lain; URL gambar tetap privat.

1. Sebagai A buka gambar pratinjau unit milik A; sebagai admin buka gambar yang sama.
2. Buka URL gambar secara privat pada sesi B.
3. Periksa hasil tanpa membagikan URL atau gambar.

**Hasil yang diharapkan:** Pemilik dan admin dapat melihat gambar yang ada; B ditolak dan tidak melihat isinya.

**Yang dicatat:** Catat hanya status berhasil/ditolak tiap peran.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-83 — Pengujian kredensial login salah

**Peran dan laman:** Tamu · /login.

**Prasyarat:** Akun uji milik penguji; jangan mengirim percobaan cepat berulang atau melakukan pengujian serangan.

1. Masukkan email/nomor akun uji dan kata sandi yang sengaja salah sekali.
2. Periksa pesan dan status masuk.
3. Masuk dengan kredensial benar setelahnya, menunggu jika sistem meminta.

**Hasil yang diharapkan:** Kredensial salah ditolak dengan pesan; pengguna tetap tamu. Kredensial benar dapat masuk jika tidak terhalang pembatasan.

**Yang dicatat:** Jangan bagikan email, nomor atau kata sandi; laporkan pesan umum.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-84 — Google: akun lokal dinonaktifkan ditolak

**Peran dan laman:** Tamu · /login → Masuk dengan Google.

**Prasyarat:** Akun lokal khusus uji yang tidak aktif, email Google terverifikasi dan dikendalikan penguji, OAuth uji tersedia. Jangan menonaktifkan akun orang lain.

1. Buka halaman masuk, pilih Masuk dengan Google.
2. Pilih akun Google yang sesuai dengan akun lokal uji nonaktif.
3. Periksa pesan dan sesi.

**Hasil yang diharapkan:** Akses ditolak dan pesan akun dinonaktifkan tampil; tidak ada sesi masuk. Jika Google menolak di luar aplikasi, catat terhalang.

**Yang dicatat:** Catat pesan saja, jangan bagikan akun atau callback.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-85 — Login Google: konflik tautan identitas

**Peran dan laman:** Tamu · /login → Masuk dengan Google.

**Prasyarat:** Dua identitas Google uji dan akun lokal uji dengan tautan berbeda, kondisi disiapkan secara sah oleh pengelola. Jangan mengedit database atau identitas orang.

1. Jika prasyarat aman telah disiapkan, coba Google yang emailnya cocok dengan akun tetapi subjeknya berbeda dari yang sudah terhubung.
2. Periksa pesan dan apakah sesi masuk terbentuk.

**Hasil yang diharapkan:** Aplikasi menolak tautan yang berbeda dan meminta metode sebelumnya; tautan lama tidak ditimpa.

**Yang dicatat:** Jika prasyarat tidak dapat disiapkan dengan aman, terhalang; jangan memaksakan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-86 — Lihat daftar tugas penjadwal

**Peran dan laman:** PowerShell lokal · folder proyek.

**Prasyarat:** Tidak perlu menjalankan tugas; pastikan berada di folder proyek.

1. Jalankan php artisan schedule:list.
2. Periksa nama dan jadwal yang terlihat, tanpa menjalankan schedule:run atau schedule:work.

**Hasil yang diharapkan:** Daftar menampilkan expire-confirmations, expire-payments, remind, close-events, dan prune-notifications beserta jadwalnya. Daftar bukan bukti proses otomatis berjalan.

**Yang dicatat:** Catat nama yang muncul; tanpa menyalin konfigurasi rahasia.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-87 — Penjadwal konfirmasi: bukti pelaksanaan terisolasi

**Peran dan laman:** Lingkungan uji terisolasi · jadwal, detail unit, dan pemantauan admin.

**Prasyarat:** BERISIKO: database, file dan notifikasi khusus uji; scheduler berjalan hanya setelah pengelola memastikan isolasi. Siapkan unit pending yang tenggatnya benar-benar terlewati; jangan mengubah jam server.

1. Catat status unit uji dan batas konfirmasinya.
2. Dengan bantuan pengelola, biarkan scheduler yang sudah dikonfigurasi berjalan melewati waktu jadwal dan amati bukti pelaksanaan yang tersedia.
3. Buka kembali unit dan periksa status serta stok tanggal.

**Hasil yang diharapkan:** Unit yang memenuhi kondisi kedaluwarsa diproses sesuai aturan dan tanggal dilepas; bukti waktu pelaksanaan ada. Jika lingkungan atau scheduler belum aman, terhalang.

**Yang dicatat:** Jangan menjalankan scheduler pada data yang belum diisolasi; catat status/waktu, bukan data pelanggan.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-88 — Penjadwal pengingat dan penutupan: bukti terisolasi

**Peran dan laman:** Lingkungan uji terisolasi · notifikasi dan rincian unit.

**Prasyarat:** BERISIKO: database, file, akun dan notifikasi khusus uji; pengelola menyiapkan unit yang memenuhi aturan masing-masing tugas dan runner berjalan.

1. Catat prasyarat dan status unit uji sebelum tugas.
2. Biarkan penjadwal mencapai waktunya dengan bantuan pengelola; cek notifikasi yang sesuai dan rincian unit setelahnya.
3. Catat tugas mana yang benar-benar berjalan dan periksa apakah perubahan sesuai kondisi unit.

**Hasil yang diharapkan:** Pengingat hanya terlihat bila kondisi pengingat terpenuhi; penutupan otomatis hanya terjadi pada unit yang memenuhi ketentuannya. Daftar jadwal atau menunggu sekali saja bukan bukti semua tugas berhasil.

**Yang dicatat:** Catat jenis tugas dan hasil; jika prasyarat tidak tersedia, terhalang.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-89 — Impor katalog: simulasi tanpa menulis

**Peran dan laman:** PowerShell lokal · folder proyek; /admin/katalog.

**Prasyarat:** Database uji dan folder gambar uji terpisah dari produksi; foto JPG/PNG buatan sendiri; harga uji ditetapkan. Baca docs/IMPOR-KATALOG.md sebelum lanjut.

1. Catat jumlah produk uji yang terlihat di /admin/katalog.
2. Dengan bantuan pengelola jalankan perintah impor folder uji dengan --dry-run dan harga uji, sesuai panduan impor; jangan gunakan --replace atau --force.
3. Baca ringkasan dan periksa kembali daftar produk.

**Hasil yang diharapkan:** Simulasi menampilkan rencana atau alasan validasi; tidak menulis produk/foto/varian baru. Impor sungguhan belum diuji.

**Yang dicatat:** Catat ringkasan tanpa data pribadi dan jumlah sebelum/sesudah; jangan bagikan foto.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-90 — Akses foto referensi dan bukti tanpa login

**Peran dan laman:** Jendela tamu · URL privat bukti atau referensi uji.

**Prasyarat:** Pemilik/admin memiliki URL berkas uji yang valid; browser tamu tidak masuk; jangan bagikan URL.

1. Salin URL privat gambar uji dari sesi pemilik ke jendela tamu pada komputer yang sama.
2. Buka URL dan amati apakah gambar terlihat.

**Hasil yang diharapkan:** Tamu diarahkan masuk atau akses ditolak; isi gambar privat tidak ditampilkan.

**Yang dicatat:** Catat hanya hasil akses; jangan bagikan URL atau isi berkas.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

### BB-91 — Tema dan dialog dengan pilihan pengguna

**Peran dan laman:** Tamu/pelanggan/admin · halaman yang menyediakan tema dan dialog.

**Prasyarat:** Halaman uji dengan tombol tema/dialog; keyboard tersedia.

1. Pilih tema yang tersedia dan periksa teks, fokus dan kontras secara visual.
2. Buka dialog yang tersedia; coba tutup dengan tombolnya dan dengan Escape bila didukung.
3. Periksa bahwa tidak ada data tersimpan hanya karena dialog dibuka atau dibatalkan.

**Hasil yang diharapkan:** Kontrol dan teks tetap dapat digunakan; dialog dapat ditutup melalui kontrol yang disediakan, dan tindakan yang dibatalkan tidak tersimpan. Ini bukan audit aksesibilitas lengkap.

**Yang dicatat:** Catat perangkat, halaman, tema dan bagian yang sulit dibaca.

**Hasil aktual:** …

**Status:** Belum diuji / Lulus / Gagal / Terhalang

**Bukti/catatan aman:** …

## 4. Lembar rekap kasus lanjutan

Tulis hasil aktual setelah melaksanakan kasus; jangan tandai lulus saat baru menyiapkan data. Rekap BB-01–BB-38 ada di panduan pemula.

| ID | Hasil aktual / bukti tanpa rahasia | Status |
| --- | --- | --- |
| BB-39 | … | Belum diuji |
| BB-40 | … | Belum diuji |
| BB-41 | … | Belum diuji |
| BB-42 | … | Belum diuji |
| BB-43 | … | Belum diuji |
| BB-44 | … | Belum diuji |
| BB-45 | … | Belum diuji |
| BB-46 | … | Belum diuji |
| BB-47 | … | Belum diuji |
| BB-48 | … | Belum diuji |
| BB-49 | … | Belum diuji |
| BB-50 | … | Belum diuji |
| BB-51 | … | Belum diuji |
| BB-52 | … | Belum diuji |
| BB-53 | … | Belum diuji |
| BB-54 | … | Belum diuji |
| BB-55 | … | Belum diuji |
| BB-56 | … | Belum diuji |
| BB-57 | … | Belum diuji |
| BB-58 | … | Belum diuji |
| BB-59 | … | Belum diuji |
| BB-60 | … | Belum diuji |
| BB-61 | … | Belum diuji |
| BB-62 | … | Belum diuji |
| BB-63 | … | Belum diuji |
| BB-64 | … | Belum diuji |
| BB-65 | … | Belum diuji |
| BB-66 | … | Belum diuji |
| BB-67 | … | Belum diuji |
| BB-68 | … | Belum diuji |
| BB-69 | … | Belum diuji |
| BB-70 | … | Belum diuji |
| BB-71 | … | Belum diuji |
| BB-72 | … | Belum diuji |
| BB-73 | … | Belum diuji |
| BB-74 | … | Belum diuji |
| BB-75 | … | Belum diuji |
| BB-76 | … | Belum diuji |
| BB-77 | … | Belum diuji |
| BB-78 | … | Belum diuji |
| BB-79 | … | Belum diuji |
| BB-80 | … | Belum diuji |
| BB-81 | … | Belum diuji |
| BB-82 | … | Belum diuji |
| BB-83 | … | Belum diuji |
| BB-84 | … | Belum diuji |
| BB-85 | … | Belum diuji |
| BB-86 | … | Belum diuji |
| BB-87 | … | Belum diuji |
| BB-88 | … | Belum diuji |
| BB-89 | … | Belum diuji |
| BB-90 | … | Belum diuji |
| BB-91 | … | Belum diuji |

Total lanjutan: Lulus … / 53 · Gagal … · Terhalang … · Belum diuji …
Tanggal/jam dan browser: …
Commit yang diuji: …
Lingkungan database dan storage: khusus uji / belum dipastikan

## 5. Batas hasil dan tindak lanjut

Penguji telah melaporkan login Google bisa dan email reset diterima, tetapi seluruh langkah Google/reset dan kasus lain tidak otomatis lulus. Semua hasil baru harus diamati di lingkungan sebenarnya. Tes otomatis dengan mock, pemeriksaan kode, dan `schedule:list` bukan bukti OAuth, SMTP, scheduler, browser, atau layanan produksi berjalan.

Pengujian mendalam otorisasi setiap endpoint, konflik versi/serentak, seluruh operasi hapus, masa kedaluwarsa setiap alur, aksesibilitas formal, pengiriman email produksi, performa, keamanan, backup–restore dan uji deployment perlu rencana dan kondisi terisolasi lebih lanjut. Hentikan jika menemukan celah yang berdampak data atau uang, catat langkah terakhir, dan minta bantuan.
