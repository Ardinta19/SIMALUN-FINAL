# Handover lengkap — kelanjutan SIMALUN / Berkah Kreatif

Dokumen ini dibuat atas permintaan pengguna agar pekerjaan dapat dilanjutkan di akun/chat baru. Ini adalah **snapshot**, bukan bukti bahwa semua pekerjaan selesai atau sistem siap produksi. Selalu periksa kode, Git, kondisi lingkungan, instruksi terbaru pengguna, dan hasil tes aktual sebelum bertindak. Dokumen lain di repo dapat berisi uraian historis yang sudah tidak sepenuhnya mutakhir; bila ada perbedaan, cek implementasi dan tanggal/commit pengujian, bukan hanya judul atau kalimat pembuka.

## 1. Mandat pengguna dan aturan kerja

- Selesaikan seluruh pekerjaan/fitur yang sebelumnya direncanakan tetapi belum selesai, termasuk integrasi dan aktivasi Xendit pada alur pembayaran utama melalui **semua tujuh tahap**. Pengguna meminta bekerja mandiri, cermat dan menyeluruh; jangan diam-diam menambah/mengurangi cakupan atau menganggap demo/feature freeze sebagai pengganti penyelesaian.
- Tenggat yang disebut pengguna: **18.00 WIB**. Perlakukan sebagai kendala penting, tetapi periksa tanggal/jam dan kondisi aktual; jangan mengklaim tenggat sudah terpenuhi atau sistem aman tanpa bukti.
- Pengguna membalik instruksi lama yang meminta Xendit tidak aktif: **Xendit harus aktif sebagai fitur pembayaran utama**. Rencana dimulai dengan **test mode**. Ini bukan izin untuk menyebut test sebagai live atau menyalakan integrasi yang belum aman. Tujuannya menyelesaikan pekerjaan yang diperlukan agar dapat diaktifkan dengan benar, bukan membiarkannya dimatikan selamanya.
- Pengguna menginginkan pekerjaan dilakukan satu putaran secara mandiri, tanpa update progres/pertanyaan konfirmasi yang tidak perlu. Hubungi hanya ketika partisipasi pengguna benar-benar diperlukan untuk terminal, API, akun atau setup proyek; berikan instruksi konkret. Permintaan handover ini sendiri memang diminta pengguna.
- Jaga data asli, database, storage, konfigurasi, dan seluruh backup. **Jangan sentuh atau stage** perubahan yang sudah ada di `public/vendor/leaflet/LICENSE` dan `public/vendor/leaflet/leaflet.css`; kedua berkas itu milik kondisi kerja pengguna. Jangan hapus/overwrite untuk membuat Git bersih.
- Kebijakan voucher yang dipilih pengguna: pertahankan **total diskon yang dihitung saat redistribusi**, alihkan ke unit lain yang masih punya ruang; jika total tidak muat, tahan untuk admin. Ini **bukan** aturan membekukan total diskon pesanan sebelumnya ketika basis yang eligible berubah.
- Pengguna menunda pembuatan fixture konkurensi MariaDB yang menetap demi melanjutkan pengembangan utama. Jangan mengartikan ini sebagai bukti konkurensi atau izin menghapus/mengulang skema tes yang sudah ada. Jangan minta pekerjaan yang sama berulang tanpa alasan.
- Jangan minta password GitHub, token, secret key, callback token, OTP, isi `.env`, bukti pembayaran pribadi, atau rahasia dalam chat/Git/log/screenshot. Konfigurasikan rahasia hanya lewat sarana aman di lingkungan yang sesuai dan dengan izin/tindakan pengguna bila memang dibutuhkan.

## 2. Lokasi, Git dan hal yang harus dilakukan pertama kali

- Repo kerja saat handover: `/home/user/SIMALUN-FINAL`, proyek Laravel `Ardinta19/SIMALUN-FINAL`.
- Branch sesi saat handover: `arena/abd2ecb2-simalun-final`; base yang dicantumkan Arena `1af1a68f7a0fc6877bed16c29f5a231ccdca80b9`. Pada saat dicek, commit base itu memang ancestor dari HEAD.
- Commit kode terkini sebelum dokumen handover ini: `4ecf490` (`Clarify gated Xendit demo status`), setelah `0dde2e6` (`Add gated Xendit test-flow foundation`). Keduanya sudah dipush ke branch tersebut. Dokumen ini sendiri mungkin berada pada commit sesudahnya: periksa `git log` dan remote.
- **Sebelum mulai:** baca instruksi Arena yang berlaku di chat baru, lalu jalankan `git branch --show-current`, `git status --short`, `git log -n 8 --oneline --decorate`, dan cek remote. Kerjakan pada branch yang **ditetapkan untuk sesi baru**; jangan paksa berpindah, membuat, mengganti nama, atau push ke branch lama jika instruksi sesi baru melarangnya. Jika kode/commit ini tidak ada di checkout baru, jelaskan kebutuhan mengambilnya sesuai mekanisme Arena/Git yang diizinkan; jangan overwrite perubahan pengguna.
- Saat dokumen disusun, `git status --short` menunjukkan hanya dua file Leaflet di atas sebagai perubahan **unstaged**. Keduanya tidak masuk commit `0dde2e6`/`4ecf490`. Perubahan unstaged tidak ikut push dan bisa tidak ada pada clone/akun baru: **jangan menganggap isi perubahannya telah dibackup di Git**, jangan mencoba merekonstruksinya dari tebakan, dan jangan menghapus salinan lama. Workspace/sandbox sementara juga tidak dijamin pindah akun.
- Jangan hapus/rename repo atau `.git`; jangan gunakan reset/clean/checkout yang membuang pekerjaan pengguna. Untuk `git diff --check` di checkout lama, kecualikan dua file Leaflet karena whitespace bawaan perubahan pengguna; saat stage, pastikan `git diff --cached --name-only -- public/vendor/leaflet/LICENSE public/vendor/leaflet/leaflet.css` kosong.

