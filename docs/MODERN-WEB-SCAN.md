# Pindai `modern-web-guidance` atas SIMALUN

Perkakas: `npx modern-web-guidance@latest legacy-scan . --json` (GoogleChrome,
Apache-2.0). Pindai ini **hanya membaca** — tidak memasang apa pun. Hasil: 7 temuan
pada 307 berkas, dari 52 aturan deterministik (≈20% korpus panduan).

| Panduan | Berkas | Putusan |
| --- | --- | --- |
| `custom-text-decorations` | `public/css/berkah-admin.css`, `public/css/berkah-ui-kit.css` | **Diperbaiki.** `.bk-items__name a` memakai `border-bottom` sebagai garis bawah. Diganti `text-decoration` + `text-underline-offset` + `text-decoration-color`, sehingga jarak garis bisa diatur dan tidak ikut kotak huruf. |
| `ime-safe-enter-submit` | `public/js/berkah-login-splash.js` | **Diperbaiki.** Enter pada tombol "Lewati" kini diabaikan saat `event.isComposing` / `keyCode === 229`, jadi pengguna masukan ber-IME tidak kehilangan layar pembuka. |
| `dark-mode-toggle` | `views/layouts/component/_theme_head.blade.php` | **Bukan temuan nyata.** Skrip itu sudah menghormati `prefers-color-scheme` ketika belum ada pilihan tersimpan; aturan hanya melihat keberadaan `localStorage` + `data-theme`. |
| `progress` | `views/rental/checkout.blade.php` | **Sengaja dipertahankan.** Batang kemajuan kustom memakai gradien dan animasi lebar, dan sudah punya `role="progressbar"` + `aria-valuenow`. `<progress>` tidak dapat digayakan sama di semua peramban tanpa kehilangan tampilan itu. |
| `dialog` + `declarative-dialog-popover-control` | `public/js/berkah-experience.js` | **Belum dikerjakan.** `closedby="any"` baru ada di Chrome 134+; aplikasi ini masih melayani WebView lama, jadi pendengar tutup manual tetap menjadi jalur utama. Bisa ditambahkan sebagai peningkatan progresif belakangan — tanpa menghapus pendengar lama. |

## Catatan

Pindai ini hanya memeriksa aturan deterministik. Panduan selebihnya dicari dengan
`npx modern-web-guidance search <topik>` — belum dijalankan, dan belum ada paket
yang dipasang ke dalam repositori.

## Pemasangan skill

Diperintahkan pengguna: **pasang di repo, terapkan pada project**.

```
npx modern-web-guidance@latest install --agent universal --agent claude-code --agent codex -y
```

Hasil: `.agents/skills/modern-web-guidance` (233 berkas, ±4 MB), symlink
`.claude/skills`, dan `skills-lock.json`. Keempat jalur itu **masuk `.gitignore`**,
jadi repo tetap bersih — `git status` tidak berubah. Perintah tanpa `--agent` akan
berhenti dengan `[SKILLS_PROMPT_REQUIRES_TTY]` karena meminta pilihan agen secara
interaktif. Telemetri dimatikan dengan `DISABLE_TELEMETRY=1`.

## Yang diterapkan dari panduan

| Panduan | Penerapan |
| --- | --- |
| `fluid-scaling` | Padding kartu memakai satuan wadah (`cqi`), bukan lebar layar, sehingga kartu di kolom sempit tidak lagi menerima padding selebar-layar. Dibungkus `@supports (padding: 1cqi)`; cadangan `2.6vw` tetap ada. Wadah: `.bk-co__main`, `.bk-order-cards`, `.bk-tracking-list`. |
| `animate-to-intrinsic-sizes` | Membuka/menutup `<details>` (kode voucher, ketentuan) dianimasikan tinggi aslinya lewat `interpolate-size: allow-keywords` + `::details-content`, dibungkus `@supports`. Peramban lama tetap membuka seketika. |
| `ime-safe-enter-submit` | Enter pada tombol "Lewati" layar pembuka diabaikan saat `isComposing`. |

Keduanya dijaga `tests/Feature/ModernWebGuidanceTest.php` (5 tes): pembungkus
`@supports` tidak boleh hilang, dan skill agen tidak boleh masuk git.

## Sengaja tidak dipakai

- `closedby="any"` pada `<dialog>`: Chrome 134+, sedangkan aplikasi ini masih
  melayani WebView lama. Pendengar tutup manual tetap jadi jalur utama.
- `<progress>` untuk batang kemajuan: kehilangan gradien dan animasi lebar;
  `role="progressbar"` + `aria-valuenow` sudah terpasang.
- `interpolate-size` global di semua elemen: dibatasi ke dua komponen yang
  membuka/menutup, agar tidak ada animasi tinggi tak terduga di tempat lain.
