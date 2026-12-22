# Perbandingan dua SRS Berkah Kreatif, diagram, dan sistem

**Acuan:** dokumen yang diberikan pengguna `SOFTWARE REQUIREMENTS SPECIFICATION (SRS).pdf` (selanjutnya **SRS-1**, 9 halaman) dan `SRS-SIBERKAH.pdf` (**SRS-2**, 35 halaman; sampul menyebut versi **1.1-Draf**, status validasi pemilik belum dikonfirmasi). Rujukan halaman di bawah adalah **nomor halaman PDF**, bukan selalu nomor halaman tercetak. Pemeriksaan kode adalah snapshot commit `c4d29bc`; ini analisis statis dan bukan audit keamanan selesai atau uji penerimaan pemilik. Lampiran pengguna tidak disalin ke repositori ini.

## Koreksi dan kesimpulan

Jawaban sebelumnya menyebut SRS lama sebagai dokumen laundry karena yang diperiksa pada saat itu adalah `docs/srs-simalun-kelompok2.pdf` di repositori. **Kedua SRS yang baru dilampirkan memang membahas Berkah Kreatif**, bukan laundry. Kesimpulan sebelumnya tidak berlaku untuk kedua lampiran tersebut.

Diagram saat ini relevan sebagai **ringkasan implementasi alur sewa yang ditinjau**, tetapi **bukan diagram yang sepenuhnya sesuai SRS-1 atau SRS-2**, bukan representasi semua fitur, dan belum memetakan setiap UC SRS-2. SRS-2 adalah rancangan lebih luas daripada modul sewa saat ini; sistem juga memiliki beberapa fitur tambahan di luar rancangan itu. Lebih banyak langkah atau fitur tidak otomatis berarti lebih aman.

## Peta alur inti

