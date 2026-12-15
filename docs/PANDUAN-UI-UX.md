# Panduan UI/UX Berkah Kreatif

Dokumen ini adalah pegangan desain untuk pengembangan tampilan berikutnya. Arah visual dikembangkan secara orisinal dari identitas Berkah Kreatif dan kebutuhan pengguna, tanpa bergantung pada folder referensi. Penerapan harus sesuai dengan fitur nyata proyek, bukan menjanjikan interaksi atau informasi yang tidak tersedia.

## Tujuan dan batasan

- Prioritaskan guest dan customer, kemudian admin dan role lain yang masih relevan. Pertahankan alur penyewaan, hak akses, validasi, data, dan perilaku form yang ada.
- Jangan mengubah backend tanpa persetujuan pengguna. Jangan menjanjikan fungsi yang belum tersedia.
- Identitas Berkah Kreatif: marun, putih/krem, floral, hangat, estetik dan sedikit playful. Hasil harus terasa unik tanpa mengorbankan kejelasan dan ketenangan.
- Bangun tampilan untuk ponsel berbagai ukuran, tablet, dan desktop; pastikan zoom, orientasi layar, safe area, teks panjang, serta keyboard perangkat tidak menutupi kontrol.
- Desain berangkat dari konten dan kebutuhan pengguna; efek visual mendukung tugas, tidak mengalihkan perhatian atau memperlambat transaksi.

## Pola interaksi default

Pola di bawah adalah pilihan default yang diterapkan jika sesuai konteks, bukan kewajiban memasang semuanya di setiap halaman. Harus ada jalur navigasi yang terlihat, dapat dimengerti, dan tetap berfungsi tanpa animasi atau JavaScript bila memungkinkan.

- **Floating pill:** navigasi atas melayang dan responsif. Saat scroll, dapat mengecil menjadi logo; logo harus tetap menjadi tombol yang jelas untuk membuka navigasi, bukan menyembunyikan satu-satunya cara mengakses halaman. Pertimbangkan ruang pada layar kecil, posisi konten dan keadaan saat fokus keyboard.
- **Bottom tab bar:** untuk tujuan utama yang sering digunakan di mobile, dengan label dan status aktif jelas, memperhatikan safe area. Jangan menutup aksi, input, pesan, atau konten. Pilihan untuk guest dan customer mengikuti akses masing-masing.
- **Navigasi desktop:** tombol dan command palette “Navigasi” dihapus sesuai permintaan; pertahankan tautan utama dan pintasan akun yang mudah dijangkau.
- **Radial sidebar mobile:** prioritaskan Keranjang, Pesanan, Notifikasi, dan Bantuan/FAQ di dalam menu; tab utama pelanggan memuat Beranda, Katalog, Keranjang, dan Profil. Pertahankan akses langsung di desktop melalui navigasi. Gunakan pemicu yang mudah dijangkau. Jaga urutan baca logis, ukuran target sentuh, keterangan teks dan tata letak yang tidak terpotong; bila ruang sempit gunakan susunan alternatif yang tetap mudah digunakan.
- **Jump page:** gunakan pada halaman panjang atau yang memiliki banyak bagian, berdasarkan bagian yang benar-benar ada. Beri label jelas dan perhitungkan header tetap agar judul tidak tertutup.
- **Bottom sheet / upper sheet:** untuk pencarian atau filter yang relevan. Pilih posisi menurut konteks dan keyboard; sediakan judul, tombol tutup, fokus terkelola, Escape bila tersedia, scroll internal, dan alternatif yang dapat diakses.
- **Anchored popover:** gunakan untuk bantuan atau tindakan kontekstual singkat; posisikan agar tidak terpotong dan dapat ditutup dengan keyboard maupun tombol.
- **Liquid glass:** lapisan transparan pada tombol atau permukaan yang cocok, dengan fallback warna solid, kontras cukup dan performa wajar. Jangan mengorbankan keterbacaan di atas gambar atau latar yang ramai.

## Visual, gerak, dan aksesibilitas

- Terapkan sistem konsisten untuk tipografi, jarak, warna, status, ikon, tombol, form dan kartu. Status harus menggunakan teks, bukan warna saja; form memiliki label, bantuan dan kesalahan yang jelas.
- Gunakan foto produk nyata bila tersedia; hindari klaim dan data contoh yang dapat disalahartikan sebagai informasi usaha.
- Animasi bersifat fungsional: umpan balik, transisi dan orientasi. Hindari gerak otomatis berlebihan; hormati `prefers-reduced-motion` dan berikan fallback jika skrip gagal.
- GSAP (versi lokal `public/vendor/gsap/gsap.min.js`, bukan CDN) adalah standar animasi UI: splash login, sheet/popover form, dan transisi kecil yang membantu orientasi. Pilih hanya plugin yang dibutuhkan, hormati `prefers-reduced-motion`, dan bersihkan listener/animasi. `@gsap/react` tidak diperlukan untuk Blade tanpa React.
- Pastikan akses keyboard, urutan fokus yang logis, indikator fokus terlihat, target sentuh memadai, kontras, nama aksesibel, pesan status, dan dukungan pembaca layar. Dialog harus mengelola fokus dengan benar.