## 3. Status paling penting: Xendit **belum aktif dan belum siap**

Kode prototipe khusus test kini menghubungkan route pelanggan, reservasi lokal, dispatch HTTP, endpoint webhook, inbox terenkripsi, korelasi, worker review/pembukuan, catatan pembayaran/kas test dan halaman review admin. Semua gerbang tetap **tertutup secara default**; tidak ada aktivasi operasional. `config/xendit.php` secara sengaja mengembalikan `false`/`null`, tanpa mapping environment untuk menyalakan fitur. `XenditTestFeature::enabled()` memerlukan tujuh boolean internal `true` dan tiga credential string tidak kosong, tetapi **tidak membuktikan key itu benar-benar test mode**, scheduler hidup, atau sistem aman.

**Peringatan sangat penting:** pembukuan test menulis ke tabel `rental_payments` dan `finance_entries` biasa. Jangan mengaktifkannya dengan database operasional, meskipun menggunakan key test. Jangan pakai live key, meminta orang membayar, atau mengarahkan webhook publik hanya karena fake tests lulus. Perlukan sistem dan data test yang terpisah dan kontrol aktivasi yang layak, di samping penutupan risiko teknis di bawah.

Belum ada panggilan nyata ke Xendit oleh agen/sandbox ini, belum ada pembuktian kontrak seluruh payload/kanal/status provider, belum ada endpoint HTTPS publik yang diuji, belum ada tes bisnis paralel MariaDB, dan belum ada bukti alur production-ready. Redirect, return URL browser, sesi `open`, atau event tunggal **bukan** bukti uang diterima. Refund yang ada adalah **pencatatan manual**, bukan bukti Xendit mentransfer dana kembali. Pembayaran manual tetap ada.

## 4. Pekerjaan paling baru dan apa yang menunggu respons pengguna

Pesan terakhir sebelum permintaan handover meminta pengguna menjalankan tiga kelas test **native PHP Windows** dalam clone sementara terpisah. Hasilnya kemudian diterima dari output terminal sesi sebelumnya: pada clone branch `arena/abd2ecb2-simalun-final` dengan PHP 8.5.11/PHPUnit 11.5.55 dan SQLite `:memory:` terisolasi, `XenditSessionReservationTest` lulus **9 tes/72 assertion**, `XenditReceiptReviewTest` lulus **21 tes/109 assertion**, dan `XenditReceiptBookingTest` lulus **14 tes/65 assertion**. Ini bukti native untuk snapshot branch lama tersebut. Perubahan recovery/aktivasi sesudahnya pada commit `a4c96dc` (branch `arena/79eb763f-simalun-final`) kemudian juga dijalankan native oleh pengguna dan **semua lulus**: `XenditTestFeatureTest` **3/17**, `XenditSessionReservationTest` **9/72**, `XenditReceiptReviewTest` **26/136** (termasuk 5 test recovery baru), `XenditReceiptBookingTest` **14/65**, `ScheduleHeartbeatTest` **9/89**, `XenditWebhookInboxTest` **12/73**, `XenditWebhookEndpointTest` **6/37**. Run `a4c96dc` itu dilakukan dari clone utama pengguna setelah `git pull --ff-only origin arena/79eb763f-simalun-final`; guard SQLite `:memory:` pada kelas-kelas tersebut tetap menegakkan isolasi database. Tetap bukan bukti provider, MariaDB, HTTPS publik, atau kesiapan live. Perintah §12 dan batasannya ada di bagian 12. Pengguna belum diminta memberikan credential Xendit.

Urutan kerja yang direkomendasikan sesudah itu (sesuaikan dengan hasil dan instruksi terbaru):