| Aspek | SRS-1 | SRS-2 | Kode & diagram saat ini |
|---|---|---|---|
| Lingkup | Katalog/pemesanan sewa papan akrilik, operasional dan laporan (PDF hlm. 2–6). | Sewa, jual, produk custom, stok siap jual (hlm. 4, 10–12). | Diagram dan controller yang diperiksa berfokus pada **sewa papan**. Jangan menyatakan seluruh buket custom, siap jual dan penjualan sudah terimplementasi. |
| Peran | Pelanggan, owner, staf dan admin administrasi (hlm. 4–5). | Pelanggan, owner, admin CS/keuangan, staf produksi/kurir (hlm. 5, 8–9). | Grup rute yang ditinjau memakai `customer` dan `admin`; owner/staf/kurir belum ditunjukkan sebagai peran aplikasi terpisah dalam diagram dan tidak boleh disamakan dengan hak terpisah SRS. Lihat `routes/web.php` dan `LoginController`. |
| Autentikasi | Login dan pembatasan peran internal (FR-05, hlm. 5). | Nomor HP + OTP pelanggan; login staf terpisah (AUTH-01–03, 08, hlm. 8–9). | Registrasi dan login email/nomor HP **dengan kata sandi**; Google sign-in untuk akun terdaftar dengan aturan penautan. Alur OTP SRS-2 tidak ditemukan pada jalur login yang ditinjau. Diagram menyederhanakan menjadi “Daftar / masuk”. |
| Katalog dan stok | Katalog, pencarian, cek tanggal (FR-01, FR-03, hlm. 5). | Ketersediaan per unit dan tanggal, pencegahan double booking dan uji paralel (KAT-02, PSN-02, hlm. 10–12). | Katalog dan estimasi stok/varian per tanggal ada; checkout memeriksa lagi dalam transaksi dan memakai lock (`RentalAvailability`, `RentalOrderController`). Ini **bukan bukti** constraint unit fisik + tanggal SRS-2 atau keberhasilan uji 50 request paralel. |
| Pembentukan pesanan | Data pemesan, tanggal dan teks (FR-02, hlm. 5). | Utama satu produk/pesanan; multi-produk prioritas Could (PSN-11, hlm. 12). | Keranjang dapat mencakup beberapa produk/unit, checkout mencatat unit-unit; kode menyimpan nilai yang berkaitan dengan produk/harga dalam unit. Diagram merupakan ringkasan per unit. |
| Urutan konfirmasi dan bayar | WhatsApp konfirmasi dan pencatatan pembayaran (FR-04, FR-09, hlm. 5–6); belum mendefinisikan seluruh kondisi teknis. | Pesanan menunggu pembayaran; admin mencocokkan lalu memverifikasi sehingga menjadi dikonfirmasi (hlm. 11, 13, 29). | Alur normal aplikasi: checkout → unit `pending` → admin konfirmasi → ongkos bila diperlukan → pembayaran jika syarat terpenuhi. Status unit `confirmed` **tidak berarti lunas**. Verifikasi bukti dicatat terpisah. `RentalOrderController`, `UnitPaymentState`, `RentalPaymentController`. |
| Penahanan dan tenggat | Meminta pemeriksaan jadwal, tidak menetapkan algoritma pada FR-03. | 60 menit/30 menit periode puncak (PSN-03/BR-02, hlm. 12, 20); lunas H-1 18.00 WIB (BR-04). | Tenggat konfirmasi pesanan dibuat `now()->addHours(24)`; batas normal pembayaran H-1 23.59 WIB (batas eksklusif H 00.00); toleransi sampai H+1 12.00 WIB bersyarat pada unit yang batal karena `payment_timeout`. Perubahan otomatis membutuhkan scheduler berjalan. **Tidak sama dengan SRS-2.** `RentalOrderController`, `RentalPaymentDeadline`, `routes/console.php`. |
| DP dan kode unik | Pencatatan DP, pelunasan, metode dan bukti (FR-09, hlm. 6). | Di bawah Rp250.000 lunas; minimal Rp250.000 boleh DP 50%; kode unik tiga digit (BR-04/05, hlm. 20). | Kebijakan kode: pembayaran pertama minimal **30% dengan lantai Rp10.000, tidak melebihi tagihan per unit**; selanjutnya sampai lunas. Tidak ditemukan alur kode unik tiga digit SRS-2 pada controller pembayaran yang ditinjau. `DepositPolicy`, `RentalPaymentController`. |
| Pembayaran | Admin mencatat/verifikasi (FR-09). | QRIS statis/transfer diperiksa manual; tidak ada gateway aktif, sistem tidak mengirim uang (hlm. 13–14, 30). | Pembayaran manual diverifikasi admin; QRIS statis dan **QR konfirmasi demo lokal bukan uang sungguhan**. Xendit test ada sebagai fitur berpagar/tertunda, bukan pembayaran nyata yang aktif. |
| Desain dan progres | Status produksi dan jadwal (FR-07, FR-10). | Status produksi dan serah/kembali; inspeksi/foto serta sebagian penyesuaian (UC-12/13, OPS-08/09). | Ada pratinjau, respons, progres, penjaga desain dan lunas sebelum serah terima; jangan menyimpulkan inspeksi/foto kondisi, denda, atau jaminan persis SRS-2 tersedia tanpa audit terpisah. Diagram hanya gambaran ringkas. |
| Kas dan laporan | Rekap termasuk desain terpopuler serta ekspor PDF/Excel (FR-11, hlm. 6). | Ringkasan pendapatan; ekspor PDF/Excel dikecualikan pada versi dokumen (hlm. 18, 30). | Buku kas mencatat pemasukan dari pembayaran sewa yang diverifikasi serta pemasukan/pengeluaran manual non-sewa, filter periode dan **ekspor CSV**. Jangan mengklaim ekspor PDF/Excel atau semua isi laporan FR-11 terpenuhi. `RentalCashBookController`. |
| Komunikasi | WhatsApp terisi otomatis dan pengingat jadwal melalui WhatsApp (FR-04/13, hlm. 5–6). | Tautan WhatsApp; tidak ada gateway pengiriman otomatis (hlm. 14–15, 30–31). | Ada tautan WhatsApp dan notifikasi aplikasi; `RentalUpdate::via()` menggunakan database. Jangan mengklaim pesan WhatsApp otomatis terkirim. Diagram diperbarui dengan use case hubungi toko via WhatsApp, yang berarti membuka tautan, bukan mengirim otomatis. |
| Fitur tambahan | Tidak merinci voucher, rating atau desain iteratif. | Menyatakan voucher, loyalti, ulasan di luar lingkup versi itu (hlm. 31). | Ada voucher sewa, pratinjau/revisi desain, rating dan apresiasi. Ini perlu disetujui sebagai perubahan lingkup sebelum SRS direvisi. |