## Pemeriksaan sebelum dianggap selesai

1. Audit seluruh halaman dan variasi guest/customer, termasuk kosong, loading, validasi, kesalahan, data panjang, dan banyak item.
2. Uji alur katalog → keranjang → login → checkout → detail unit → ongkos, desain, pembayaran dan progres, tanpa melakukan transaksi nyata.
3. Uji desktop, tablet dan beberapa ukuran mobile, keyboard, zoom, safe area, reduced motion, jaringan lambat, dan fallback tanpa fitur visual tertentu.
4. Minta screenshot dan umpan balik pengguna; perbaiki berdasarkan hasil pengujian sebelum melanjutkan role berikutnya.
5. Jalankan build dan tes terkait; pisahkan hasil pemeriksaan otomatis dari pengujian browser nyata. Jangan menyatakan sempurna atau siap produksi sebelum terbukti.

### Beranda pelanggan dan navigasi mobile
- Hindari dua tombol yang membuka menu yang sama: menu radial berada di header; tab bawah membuka keranjang secara langsung. Navigasi desktop tetap tersedia.
- Beranda menampilkan pratinjau hingga empat papan dari katalog publik, bukan daftar aktivitas dan statistik pesanan. Pesanan tetap dapat diakses dari menu pelanggan.
- Pratinjau memakai katalog yang sudah ada sebagai progressive enhancement; bila JavaScript atau pemuatan gagal, tautan katalog tetap tersedia. Detail papan memiliki tautan kembali ke katalog; tombol kembali browser dari pratinjau diarahkan ke katalog juga. Uji alur ini di browser nyata, termasuk back/forward cache.
- Di katalog publik, gambar dan nama kartu membuka detail papan; tombol menambahkan satu unit ke keranjang melalui formulir biasa. Pertahankan tanggal filter saat menambahkan, serta status stok dan pesan kesalahan server.
- Cari dan filter katalog berada di header pada halaman katalog, dengan formulir inline sebagai fallback tanpa JavaScript. Header ringkas tetap menyediakan tombol pencarian.
- Tautan kembali utama ditampilkan seperti tombol berukuran sentuh, tetap menggunakan tautan tujuan yang jelas (bukan history.back). Tombol ikon saja harus memiliki label aksesibel yang menyebut tujuannya.
- Tombol `data-smart-back` **wajib** punya `href` cadangan yang cocok dengan labelnya. `berkah-smart-back.js` hanya memakai riwayat bila jalur halaman asal sama dengan jalur `href`; bila berbeda (mis. checkout dibuka lewat "Pesan langsung"), `href` yang diikuti. Halaman login, logout, register, dan checkout tidak pernah dituju lewat riwayat.
- Jangan mengandalkan balon validasi bawaan peramban. `berkah-controls.js` memasang `novalidate` pada setiap formulir saat halaman dimuat (validasi bawaan berjalan sebelum event `submit`, jadi tidak bisa dicegah dari handler), lalu menampilkan pesan inline `.bk-cue` di bawah kolom dengan `role="alert"`, `aria-describedby`, dan fokus tanpa lompatan gulir. Formulir yang memang memakai `novalidate` sendiri dan tombol ber-`formnovalidate` tetap dihormati. Jangan menambahkan `alert()`, `reportValidity()`, atau pesan mengambang.
- Setiap halaman sebaiknya punya gerak masuk yang tenang: pakai `data-bk-reveal`/`data-bk-reveal-group` untuk blok yang perlu koreografi sendiri, atau biarkan `initPageEnter()` menganimasikan maksimal empat blok pertama `<main>`. Gunakan `data-bk-no-enter` untuk satu blok dan `<html data-bk-no-page-enter>` untuk seluruh halaman. Panel admin memakai `data-adm-reveal` sendiri dan dilewati otomatis.
- Daerah bergulir baru (sheet, tabel lebar, strip mendatar, panel samping) **wajib** diberi `data-lenis-prevent` (atau masuk `SCROLL_REGIONS` di `berkah-motion.js`). Tanpa penanda itu, gulir sentuh dan roda akan direbut Lenis sehingga isinya terasa diam. Jangan memasang `touch-action: none` pada `<html>`/`<body>`; kolom isian dan tombol cukup memakai `touch-action: manipulation`.
- Perpindahan halaman menggunakan View Transitions lintas dokumen secara progresif dengan slide push/pull ringan; arah riwayat balik dipakai bila API browser menyediakan indeksnya. Jangan mencegat navigasi atau formulir; browser yang belum mendukung tetap berpindah normal, dan reduced motion mematikan animasi. Periksa di browser nyata, termasuk kembali/maju dan halaman cache.