1. Audit perubahan terbaru yang sudah di-push, jalankan tes native terisolasi dan route-cache/kompatibilitas PHP asli; selesaikan kegagalan tanpa memindahkan data nyata. Jangan menganggap pengujian PHP-WASM yang diadaptasi setara tes native.
2. Lengkapi audit semua penulis dan protokol transaksi/lock; rancang dan buktikan interleaving bisnis dengan MariaDB dua koneksi/proses di lingkungan terisolasi yang aman, tanpa mengulang setup skema yang sudah dibuat. Perhatikan prioritas pengguna yang menunda fixture menetap; bila untuk maju harus ada aksi pengguna, berikan instruksi spesifik yang nondestruktif.
3. Bangun alur rekonsiliasi/recovery yang benar untuk POST ambigu/crash, webhook hilang/terlambat/berkonflik, pembayaran setelah batal atau tenggat, kelebihan bayar, kegagalan pembukuan dan refund. Dana yang benar-benar masuk harus dapat ditangani tanpa diam-diam hilang atau dialokasikan dua kali. Butuh identitas provider dan aturan penanganan yang diverifikasi.
4. Tinjau event dedup/locking, biaya, settlement, retensi dan privasi, alert/antrean admin, pembatasan body, retry, scheduler/worker health dan prosedur operator. Admin review saat ini hanya read-only, maksimum 50 item tertua per jenis; **bukan** solusi rekonsiliasi/monitoring lengkap.
5. Siapkan aktivasi **test mode yang nyata** hanya setelah lingkungan aplikasi, database **dan storage** terpisah, secret dikelola dengan aman, domain HTTPS dapat diakses provider, callback dan scheduler siap. Dapat meminta pemilik melakukan konfigurasi dashboard/akun saat benar-benar perlu; jangan pernah minta kunci/token dikirim ke chat. Validasi akun/environment berdasarkan cara resmi dan bukti nyata, bukan nama variabel atau `APP_ENV=local`.
6. Jalankan tes provider nyata di lingkungan test: sesi, redirect, webhook, dedup/order, kanal, jumlah, pembukuan, exception, biaya dan hasil dashboard; sanitasi semua bukti. Selaraskan perilaku implementasi dengan kontrak Xendit aktual. Bedakan test provider nyata dari fake HTTP dan dari live.
7. Tuntaskan sisa tujuh tahap/fitur proyek dan regresi; lakukan review keamanan, backup/pemulihan, kesiapan operasi dan keputusan aktivasi live yang sesuai. Komunikasikan status dan kendala sebenarnya; jangan klaim pembayaran live atau memindahkan dana sungguhan tanpa dasar yang cukup.

## 5. Tujuh tahap yang direncanakan

Rincian lengkap ada di `docs/RENCANA-XENDIT-TEST.md` bagian **Tahapan sebelum diaktifkan**. Ringkasan, bukan pengurangan cakupan:

1. Lingkungan terisolasi (aplikasi, DB, storage), backup/pemulihan, key test dan secret aman.
2. Model upaya, identitas, nominal, status, sesi, idempotensi dan recovery POST ambigu.
3. Proteksi pemilik, unit, DP, kapasitas, pembayaran manual, perubahan tagihan, pembatalan dan lock — tanpa HTTP di dalam transaksi row lock.
4. Endpoint webhook autentik, penyimpanan durable sebelum 2xx, validasi akun/environment/identitas/nominal, idempotensi, urutan dan rekonsiliasi.
5. Integrasi kas, notifikasi, UI pelanggan/admin, tenggat, pembatalan, refund, biaya dan settlement; jangan menyamakan catatan refund manual dengan pengiriman dana.
6. Test otomatis dan regresi, konkurensi MySQL/MariaDB nyata serta test mode Xendit nyata di lingkungan terisolasi.
7. Review keamanan/operasional, HTTPS, secret, monitoring, backup/pemulihan, rekonsiliasi dan keputusan live terpisah yang aman.

Sebagian komponen pada tahap 2–6 sudah ada sebagai prototipe yang ditutup; **jangan tandai satu tahap selesai menyeluruh hanya karena kode atau tes palsunya ada**.

## 6. Peta kode Xendit dan hal yang perlu diaudit