## Keterlacakan ringkas SRS-2 use case → diagram saat ini

Status **ada** berarti ada label yang mewakili tujuan secara ringkas, bukan bukti bahwa seluruh kriteria SRS terpenuhi. **Sebagian** berarti tujuan berkaitan tetapi aktor/alur/aturan berbeda atau digabung. **Belum digambar** tidak otomatis berarti fitur tidak ada dalam kode.

| UC SRS-2 (PDF hlm. 27–28) | Diagram saat ini | Catatan |
|---|---|---|
| UC-01 Lihat katalog | Ada | Pengunjung dan pelanggan. |
| UC-02 Cari berdasarkan tanggal | Ada | Diwakili pemeriksaan ketersediaan; 500 ms dan stok per unit fisik belum dibuktikan. |
| UC-03 Masuk dengan OTP | Tidak sesuai | Diagram masuk umum; kode yang ditinjau memakai kata sandi/Google, bukan OTP. |
| UC-04 Keluar | Ada | Rute logout ada; pelanggan dan admin digambar pada halaman masing-masing. |
| UC-05 Buat pesanan | Ada | Checkout dan simpan unit; urutan bayar berbeda dari SRS. |
| UC-06 Isi pilihan dan ucapan | Sebagian | Tercakup dalam checkout, tidak dirinci sesuai tiga kolom SRS. |
| UC-07 Bayar pesanan | Sebagian | Ada kirim bukti/konfirmasi demo; kode unik dan urutan SRS berbeda. |
| UC-08 Lacak pesanan | Ada | Lihat pesanan dan progres. |
| UC-09 Hubungi via WhatsApp | Ada | Tautan ada; tidak otomatis mengirim pesan. |
| UC-10 Masuk staf | Sebagian | Login ada, tetapi pemisahan peran dan halaman staf SRS tidak digambarkan. |
| UC-11 Verifikasi pembayaran | Ada | Aktor admin; owner sebagai role tersendiri tidak digambarkan. |
| UC-12 Serah terima | Sebagian | Ada progres/serah terima; inspeksi dan foto sesuai SRS perlu verifikasi. |
| UC-13 Pengembalian | Sebagian | Ada pencatatan progres pengembalian; inspeksi dan foto perlu verifikasi. |
| UC-14 Kelola katalog | Ada | Aktor admin di sistem. |
| UC-15 Kelola pengaturan | Sebagian | Ada pengaturan pembayaran; bukan berarti semua nilai bisnis SRS dapat diubah owner. |
| UC-16 Lihat rekap | Sebagian | Buku kas dan CSV ada; rincian dan peran SRS perlu dicocokkan lagi. |
| UC-17 Batalkan pesanan | Sebagian | Aksi pembatalan unit mengikuti aturan sistem, tidak selalu sama dengan SRS. |
| UC-18 Tangani pembayaran tak sesuai | Sebagian | Tolak/koreksi tersedia dengan syarat; bukan bukti semua skenario SRS. |
| UC-19 Catat pelunasan dan tunai | Sebagian | Pelunasan tercatat; alur tunai sesuai SRS belum dibuktikan. |
| UC-20 Refund dan jaminan | Sebagian | Refund dicatat; deposit jaminan sesuai SRS belum dibuktikan. |
| UC-21 Input pesanan manual | Belum digambar | Tidak ditemukan rute input manual setara pada rute sewa yang ditinjau. |
| UC-22 Blokir tanggal dan kapasitas | Belum digambar | Tidak ditemukan alur blokir tanggal/kapasitas produksi setara pada rute sewa yang ditinjau; stok produk/varian tidak sama dengan fitur tersebut. |
| UC-23 Kelola akun staf | Belum digambar | Ada mekanisme operasi akun, tetapi skema role dan alur SRS perlu dikaji secara spesifik. |
| UC-24 Kelola unit sewa | Sebagian | Katalog dan stok varian ada; bukan bukti inventaris setiap unit fisik individual SRS. |
| UC-25 Lihat agenda harian | Sebagian | Jadwal/lembar harian ada; detail jam dan hak peran SRS belum dibuktikan. |
| UC-26 Riwayat pesanan | Ada | Tercakup dalam lihat pesanan dan progres. |
| UC-27 Profil dan hapus akun | Sebagian | Profil dan hapus akun ada; aturan anonimisasi persis SRS belum diverifikasi. Diagram menyebut profil/alamat serta hapus akun sesuai syarat. |
| UC-28 Aktifkan kembali kedaluwarsa | Sebagian | Ada `resume` dengan aturan pembayaran, stok, status dan pelanggan; tidak disimpulkan identik dengan seluruh aturan refund SRS. |