### Rating dan suka penyewaan
- Suka produk dan rating bintang produk ditampilkan di katalog/detail; pelanggan yang masuk dapat menyukai atau membatalkan. Rating diberikan satu kali per unit setelah dikembalikan, tanpa komentar atau identitas publik.
- Rating pesanan diberikan pemilik satu kali setelah seluruh unit selesai/dibatalkan dan minimal satu telah dikembalikan. Rating pesanan bersifat privat, terpisah dari rating produk.
- Suka publik pesanan memakai tautan acak yang dibuat secara sukarela oleh pemilik; halaman publik hanya berisi jumlah suka, bukan rincian pesanan atau identitas. Pelanggan yang masuk dapat menyukai. Pemilik dapat menonaktifkan tautan; suka tetap tersimpan dan tautan lama tidak dapat digunakan. Perlakukan tautan sebagai rahasia; jangan klaim konten anonim sepenuhnya karena pengguna harus masuk untuk menyukai.
- Navbar desktop memprioritaskan Beranda, Katalog, Pesanan, dan Bantuan; keranjang, notifikasi, serta profil menggunakan pintasan berlabel aksesibel. Tombol “Cari & filter” digunakan untuk produk; tidak ada tombol atau shortcut command palette. Pada tablet yang lebih sempit, tautan utama tetap tersedia; header boleh bertambah tinggi agar tidak saling bertumpuk.
- Tautan suka dapat disalin dengan tombol saat clipboard tersedia dalam konteks aman; input tetap dapat disalin manual tanpa JavaScript. Halaman tautan harus mengirim kebijakan referrer `no-referrer` untuk mengurangi kebocoran token; pemilik tetap bertanggung jawab membagikannya hanya kepada orang yang dipilih.
- Registrasi tetap dapat dikirim tanpa JavaScript atau saat skrip gagal: tampilkan seluruh langkah secara default dan aktifkan tampilan bertahap hanya setelah skrip siap. Pastikan pilihan radio dapat difokuskan dengan keyboard, pesan kesalahan terhubung ke input, tombol kata sandi memiliki label/status, dan aturan validasi klien tidak lebih ketat daripada aturan server.
- Login tidak menolak format identitas yang masih diterima server; validasi format dan otentikasi tetap diputuskan server. Pertahankan keyboard yang mendukung email maupun nomor HP, tampilkan kesalahan terhubung ke input, dan sembunyikan toggle kata sandi yang tidak berfungsi saat JavaScript tidak tersedia.
- Checkout multiunit: tandai isian unit yang ditolak server dengan ringkasan dan tautan ke kolomnya; jangan sembunyikan kolom yang masih memiliki kesalahan. Salin unit harus mengumumkan hasil dan tidak mengubah paket. Persetujuan checkout harus menyebut ketentuan penyewaan dan status uji coba secara jelas.
- Detail unit menempatkan langkah berikutnya sebelum rating; rating tetap dapat dijangkau lewat tautan bagian dan baru ditawarkan setelah unit dikembalikan. Saat pengiriman bukti atau respons desain gagal, pertahankan nominal dan catatan yang aman, tampilkan kesalahan terkait, serta jelaskan bahwa berkas harus dipilih ulang oleh pengguna.
- Filter katalog dan pemeriksaan tanggal detail harus mempertahankan isian yang ditolak dan menautkan kesalahan ke kolomnya. Bila dialog didukung, buka filter bermasalah dan fokuskan kolom pertama yang salah; tanpa JavaScript formulir tetap tersedia inline. Bedakan hasil ketersediaan sebelumnya dari tanggal yang belum berhasil diperiksa.
- Kalender memakai satu jendela pemesanan (`RentalAvailability::BOOKING_HORIZON_DAYS`) untuk tanggal terblokir, batas `min`/`max` input tanggal, dan validasi server; jangan menulis ulang batas itu di JS. Kalender filter katalog hanya memblokir tanggal yang penuh untuk semua papan, sedangkan kalender halaman papan memblokir tanggal yang unit produknya habis, dan pesanan pending ikut menahan tanggal.
- Jika pemeriksaan tanggal gagal setelah pengguna sebelumnya memilih periode lain, jelaskan bahwa hasil lama belum diperbarui dan jangan izinkan penambahan papan dengan tanggal lama secara tidak sengaja; pengguna harus memperbaiki dan memeriksa ulang atau menghapus filter.
- Filter pesanan mempertahankan pencarian yang aman saat validasi gagal, menunjukkan kolom bermasalah, dan membedakan hasil sebelumnya. Data masukan yang bukan nilai tunggal tidak boleh merusak halaman saat ditampilkan kembali. Pada detail unit, buka bagian yang relevan dengan kesalahan, bukan seluruh bagian karena satu kesalahan.
- Unit keranjang dengan tanggal yang sudah lewat ditandai jelas: detail papan dibuka tanpa tanggal lama, tombol tambah unit disembunyikan, dan tanggal baru dipilih saat checkout. Galat jumlah dari detail papan muncul di dekat pemilih jumlah, bukan sebagai pesan umum.
- Checkout menampilkan kembali hanya isian skalar. Kiriman berbentuk larik tetap memunculkan ringkasan galat per unit tanpa membuat halaman gagal dirender, sehingga pelanggan dapat memperbaiki isian dari tempat yang sama.
- Form profil dan alamat pelanggan memakai pembantu tampilan yang hanya mencetak isian skalar, sehingga percobaan ulang dengan data tak terduga tetap menampilkan galat, bukan halaman rusak.
- Halaman masuk, daftar, lupa kata sandi, dan edit alamat memakai pembantu isian skalar yang sama; percobaan ulang selalu menampilkan pesan galat dan tidak pernah mencetak larik ke atribut.
- Form katalog admin, pengaturan pembayaran, dan kartu ulasan pelanggan ikut memakai aturan yang sama agar percobaan ulang tidak pernah menggagalkan render halaman.
- Aturan navigasi pelanggan tetap: keranjang selalu ada di tab bawah, menu pelanggan berada di header. Halaman pesanan lama memakai menu inline di header (daftar pesanan) atau tombol menu melayang di kanan atas (detail pesanan) tanpa menggeser keranjang.
- Halaman galat memakai identitas Berkah Kreatif (marun, krem, logo) dengan aksi utama yang jelas, `noindex`, dan tanpa animasi saat pengguna meminta gerak minimal. Merek laundry lama tidak boleh muncul di halaman yang dilihat pelanggan.
- FAQ pelanggan menjelaskan bahwa keranjang bisa diisi sebelum masuk, beberapa unit boleh berbeda tanggal, serta cara rating dan suka bekerja; sesuaikan bila aturan berubah.
- Chip filter katalog dibangun dari nilai kueri yang sudah dipastikan tunggal; menghapus satu chip mempertahankan filter lain, dan tautan tanggal yang dibawa ke keranjang memakai nilai yang sudah diperiksa.
- Form pemesanan menandai isian wajib/opsional secara eksplisit, menautkan label ke kolom, dan memberi contoh isian pada nama penerima, ucapan, dan permintaan desain.
- Checkout menyediakan pintasan "Pakai tanggal yang sama (sewa satu hari)", batas minimal tanggal pengembalian mengikuti tanggal acara tanpa perlu JavaScript, serta petunjuk metode penerimaan/pengembalian yang ditautkan dengan `aria-describedby`.
- Bila pengiriman gagal, fokus berpindah ke kolom bermasalah pertama; tombol kirim menandai formulir `aria-busy` selama proses. Tombol "Isi sisa tagihan" mengisi nominal maksimum pada form pembayaran unit, dan "Minta revisi" mewajibkan catatan revisi.
- Rating produk memakai grup bintang radio (44 px, dapat dijangkau keyboard) menggantikan menu pilihan, dengan teks pembaca layar per bintang.
- Tamu diberi tahu bahwa keranjang tetap tersimpan dan mereka akan diminta masuk sebelum mengirim pesanan, baik dari keranjang maupun dari tombol "Pesan langsung" di detail papan.
- Rating pesanan (setelah semua unit selesai) memakai grup bintang yang sama dengan rating produk sehingga konsisten dan mudah ditekan di ponsel.
- Menutup lembar pencarian tidak boleh memindahkan posisi baca atau meninggalkan header dalam keadaan ringkas. Fokus dikembalikan tanpa menggulir, posisi baca dipulihkan bila halaman sempat melompat ke atas, dan header selalu melebar kembali saat berada di bagian atas halaman. Header ringkas memuat logo dan tombol pencarian tanpa terpotong.
- Foto produk apa pun rasio dan ukurannya ditampilkan utuh (`object-fit:contain`) di dalam bingkai 4:3 yang seragam, dengan latar lembut dan padding. Efek hover tidak memperbesar foto sehingga tidak ada bagian yang terpotong. Detail produk dibatasi maksimal 72vh agar tetap proporsional.
- Aset CSS/JS milik aplikasi memakai versi berdasarkan waktu ubah berkas (`?v=`) agar perbaikan langsung terpakai tanpa perlu hapus cache manual.
- Halaman katalog admin menampilkan bingkai foto saat ini (atau "Belum ada foto") dengan aturan `contain` yang sama, agar penjual dapat memeriksa hasil unggahan sebelum pelanggan melihatnya.