- `app/Support/XenditSessionPayload.php`, `XenditSessionClient.php`, `XenditWebhookToken.php`, `XenditEvidenceMatcher.php`: payload/token, POST satu kali, GET inspeksi dan pencocokan konservatif. Host checkout dibatasi; URL terenkripsi dan divalidasi ulang. Tidak ada bukti bahwa seluruh field/host cocok untuk akun nyata. `inspect()` bukan bukti dana dan tidak menyelesaikan POST ambigu tanpa ID.
- `app/Services/XenditSessionReservation.php`, `XenditSessionDispatch.php`: reservasi/dispatch test tertutup. Lock user → order → unit, identitas divalidasi ulang. Claim `reserved` → `submitting` dicommit sebelum POST; hasil ambigu ditahan tanpa POST ulang. Owner dicek ulang. Perlu pembuktian lock bersama semua jalur dan recovery sesudah claim/POST/crash.
- `app/Http/Controllers/XenditCheckoutController.php`, routes dalam `routes/web.php`, tampilan `resources/views/rental/unit.blade.php`: jalur pelanggan test, validasi kepemilikan dan link, tidak menganggap redirect bukti bayar. Audit input/otorisasi/race/ketergantungan tabel sebelum digunakan. Riwayat sesi konservatif dapat mencegah sesi baru; mekanisme pelepasan aman belum ada.
- `app/Http/Controllers/XenditWebhookController.php`, `routes/api.php`, `bootstrap/app.php`, `XenditWebhookInbox.php`, model `RentalXenditWebhookEvent`: `/api/webhooks/xendit`, default tertutup; callback token dan inbox exact-body terenkripsi. Payload autentik yang tidak dikenal, salah akun, malformed atau invalid UTF-8 disimpan sebagai `__unclassified__` tanpa indeks korelasi; body >64 KiB ditolak dan perlu recovery/alert. Header/token tidak disimpan. Exact-body dedup bukan idempotensi payment/capture.
- `XenditEventPairing.php`, `XenditEventSweep.php`, `SweepXenditReview.php`, `XenditReceiptReview.php`, model receipt/capture: kandidat review, pembatasan batch dan cursor berputar. Dua delivery berbeda pada **kedua sisi** yang terlihat sebelum pencocokan ditahan; tetapi event bertentangan dapat tiba setelah pasangan dipilih/dibukukan dan query tersebut sendiri tidak membuktikan keselamatan race. Harus dirancang lebih kuat dan diuji nyata. Unik database terkait payment/capture tidak membuktikan scope ID provider atau penyelesaian semua event.
- `XenditReceiptBooking.php`, `XenditBookingSweep.php`, `SweepXenditBookings.php`, `RentalXenditBooking.php`: worker dan pembukuan test tertutup; idempotensi serial dan hubungan payment/kas diuji secara sintetis. Catatan test masuk tabel bisnis biasa. Audit seluruh exception, event terlambat, penguncian dan konsistensi; jangan menyatakan pembuktian provider/MariaDB selesai.
- `XenditReservationProtection.php`: menghitung alokasi dan paparan konservatif; booked attempt hanya berhenti dihitung ganda setelah memeriksa tautan receipt/payment/finance. Histori tetap menahan beberapa operasi. `XenditReservationExposure::protectedTotal()` menahan semua state yang dikenal termasuk `closed`; label lokal bukan bukti pelepasan provider.
- `XenditReservationDrafts.php`, `XenditReservationCapacity.php`, `XenditReservationExposure.php`, `ManualAllocationDraft.php`, `DraftDatabaseInteger.php`: simulasi dan fondasi perhitungan; draft dibatasi SQLite `:memory:` untuk tes, bukan provider nyata.
- `app/Http/Controllers/XenditReviewController.php`, `resources/views/rental/xendit-{review,event}.blade.php`: halaman admin test terbatas/read-only, role-protected, tidak menyimpan token, body di-escape dan respons no-store; dapat memuat data pribadi. Tidak ada pemecahan kasus atau alert lengkap.
- `RentalPaymentController.php`, `RentalPayment.php`, `resources/views/rental/{admin-detail,unit}.blade.php`: bukti download dan koreksi manual untuk pembayaran asal sistem diblokir/dibedakan; refund manual diuji. Audit seluruh konsumsi `proof_path`, asal pembayaran, laporan dan aksi admin.
- `RentalOrderController.php`, `RentalProgressController.php`, `RentalVouchers.php`, `ExpireRentalPayments.php`: baru ada proteksi pada **sebagian** jalur. Audit juga `RentalAutoClose`, pembatalan/lanjut, jadwal/stok, penutupan akun, observers/jobs, admin actions dan penulis DB lain; jangan menganggap satu service mengunci semua penulis.
- `XenditTableMissing.php`, `PurgeRentalOrders.php`: klasifikasi tabel yang hilang serta penolakan purge bila ada histori attempt/inbox/receipt/capture/booking; bukan jaminan aman terhadap penulis paralel atau DDL.
- `routes/console.php`: worker review dan booking terjadwal hanya dengan flag internal; scheduler berjalan tidak otomatis dibuktikan oleh definisi schedule.

## 7. Migrasi, database, storage dan backup — jangan merusak

