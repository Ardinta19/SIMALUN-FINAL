# Audit bug hunter lanjutan

## Putaran awal — pemeriksaan statis terbatas

Cakupan awal: pemanggilan SQL mentah pada `app`, `routes`, dan migrasi; jalur saran pencarian; akses bukti pembayaran; middleware akun dan header; halaman apresiasi publik; pembuatan tautan reset sandi. Pencarian kode dan pembacaan manual tidak membuktikan seluruh jalur aman. Tidak dilakukan pemindaian layanan publik, tes browser, atau pengujian MySQL/MariaDB. Jangan memuat data nyata ke alat tes.

- Pemanggilan raw SQL yang ditemukan di kode aplikasi pada putaran ini memakai ekspresi tetap; pada saran pencarian, nilai input dipasok sebagai binding query builder, dan tes `SearchExperienceTest` sudah memeriksa salah satu pola menyerupai SQL dan isolasi pesanan. Ini bukan pembuktian seluruh query atau input bebas dari SQL injection. Migrasi penghapusan laundry memakai nama constraint dari metadata database dalam SQL DDL dan nama tabel tetap, bukan input HTTP; perlu kajian terpisah untuk database lama yang mungkin memiliki identifier tak biasa. Migrasi tersebut tidak dijalankan.
- Tautan apresiasi mengandung token bearer yang sengaja dapat dibagikan; halaman GET sukses sudah mengirim `no-store` dan `no-referrer`. Respons POST tamu sebelumnya tidak dijamin `no-store`, padahal redirect dapat menunjuk kembali ke URL bertoken. Middleware diperketat untuk kedua rute dan tes respons sukses GET/POST ditambahkan. Ini hanya mengurangi penyimpanan cache HTTP, bukan menghapus URL dari log, riwayat browser, clipboard, atau menghalangi pemegang tautan lain. Respons error dan perilaku proxy/browser yang sebenarnya belum diverifikasi.
- URL reset sandi bawaan aplikasi dibangun dari `APP_URL`, bukan Host permintaan, kecuali jika aplikasi mengonfigurasi callback override. Konfigurasi proxy tepercaya dan host di deployment tetap harus diperiksa.
- Isolasi bukti pembayaran diperiksa secara statis: controller membatasi ke admin atau pemilik pesanan dan file disimpan pada disk lokal. Ini belum menggantikan uji semua jalur akses media dan storage deployment.

## Risiko yang belum ditutup

Pengguna menjalankan tes admin serial pada `176e2bf`: 43 lulus / 266 assertion. Tidak membuktikan lock dua proses. Demo lama masih publik di local/testing ketika flag link aman mati, dan POST berulang dapat menduplikasi sebagian pembayaran; jangan anggap tunnel aman. Pengguna menunda migrasi terisolasi, uji konkurensi, dan browser/HP. E2E hanya disiapkan, belum dijalankan di browser. Audit berikutnya perlu melanjutkan otorisasi seluruh endpoint, path unggahan dan penyajian berkas, XSS/escaping, input query lain, konfigurasi deployment, lifecycle pembayaran dan uji regresi; daftar ini bukan jaminan lengkap. Jangan menyalakan Xendit nyata atau flag link demo aman sebagai bagian audit ini.