## Standar default kontrol form (wajib)

Sejak revisi ini, kontrol form native tidak lagi ditampilkan apa adanya di halaman mana pun. Sumber tunggalnya adalah `resources/views/layouts/component/_form_controls.blade.php` dengan aset `public/css/berkah-controls.css` dan `public/js/berkah-controls.js`; komponen ini sudah di-`@include` di layout utama dan di setiap halaman yang punya dokumen HTML sendiri.

- **Cakupan otomatis.** Semua `<select>`, `<input type="date">`, dan `<input type="month">` di-enhance tanpa atribut tambahan. Nama field, nilai, dan format kiriman tidak berubah (`select.value`, `YYYY-MM-DD`, `YYYY-MM`), sehingga validasi server dan skrip halaman tetap bekerja. Markup baru (baris form dinamis) ikut ter-enhance lewat `MutationObserver` atau panggilan `window.initFormControls(node)`.
- **Tampilan.** Select memakai tombol trigger + daftar opsi; di layar ≥ 721 px menjadi popover yang menempel pada trigger dan otomatis membalik ke atas bila ruang bawah kurang. Di ponsel menjadi bottom sheet dengan latar gelap, judul, tombol tutup, dan target sentuh 52 px. Tanggal memakai kalender berbahasa Indonesia (nama bulan/hari, tombol “Hari ini”, “Hapus tanggal” bila opsional, batas `min`/`max` dinonaktifkan dan diberi catatan). Bulan memakai kisi 12 bulan dengan navigasi tahun.
- **Opt-out.** `data-fc-native` mempertahankan kontrol native (mis. butuh pemilih bawaan perangkat); `data-fc-plain` hanya untuk select. Atribut opsional: `data-fc-segmented` (2–4 opsi), `data-fc-stepper` (input angka dengan tombol − / +), `data-fc-title`, `data-fc-placeholder`.
- **Kunci scroll tanpa lompatan.** Sheet mengunci `body` dengan `position: fixed` + offset `top: -scrollY` dan memulihkan posisi baca tepat setelah ditutup. Fokus selalu dipindahkan dengan `preventScroll`, dikembalikan ke trigger, dan dikurung di dalam dialog (Tab/Escape).
- **Validasi wajib.** Kontrol yang semula `required` tetap wajib: atribut native dilepas agar browser tidak memfokuskan elemen tersembunyi, lalu divalidasi pada fase capture sebelum handler submit halaman berjalan. Pesan galat muncul di bawah trigger dengan `role="alert"`, `aria-invalid`, dan fokus pindah ke kontrol pertama yang kosong. Jika JavaScript gagal dimuat, atribut `required` asli tetap berlaku.
- **Normalisasi sisanya.** Radius dan `accent-color` (marun) untuk input/checkbox/radio yang belum bergaya, tombol unggah file marun, dan placeholder yang konsisten. Semua memakai `:where()` sehingga CSS halaman yang sudah ada selalu menang.