- Migrasi baru: `2026_12_05_000001_create_rental_xendit_webhook_events_table.php`, `2026_12_06_000001_create_rental_xendit_receipts_tables.php`, `2026_12_07_000001_create_rental_xendit_pairing_cursor_table.php`, `2026_12_08_000001_create_rental_xendit_bookings_table.php`, `2026_12_09_000001_add_rental_xendit_booking_cursor.php`. **Belum dijalankan di MariaDB pengguna** pada sesi ini. Migrasi attempt `2026_12_04_000001_create_rental_xendit_attempts_table.php` sudah ada pada skema MariaDB test yang disebut di bawah; cek konten/riwayat aktual.
- Cursor dibuat semula dengan ID 1; migrasi maju 12-09 menambah ID 2 bila belum ada, tanpa reset posisi yang sudah ada. `down()` sengaja tidak menghapus posisi. Tes SQLite memeriksa fresh, update, down dan row yang hilang. Jangan edit/ulang migrasi lama untuk memperbaiki instalasi yang sudah pernah menjalankannya.
- `php artisan migrate` memakai database yang sedang terhubung; jangan jalankan sembarangan. Sebelum perubahan skema: verifikasi target dan hak akses, hentikan penulis, miliki backup yang dapat dipulihkan, rencana DDL parsial/rollback; guard migrasi bukan proteksi dari race, `migrate:fresh`, DROP manual atau salah database.
- Windows clone pengguna: `D:\Berkah kreatif\berkah-preview`. PHP native: `D:\Aplication\php-8.5.11-nts-Win32-vs17-x64\php.exe`. MariaDB XAMPP `D:\Aplication\Xampp`, port 3306. Ada MariaDB pemulihan terpisah pada 3307. Jangan menganggap sistem sandbox baru dapat langsung mengakses Windows ini.
- `berkah_uji_konkurensi` adalah skema MariaDB test **yang sudah dimigrasi**, bukan kosong. User menjalankan `tools/prepare-mariadb-concurrency-test.php --prepare-empty-test-schema` tepat sekali. Metadata saat itu: 53 migrasi berbeda batch 1, migrasi attempt satu, delapan tabel diperiksa InnoDB; indeks attempt dan MariaDB 10.11.19 dicatat di dokumen terkait. Jangan jalankan ulang persiapan kosong, rollback, `migrate:fresh`, hapus atau reset skema ini. Migrasi Xendit yang lebih baru di atas belum dijalankan di sana.
- `berkah_katalog_baru` pada 3306 berisi katalog dan bukan skema tes; `berkah_preview_dev` pernah rusak akibat menyalin datadir fisik MariaDB, jangan ulang atau menganggapnya sehat. Pemulihan menggunakan instance terpisah pada 3307. Impor katalog yang dilaporkan: 14 produk, 7 kategori, 46 varian, 52 foto dan tidak ada file foto hilang; rendering serta CSV harga/stok belum diverifikasi menyeluruh.
- Pertahankan backup `D:\Berkah_Backup_Storage_Sebelum_Katalog`, `storage\app\public-sebelum-katalog`, `D:\Berkah_PublicStorage_Kosong_Sebelum_Katalog`, dan backup `.env` lama `$env:USERPROFILE\berkah-env-sebelum-database-baru`. Jangan menampilkan atau menyalin isi `.env` ke chat. Jangan mengganti `APP_KEY` lama sembarangan karena URL/event terenkripsi memerlukannya.
- Alat terkait: `tools/check-mariadb-row-lock.php`, `tests/Support/MariaDbIsolationGuard.php`, `tools/prepare-mariadb-concurrency-test.php`, `tests/Feature/MariaDbVoucherAllocationTest.php`, `docs/RENCANA-UJI-KONKURENSI-MARIADB.md`. Inventaris objek/trigger bergantung privilege; advisory lock tidak menghentikan penulis lain. Guard bukan perlindungan semua tes.

## 8. Bukti pengujian — bedakan yang benar-benar terbukti

### Windows/native yang pernah dilaporkan pengguna