## Keamanan dan pembuktian

Fitur seperti pembatasan peran/kepemilikan, CSRF, validasi, beberapa transaksi dengan lock, pemeriksaan jumlah dan idempotensi checkout memang merupakan upaya perlindungan pada kode yang ditinjau. Tes Windows yang dilaporkan pengguna: **54 lulus / 375 assertion** pada sekumpulan tes audit dan **2 lulus / 21 assertion** untuk seeder riwayat; keduanya tidak membuktikan seluruh jalur, browser, beban atau interleaving MySQL. Audit statis tidak menemukan SQL injection yang terkonfirmasi pada bagian yang diperiksa, tetapi bukan jaminan bebas celah.

Risiko terbuka: demo lama lokal/testing dapat diakses publik melalui tunnel dan pengiriman berulang bisa menggandakan pembayaran parsial; akun demo bersandi bawaan berisiko jika tidak diganti; prototipe bearer link default mati dan belum diuji concurrency/tunnel; token dapat bocor lewat log/riwayat; `TRUSTED_PROXIES=*` bukan konfigurasi keamanan produksi. Bukti dan keterbatasan lainnya ada di `docs/AUDIT-BUGHUNTER-LANJUTAN.md` dan `docs/AUDIT-END-TO-END-PRA-DEMO.md`. NFR seperti waktu respons, 50 permintaan paralel, SUS, semua perangkat dan pemulihan cadangan dalam SRS-2 hlm. 32 **belum boleh dinyatakan lulus** tanpa hasil pengujian relevan.

## Keputusan lanjutan yang perlu persetujuan

1. Tentukan apakah dokumen final menggambarkan **sistem saat ini (as-is)** atau target SRS-2 (**to-be**). Jangan menyajikan diagram as-is sebagai bukti memenuhi seluruh 73 kebutuhan SRS-2.
2. Konfirmasi peran bisnis, urutan konfirmasi/pembayaran, aturan DP dan tenggat dengan pemilik. Jangan mengubah aturan otomatis hanya untuk menyamakan diagram dengan draf.
3. Jika dokumen formal dibutuhkan, buat matriks lengkap 73 kebutuhan + 28 UC dengan bukti kode, hasil uji, status gap dan keputusan perbedaan. Tabel UC di atas adalah penilaian awal, **bukan sertifikasi seluruh kriteria penerimaan**.
4. Diagram kini menyertakan WhatsApp, keluar, desain/progres, tenggat dan pembatalan sebagai ringkasan as-is. Untuk dokumen formal, validasi lagi batas peran dan seluruh cabang terhadap SRS; jangan menafsirkannya sebagai diagram target to-be.