### Splash halaman login

- Halaman login menampilkan overlay brand (`#bk-splash`) sebelum form terlihat: logo dalam lingkaran krem, kelopak bunga, nama “Berkah Kreatif”, garis emas, dan bilah kemajuan, lalu overlay membuka form dengan GSAP (`public/js/berkah-login-splash.js`).
- Splash **tidak** muncul saat `prefers-reduced-motion: reduce`, saat kembali dari galat validasi (`$errors`, `session('error')`, `session('success')`), atau bila sudah tampil dalam 30 menit terakhir pada sesi yang sama. `?splash=0` mematikan, `?splash=1` memaksa tampil untuk pengujian.
- Halaman di belakang overlay diberi `inert` (fallback `aria-hidden` + `tabindex="-1"`), dan splash dapat dilewati dengan klik di mana saja, tombol “Lewati”, atau Escape.

### Hasil audit kontrol default

| Bagian | Sebelum | Sekarang |
| --- | --- | --- |
| Dropdown `<select>` | Dropdown bawaan browser, biru/abu sistem | Popover/sheet marun dengan pencarian posisi, grup opsi, dan tanda centang |
| Tanggal `<input type="date">` | Kalender bawaan browser (format & bahasa mengikuti perangkat) | Kalender Indonesia dengan batas tanggal, tombol cepat, dan catatan |
| Bulan `<input type="month">` | Pemilih bulan bawaan browser | Kisi 12 bulan dengan navigasi tahun |
| Checkbox/radio | Biru sistem | Aksen marun merek (bentuk kustom dipertahankan bila halaman sudah punya) |
| Unggah file | Tombol “Choose File” bawaan | Tombol unggah marun + label berkas |
| Animasi GSAP | CDN `cdnjs` di 4 halaman | Berkas lokal `public/vendor/gsap/gsap.min.js` (tanpa CDN) |
| Bottom sheet ganda | `_bottom_sheet_select` (navy) + `_form_controls` (biru) | Satu komponen, satu palet marun; komponen lama dihapus |

Verifikasi yang sudah dilakukan: `node --check` untuk semua skrip, harness jsdom `form-controls.cjs` dan `login-splash.cjs`, tiga harness lama (filter/checkout/unit), pemeriksaan keseimbangan direktif Blade, serta `tests/Feature/UiDefaultsTest.php`. Pengujian di browser nyata (terutama keyboard ponsel, iOS Safari, dan dialog file) masih perlu dilakukan sebelum dinyatakan selesai.