- Sebelum pekerjaan besar terbaru, pengguna memverifikasi 1.091 tes/8.541 assertion dan 91 black-box; setelah perbaikan pada commit `1dfdc46`, suite penuh **1.188 tes/9.107 assertion** lulus di Windows. Ini hasil commit lama, bukan suite pada `0dde2e6`/`4ecf490`.
- Payload/test klien pada salah satu tahap: Windows **8/49**; SQLite/storage guards **21/219**; voucher unit **8/15** dan feature **4/33**. Catatan rinci commit lama ada pada riwayat Git dan dokumen.
- MariaDB guard Windows **42 tes/42 assertion** dan probe dua koneksi tanpa write berhasil: lock pada satu baris `migrations` menghalangi koneksi kedua, lalu berhasil setelah dilepas. Ini hanya primitif row lock, bukan alur bisnis paralel.
- `MariaDbVoucherAllocationTest` Windows **3 tes/27 assertion**, satu koneksi/rollback, bukan uji konkurensi. AUTO_INCREMENT dapat maju meski rollback; fixture menetap dan interleaving dua proses belum dibuktikan.
- **Hasil §12 yang diterima belakangan** (native PHP 8.5.11, PHPUnit 11.5.55, clone sementara branch `arena/abd2ecb2-simalun-final`, SQLite `:memory:`, storage terisolasi): `XenditSessionReservationTest` **9 tes/72 assertion OK**, `XenditReceiptReviewTest` **21 tes/109 assertion OK**, `XenditReceiptBookingTest` **14 tes/65 assertion OK**. Cakupan ini berhenti pada snapshot branch lama.
- **Run branch lanjutan `a4c96dc` yang diterima sesudahnya** (native PHP 8.5.11/PHPUnit 11.5.55, dari clone utama pengguna usai pull fast-forward ke `a4c96dc`, guard SQLite `:memory:` aktif pada kelas berdatabase): `XenditTestFeatureTest` **3 tes/17 assertion OK**, `XenditSessionReservationTest` **9/72 OK**, `XenditReceiptReviewTest` **26 tes/136 assertion OK** (21 lama + 5 test recovery/adopsi/kedaluwarsa baru), `XenditReceiptBookingTest` **14/65 OK**, `ScheduleHeartbeatTest` **9 tes/89 assertion OK** (termasuk heartbeat sweep kondisional), `XenditWebhookInboxTest` **12/73 OK**, `XenditWebhookEndpointTest` **6/37 OK**. Ini mengesahkan perubahan recovery POST ambigu, event kedaluwarsa, heartbeat sweep, dan gerbang secret-key test pada `a4c96dc` untuk jalur sintetis/SQLite; bukan bukti provider nyata, konkurensi MariaDB, atau aktivasi.
- **Suite penuh native pada `a4c96dc`** (clone temp terisolasi, PHP 8.5.11): **1.583 tes, 11.178 assertion, 9 failures, 3 skipped**. Kedelapan kegagalan pertama adalah permukaan UI/meta-test warisan prototipe Xendit yang belum diselaraskan (style sebaris di view event, placeholder/`aria-invalid` kolom nominal uji, kata Inggris “dashboard”, huruf judul, jumlah tugas terjadwal, dan dua assertion sumber yang mengacu nama variabel/potongan lama); kegagalan kesembilan (`PublicMediaTest`) adalah artefak setup karena `storage-uji/app/public` belum dibuat pada clone temp, bukan bug produk. Perbaikannya mengikuti konvensi yang ada (kelas `.adm-payload`, placeholder + `aria-invalid`, “dasbor”, judul kalimat, jadwal satu baris, dan ekstraksi badan metode utuh pada test). Run ulang native **pertama** sesudah perbaikan menyisakan **1 failure**: atribut `aria-invalid` tertulis ganda pada input nominal uji karena dua blok `@error` dalam satu tag (run itu: 1.583 tes, 11.195 assertion, 1 failure, 3 skipped). Perbaikan pertamanya memakai `@if($errors->hasAny(['amount', 'xendit']))` langsung dalam tag, tetapi run **kedua** tetap menunjukkan 1 failure yang sama pada `UiAccessibilityTest`: pemindai aksesibilitas berhenti pada `->` di dalam kondisi Blade itu sebelum mencapai `aria-invalid`, sedangkan pemindai atribut ganda membaca seluruh tag. Bentuk finalnya menghitung `$xenditAmountInvalid` dalam `@php` sebelum input, memakai satu `@if($xenditAmountInvalid)` tanpa panah, dan menambahkan `id="xendit-amount-error"` pada pesan galat Xendit yang dirujuk `aria-describedby`.
- **Suite penuh native pada `de6878e` hijau**: dua test target (`test_kolom_bergalat_ditandai_aria_invalid` dan `test_tidak_ada_atribut_ganda_dalam_satu_tag`) lulus, diikuti suite penuh **1.583 tes, 11.195 assertion, 3 skipped, 0 failures**. Ini menyelesaikan gerbang verifikasi lokal untuk jalur sintetis/SQLite; bukti provider nyata, endpoint HTTPS publik, konkurensi MariaDB, aktivasi test-mode, dan kesiapan live tetap terpisah dan belum terbukti.
- **Keputusan jalur uji berikutnya (2026-12-21)**: pengguna belum memiliki domain/hosting, memakai editor Zed (tidak memengaruhi runtime), sistem kini disebut **SIBERKAH** sebagai pengembangan dari basis SIMALUN, dan memilih menjalankan uji lokal terlebih dahulu dengan **MySQL** pada salinan/database terisolasi (database uji aktual: `siberkah_xendit_uji_local`). MySQL 8 didukung konfigurasi dan migrasi aplikasi; hasilnya untuk smoke/integrasi lokal tidak boleh diklaim sebagai bukti konkurensi MariaDB. Webhook Xendit nyata tetap memerlukan HTTPS publik — tanpa domain, gunakan tunnel HTTPS sementara ke localhost pada tahap pembayaran test nyata, atau berhenti pada smoke lokal tertutup.
- User pernah menjalankan purge identitas terotorisasi pada tahap lama: 9 pesanan/55 notifikasi, lalu memverifikasi login Google. Jangan ulang purge hanya karena catatan ini.

### PHP-WASM/SQLite teradaptasi di sandbox (bukan native/provider/MariaDB)