## Layar kecil: dialog, header ringkas, dan pencegahan regresi visual

Tiga bug visual yang berulang (logo header menghilang setelah digulir, panel filter terpotong, tanggal di panel kembali native) berasal dari pola kode yang sama, bukan dari satu view. Aturan berikut berlaku untuk **semua** dialog, sheet, dan header di aplikasi.

### Dialog dan lembar (bottom sheet)

- **Tinggi wajib berpasangan.** Setiap `max-height`/`min-height` yang memakai `dvh` harus didahului nilai `vh` dengan properti yang sama:

  ```css
  .bk-dialog {
      max-height: calc(100vh - 24px);   /* fallback WebView lama */
      max-height: calc(100dvh - 24px);  /* browser modern */
  }
  ```

  WebView lama mengabaikan `dvh`; tanpa fallback, dialog tumbuh melebihi layar dan judul/tombol terpotong. Lint otomatis: `tests/Feature/ResponsiveLayoutTest.php`.
- **Lebar selalu dikurangi margin.** Gunakan `width: min(560px, calc(100% - 24px))` + `max-width`, lalu `overflow-x: hidden`. Jangan memakai lebar tetap atau `100vw` (dapat memicu gulir horizontal).
- **Isi boleh menggulir, aksi jangan hilang.** `.bk-dialog` memakai `overflow-y: auto` + `overscroll-behavior: contain`; baris tombol utama lembar filter memakai `position: sticky; bottom: 0` dengan latar gradasi agar selalu dapat ditekan tanpa menutupi teks.
- **Navigasi bawah pelanggan.** Pil navigasi mengambang setinggi 68 px + jarak 10 px; `body.bk-customer` di ponsel diberi `padding-bottom: calc(84px + env(safe-area-inset-bottom))` agar konten terakhir (tombol, total, tautan) tidak tertutup. Halaman tamu memakai busur di header untuk tujuan yang sama; pita
  `.bk-guest-tabs` tinggal sebagai cadangan halaman tanpa JS
  (`html:not(.bk-enhanced)`), bukan navigasi kedua di layar ponsel.
- **Ruang aman perangkat.** `padding-bottom` dialog dan bilah aksi menambahkan `env(safe-area-inset-bottom)`. Sheet bawah juga menyisakan margin bawah, dan `max-height` di ponsel dikurangi ruang tersebut (`calc(100dvh - 52px)`) sehingga sisi atas tidak terpotong di iPhone/gesture bar.
- **Ritme isi.** Judul memakai `clamp()`; label memiliki jarak atas 16 px dan tidak boleh menempel pada kontrol; semua kontrol selebar kolomnya (`max-width: 100%`), `min-width: 0` pada kolom grid, dan grid `.row` memakai jarak 14–16 px (tanpa `gap`, dua kolom tampak menempel dan teks tanggal terpotong).
- **Satu judul, satu maksud.** Judul dialog "Cari papan" dan label kolom "Kata kunci" tidak boleh sama; hindari judul berulang tiga kali dalam satu panel.

### Header ringkas (logo yang tidak boleh hilang)

Status header hanya dua: **melebar** (di atas halaman) dan **ringkas** (logo 66 px saat digulir > 180 px). Logo ringkas dapat diketuk untuk membuka menu; saat itu header masuk keadaan **`.is-pinned`**:

- `is-compact` dilepas, `is-pinned` dipasang, dan posisi tetap `fixed` di viewport — header **tidak** kembali menjadi `absolute` di atas dokumen (itu penyebab logo "hilang").
- Menu pelanggan langsung terbuka saat logo diketuk; menu tamu dibuka lewat tombol dialog. Selama menu terbuka atau fokus keyboard berada di header, `is-pinned` dipertahankan (termasuk setelah Escape yang mengembalikan fokus ke `summary`).
- Menu ditutup / fokus keluar → `syncHeader()` mengembalikan mode ringkas bila halaman masih tergulir, atau melebar bila sudah di atas.
- Tidak ada flag "buka-tahan" permanen; `holdOpen` dihapus dan dijaga oleh tes agar tidak muncul kembali.

### Daftar periksa untuk view baru

1. Apakah setiap dialog/panel memakai `.bk-dialog` (atau memenuhi aturan tinggi, lebar, padding, dan safe area di atas)?
2. Apakah ada `dvh` tanpa pasangan `vh`? Jalankan `php artisan test --filter=ResponsiveLayoutTest`.
3. Apakah kontrol di dalam dialog ikut ter-enhance `_form_controls` (form dipindah ke dialog setelah `DOMContentLoaded`)? Harness `filter-sheet.cjs` menjadi contoh.
4. Apakah elemen tetap (header, badge, tombol mengambang) tidak menutupi judul/kontrol utama saat digulir?
5. Uji tinggi 360×640, 390×844 (safe area), dan lanskap 720×360, serta lebar 320 px.

### Verifikasi otomatis

- `tests/Feature/ResponsiveLayoutTest.php` — lint `dvh` tanpa fallback (komentar CSS diabaikan) di semua CSS + blok `<style>` Blade, memastikan `.bk-dialog` dibatasi `100dvh`, ada safe area, `overscroll-behavior`, bilah aksi sticky, dan status header `is-pinned` (serta `holdOpen` tidak kembali).
- Harness jsdom (di luar repo): `header-state.cjs` (logo, pin, Escape, fokus keluar) dan `filter-sheet.cjs` (form dipindah ke dialog, tanggal/select tetap kustom, layer di dalam dialog, Escape hanya menutup layer).
- Batas: jsdom tidak mengukur layout nyata, jadi tinggi/overflow tetap diverifikasi lewat aturan CSS, lint, dan uji perangkat.

## Tema gelap & UI kit mikro-interaksi

### Arsitektur

- `resources/views/layouts/component/_theme_head.blade.php` dimuat **di dalam `<head>`, setelah CSS halaman** pada setiap layar (43 halaman). Isinya: skrip boot kecil (menetapkan `data-theme` sebelum paint, tanpa kedipan), lalu `public/css/berkah-theme.css` dan `public/css/berkah-ui-kit.css`.
- `resources/views/layouts/component/_ui_kit.blade.php` dimuat sebelum `</body>`: tombol tema, dialog sakelar robot, dan `public/js/berkah-ui-kit.js`. Kedua partial memakai `@once` sehingga aman di-include dua kali.
- Tema disimpan di `localStorage('bk-theme')` (`light`/`dark`). Bila belum pernah memilih, tema mengikuti `prefers-color-scheme`; perubahan preferensi sistem ikut diterapkan selama pengguna belum memilih. Tombol "Ikuti perangkat" menghapus pilihan.
- Email, PDF (`exports/*`, `*-pdf`), dan lembar cetak (`rental/daily-sheet`) **tidak boleh** memuat partial ini; `UiKitTest` menjaga larangan tersebut. Saat mencetak halaman biasa, tombol/dialog tema disembunyikan lewat `@media print`.

### Aturan tema gelap (wajib untuk view baru)

1. Tulis aturan hanya di bawah `html[data-theme="dark"]`; tema terang tidak boleh berubah.
2. Halaman yang memakai variabel `--ink`, `--card`, `--surface*`, `--line`, `--border`, `--fc-*`, `--bk-*` otomatis ikut gelap karena token dipetakan ulang di `berkah-theme.css`.
3. **Jangan** memetakan `--surface-raised`: nilainya juga dipakai sebagai warna teks putih di atas tombol brand (`color:var(--surface-raised)`). Permukaan yang memakainya dioverride per kelas.
4. Setiap `background: white|#fff|#fffaf8` baru di view harus punya pasangan gelap (atau masuk `SURFACE_ALLOWLIST` bila memang knop/titik/kilatan). `UiKitTest::test_dark_theme_covers_every_light_surface` akan gagal bila lupa.
5. Jangan memakai `!important`; selektor `html[data-theme="dark"] :is(...)` sudah mengalahkan satu kelas halaman.

### Komponen & kontrak form

| Komponen | Kelas | Dipakai di | Kontrak yang dijaga |
| --- | --- | --- | --- |
| Tambah ke keranjang | `.bk-atc` | kartu katalog, detail papan | Tombol tetap `type="submit"`; `name/value` (`name="next" value="cart"`) dan hidden `quantity`, `starts_on`, `ends_on` tidak diubah. JS **tidak** menonaktifkan tombol agar submitter tetap terkirim. |
| Daftar (splash) | `.bk-auth` pada `#btn-submit` | halaman register | `id="btn-submit"`, `type="submit"`, dan `.btn-text` dipertahankan; teks dekoratif `aria-hidden`, nama aksesibel "Daftar Sekarang". |
| Hapus | `.bk-del` | keranjang, daftar alamat | Tetap submit di form `@method('DELETE')`; `aria-label` lengkap dipertahankan; label terlihat di layar sentuh. |
| Suka | `.bk-heart` | `catalog/product-feedback` | Form, `@csrf`, dan hidden `name="liked"` tidak disentuh; `aria-pressed` hanya untuk tampilan. |
| Tema | `.bk-theme-btn` + `#bk-theme-switch` | semua halaman | Tombol pindah ke `[data-bk-theme-host]` bila ada (header desktop), jika tidak melayang di kanan bawah. |

### Menambah slot tema di header baru

Tambahkan `<span class="bk-theme-host" data-bk-theme-host></span>` di dalam header, lalu pastikan CSS header menyembunyikannya di layar sempit (`.bk-theme-host` default `display:none` ≤700 px) agar tombol melayang yang dipakai. JS memindahkan tombol hanya bila slot terlihat (`offsetParent` tidak null).