- `/tmp/simalun-isolated` berisi salinan Laravel, PHP-WASM dari `/tmp/simalun-php/node_modules/.bin/php-wasm-cli`, SQLite `:memory:` dan adaptasi sementara vendor `RefreshDatabase`; atribut PHPUnit isolasi proses dihapus **hanya pada salinan tes sementara**. `/tmp/simalun-ui` untuk frontend. Direktori `/tmp` mungkin hilang/berbeda di sesi baru dan bukan deliverable.
- PHPUnit/PHP-WASM dapat mengembalikan exit code 0 walau gagal: periksa ringkasan teks. Proses isolasi asli gagal `Test was run in child process and ended unexpectedly`; `RouteCacheTest.php` crash setelah tes pertama. Jangan melaporkan pengujian teradaptasi sebagai suite native asli.
- Setelah perubahan terakhir, 21 metode `XenditReceiptReviewTest` dan 9 metode `XenditSessionReservationTest` masing-masing dijalankan terpisah dan semuanya melaporkan OK. Termasuk fake chain pelanggan → sesi → webhook → review → pembukuan **1 tes/24 assertion**, default tertutup **1/3**, start/resume & privasi **1/13**, URL tidak aman **1/6**, review admin/privacy/escaping **1/12**, konflik dua delivery sisi seed **1/5**. Cursor forward migration **1/5**. Semua synthetic/adapted.
- Pembukuan/worker test yang lebih awal **13 tes/60 assertion** per metode, termasuk rollback, idempotensi serial, refund, validasi finance link, hold/batal, proof/correction, tabel hilang dan worker. Proteksi **27/122**, purge **7/39**, demo manual **2/85**, payment **2/20**, correction **1/16**, voucher **4/33**, dispatch **11/43** setelah perubahan booking. Angka tidak boleh ditotal seolah satu run independen menyeluruh.
- Inbox **12/73**, endpoint fake **6/37**, receipt review/pairing/sweep/command **19/92** sebelum dua tes review terbaru; pemeriksaan GET fake **6/38**, POST fake **8/49**, matcher unit **51/53**. Hasil tersebut tidak membuktikan provider, concurrency atau operasi produksi.
- Route reference **5/11** dan admin isolation **7/103** sesudah dua route admin terbaru. `RouteCacheTest` belum terbukti. Syntax lint PHP-WASM terhadap 72 file PHP yang berubah: tidak ada galat sintaks. `git diff --cached --check` pada commit kode lulus tanpa menyertakan Leaflet.
- Sebelumnya tujuh unit classes **133/1.048**, enam regresi terisolasi **20/178**, draft feature **26/117**, harness langsung 16 checks. Empat puluh satu feature pilihan **167/1.781**, frontend **79/79**, Vite build 63 modul, npm audit 0 saat diperiksa. Ini snapshot, bukan audit dependency terkini atau bukti browser nyata.

## 9. Voucher dan temuan lain yang belum ditutup

- `app/Support/ProtectedVoucherAllocation.php`, `RentalVouchers.php` dan tes terkait memperbaiki alokasi terhadap pembayaran yang sudah terikat, mengalihkan diskon yang dapat dipindah, dan menahan bila tidak cukup ruang. User telah memilih kebijakan di bagian 1. Contoh: dua unit Rp100.000, voucher 10% termasuk ongkos, unit A terbayar Rp90.000; jika ongkos B bertambah Rp100.000, pembagian lama bisa menurunkan tagihan A menjadi Rp85.000. Pertahankan total diskon yang **baru dihitung**, jangan membuat A lebih kecil dari exposure terproteksi. Tes angka/serial bukan bukti lock lintas unit.
- Urutan lock global, consistent-read snapshot MariaDB/MySQL, lock produk/order/unit/upaya/payment/refund/kas, deadlock/retry, perubahan himpunan unit dan FK belum dibuktikan menyeluruh. Jalur tertentu lock produk → unit, sedangkan reservasi/dispatch lock user → order → unit; teliti keseluruhan, jangan tebak urutan.
- Temuan lain yang sebelumnya diidentifikasi: perlindungan admin terakhir belum sepenuhnya aman paralel; admin dapat melanjutkan unit batal setelah pelanggan soft-delete; race cleanup avatar/DB-filesystem; akun soft-delete tetap terkena unique email, telepon dan Google ID. Ini bukan klaim sudah diperbaiki. Gunakan dokumen audit dan rencana proyek untuk menentukan cakupan tersisa, jangan abaikan pekerjaan selain Xendit.

## 10. Dokumen dan sumber lanjutan

- `docs/RENCANA-XENDIT-TEST.md`: status/keputusan, tujuh tahap, hasil, sumber. Ada beberapa paragraf snapshot lama; utamakan bagian terbaru dan kode.
- `docs/AUDIT-RESERVASI-XENDIT.md`, `docs/RANCANGAN-KONKURENSI-XENDIT.md`: inventaris awal, invarian dan risiko lock/snapshot. Pembukaan rancangan dapat menyatakan belum ada endpoint karena historis; endpoint/prototipe tertutup sekarang memang sudah ada. Sebagian rincian voucher juga historis dan tidak menggantikan kebijakan final pengguna.
- `docs/RENCANA-UJI-KONKURENSI-MARIADB.md`, `docs/PANDUAN-DEMO-AMAN.md`, `docs/STATUS-FITUR-DAN-PENGUJIAN.md`, dokumen alur/audit lain: keadaan dan rencana proyek; periksa tanggal dan commit.
- Dokumentasi resmi yang sebelumnya ditinjau: `https://docs.xendit.co/docs/payment-1`, `https://docs.xendit.co/apidocs/create-session`, `https://docs.xendit.co/apidocs/get-session`, `https://docs.xendit.co/docs/handling-webhooks`, `https://docs.xendit.co/apidocs/webhook-notification-sent-defined-webhook-url-updates-payment-session`, `https://docs.xendit.co/apidocs/payment-webhook-notification`, `https://docs.xendit.co/docs/api-keys`. Periksa ulang dokumentasi resmi yang berlaku, permissions dan dashboard; contoh bukan bukti semua field selalu hadir. Xendit memiliki credential test/live terpisah. Jangan percaya tanggal halaman atau asumsi tanpa memeriksanya.