### Verifikasi

- `tests/Feature/UiKitTest.php` — aset & partial, semua halaman memuat tema/UI kit, cakupan permukaan terang, kontrak form, dan larangan menonaktifkan tombol submit.
- `tests/Feature/ResponsiveLayoutTest.php` — lint `dvh` tanpa fallback juga mencakup CSS baru.
- Harness jsdom `ui-kit.cjs` — penempatan tombol, dialog, persistensi tema, sakelar + reduced motion, status "Menambahkan…", dan hati tanpa mengubah `liked`.

### Konten yang bergerak (strip berjalan)

Strip berjalan hanya dipakai di beranda katalog (`.bk-ribbon`): lima langkah pemesanan dan tiga kanal kontak. Bila nanti ada baris berjalan lain, ikuti kontrak yang sama:

1. **Jangan menggandakan isi di Blade.** Salinan dibuat JavaScript (`public/js/berkah-ribbon.js`) supaya pembaca layar tidak mendengar isi yang sama dua kali; salinan wajib `aria-hidden="true"` dan tautannya `tabindex="-1"`.
2. **Jeda & lanjut.** Berhenti pada `pointerenter`, `pointerdown`, `pointerup` (sentuhan), `click`, dan `focusin`; lanjut `RESUME_DELAY = 2000` setelah interaksi terakhir. Tanpa jeda saat fokus, tautan yang bergerak nyaris tidak bisa diklik papan ketik.
3. **Hormati pilihan gerak.** `prefers-reduced-motion` dan `?gerak=mati` (`localStorage['bk-motion']='off'`) → tidak ada animasi, isi tetap terbaca dan bisa digulir. Tanpa JavaScript pun harus sama (`.bk-ribbon:not(.is-running)` memberi `overflow-x: auto`).
4. **Sambungan mulus tanpa lompatan.** Jumlah salinan genap, dan jarak antarsalinan ditaruh sebagai `padding-right` di dalam grup — bukan `gap` pada track. Dengan `gap`, satu putaran tidak selebar satu salinan sehingga animasi melompat beberapa piksel setiap kali mengulang.
5. **Hemat tenaga.** Hentikan animasi saat tab tidak aktif atau strip di luar layar (`IntersectionObserver`).
6. **Warna ikut tema.** Pil kontak punya pasangan `html[data-theme="dark"]` di `berkah-theme.css`; jangan menaruh `<style>` atau `style="…"` di view.

### Varian warna & harga yang bergerak langsung

1. **Harga tidak diatur per varian.** Varian hanya menentukan warna, stok, dan foto. Bila kelak harga berbeda per warna, ubah bersama `RentalOrderController` (harga disalin ke `rental_order_units`) dan tampilkan perubahan harga di pemilih warna — jangan hanya mengubah katalog.
2. **Stok per varian.** Papan tanpa varian memakai `rental_products.stock`; papan bervarian memakai `rental_product_variants.stock`. Jangan mencampur keduanya: `RentalAvailability::variantStocks()` mengembalikan daftar kosong untuk papan lama, dan itulah penanda jalur lama.
3. **Satu sumber kebenaran angka.** Total baris = `data-unit-price` (harga satuan dari server) × jumlah. Keranjang: server mengembalikan `{count, total, total_label, groups[]}` lewat `Accept: application/json`; peramban hanya menampilkan, tidak menghitung tagihan.
4. **Selalu sediakan jalur tanpa JavaScript.** Formulir −/+/Hapus tetap berupa `<form method="post">` biasa; skrip hanya mencegah pengiriman bila `fetch` tersedia. Jika permintaan gagal atau keadaan keranjang tidak dapat dipastikan, tindakan langsung ditahan dan pengguna diberi tautan untuk menyegarkan keranjang secara manual; jangan memuat ulang otomatis atau mengirim ulang permintaan.
5. **Kait DOM yang dipakai skrip:** `[data-cart-group]`, `[data-cart-count]`, `[data-cart-subtotal]`, `[data-cart-total]`, `[data-cart-total-count]`, `[data-bk-variants]`, `[data-variant-id]`, `input[name="variant_id"]`, `[data-bk-line-total]` + `[data-bk-line-value]`. Mengganti nama kait ini berarti memperbarui `berkah-variants.js` dan `berkah-cart-live.js` sekaligus.
6. **Warna gaya tidak boleh sebaris bebas.** Satu-satunya gaya sebaris yang diizinkan adalah `--bk-swatch` (kode heksa tervalidasi `^#[0-9a-fA-F]{6}$`) dan `style` bawaan admin yang sudah ada. Cincin, ukuran, dan tema gelap diatur di `berkah-experience.css`/`berkah-theme.css`.
7. **Id baris keranjang** memakai hash kunci kelompok, bukan id produk: papan yang sama boleh muncul beberapa kali dengan warna atau tanggal berbeda.