## 11. Batas lingkungan kerja lama dan jalan buntu

- Sandbox lama tidak memiliki PHP native, MariaDB, HTTPS publik atau credential provider; jangan berpura-pura telah menjalankannya. Pengunduhan PHP native sebelumnya gagal EOF; paket PHP-WASM/Composer sementara digunakan tanpa scripts/plugins. Alat sementara bukan bagian repo/deliverable.
- Windows/phpMyAdmin error `berkah_katalog_baru.schemata` sebelumnya berasal dari konteks kueri yang salah, bukan bukti katalog rusak.
- Persiapan MariaDB kosong tidak boleh dicoba lagi pada skema yang sudah dimigrasi; jangan menyalin physical datadir MariaDB yang aktif. Jangan mengandalkan DB snapshot, advisory lock, guard uji, rollback migration, atau SQLite sebagai bukti keamanan semua penulis.
- Frontend pertama gagal ENOENT karena salinan temporer belum memuat `bootstrap/app.php` dan `routes/web.php`; diperbaiki dengan menyalin sumber ke salinan sementara lalu 79/79. Jangan mengartikan kegagalan setup awal sebagai bug produk.
- Instruksi pengguna agar tidak stage Leaflet tetap berlaku walaupun di chat baru perubahan file itu mungkin tidak terbawa.

## 12. Perintah tes Windows yang sudah dikirim; hasil branch lama sudah diterima

Perintah berikut sudah dikirim kepada pengguna tepat sebelum permintaan pindah akun dan **sudah dijalankan pada branch lama** `arena/abd2ecb2-simalun-final`: hasilnya 9/72, 21/109, dan 14/65 assertion lulus seperti dicatat di §8. Perintah membuat clone baru di `%TEMP%`, memeriksa kecocokan `composer.lock`, menyalin `vendor` dari clone lama, menggunakan storage terpisah dan meminta tiga kelas tes yang memiliki guard SQLite `:memory:`. Nilai `APP_KEY` di bawah adalah **key dummy publik khusus tes**, bukan credential pengguna. Jika clone/vendor/lock/PHP tidak cocok, berhenti dan diagnosis; jangan menimpa clone atau database lama. Ini tidak menguji provider/MariaDB, tidak mengaktifkan Xendit, dan tidak mencakup perubahan branch lanjutan sesudah run tersebut.

```powershell
$uji = Join-Path $env:TEMP ("simalun-xendit-" + [guid]::NewGuid().ToString("N"))
git clone --branch arena/abd2ecb2-simalun-final --single-branch https://github.com/Ardinta19/SIMALUN-FINAL.git $uji
if ($LASTEXITCODE -ne 0) { throw "Clone gagal" }

$lama = "D:\Berkah kreatif\berkah-preview"
if ((Get-FileHash "$lama\composer.lock").Hash -ne (Get-FileHash "$uji\composer.lock").Hash) {
    throw "composer.lock berbeda; berhenti tanpa menyalin vendor."
}
Copy-Item "$lama\vendor" "$uji\vendor" -Recurse

$storage = Join-Path $uji "storage-uji"
New-Item -ItemType Directory -Force "$storage\framework\views", "$storage\framework\cache", "$storage\framework\sessions", "$storage\logs" | Out-Null
$env:LARAVEL_STORAGE_PATH = $storage
$env:SIMALUN_GUARDED_TEST_STORAGE = $storage
$env:APP_ENV = "testing"
$env:APP_KEY = "base64:S0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0s="
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = ":memory:"
$env:DB_URL = ""
$env:DB_FOREIGN_KEYS = "true"

Set-Location $uji
$php = "D:\Aplication\php-8.5.11-nts-Win32-vs17-x64\php.exe"
foreach ($tes in @("XenditSessionReservationTest", "XenditReceiptReviewTest", "XenditReceiptBookingTest")) {
    & $php vendor\phpunit\phpunit\phpunit "tests\Feature\$tes.php"
    if ($LASTEXITCODE -ne 0) { throw "Pengujian $tes gagal; kirim hasilnya." }
}
```

Perhatikan environment variable di atas hanya untuk shell pengujian; jangan menjalankan server atau perintah proyek lain dari shell itu seolah konfigurasi operasional. Minta hanya ringkasan/galat yang disanitasi, bukan `.env`, kunci, token, alamat checkout privat, atau payload pelanggan. Jika pengguna memilih tidak menjalankannya, lanjutkan semaksimal mungkin dengan sumber yang tersedia dan nyatakan keterbatasan.
