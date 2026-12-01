<?php

namespace App\Support;

/**
 * Bagian murni dari impor katalog.
 *
 * Semua yang ada di sini hanya bekerja dengan berkas di disk: membaca isi
 * folder, menafsirkan manifest CSV, menormalkan nama/harga/satuan, dan
 * mengecilkan foto. Tidak ada basis data, Storage, atau helper Laravel — supaya
 * aturan penamaan dan pembacaan data bisa diuji tanpa basis data, dan bisa
 * dipakai perintah artisan maupun seeder tanpa saling menyalin logika.
 */
final class CatalogImport
{
    /** Ekstensi foto yang diterima (sama dengan validasi unggahan admin). */
    public const EKSTENSI = ['jpg', 'jpeg', 'png', 'webp'];

    /** Kolom manifest, urutannya juga dipakai saat menulis template. */
    public const KOLOM = ['berkas', 'kategori', 'nama', 'ukuran', 'deskripsi', 'harga', 'satuan', 'stok', 'varian', 'stok_varian'];

    /**
     * Semua foto di dalam folder (termasuk subfolder), path absolut, urut alami.
     *
     * @return list<string>
     */
    public static function gambar(string $folder): array
    {
        $akar = rtrim(str_replace('\\', '/', $folder), '/');

        if ($akar === '' || ! is_dir($akar)) {
            return [];
        }

        $hasil = [];
        $daftar = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($akar, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($daftar as $berkas) {
            if (! $berkas->isFile()) {
                continue;
            }

            if (! in_array(strtolower($berkas->getExtension()), self::EKSTENSI, true)) {
                continue;
            }

            $hasil[] = str_replace('\\', '/', $berkas->getPathname());
        }

        sort($hasil, SORT_NATURAL | SORT_FLAG_CASE);

        return $hasil;
    }

    /** Path relatif terhadap akar folder (selalu memakai garis miring biasa). */
    public static function relatif(string $berkas, string $akar): string
    {
        $berkas = str_replace('\\', '/', $berkas);
        $akar = rtrim(str_replace('\\', '/', $akar), '/').'/';

        return str_starts_with($berkas, $akar) ? substr($berkas, strlen($akar)) : basename($berkas);
    }

    /**
     * Nama produk dari nama berkas: `papan-wisuda-merah-02.jpg` → `Papan Wisuda Merah`.
     */
    public static function judul(string $berkas): string
    {
        $nama = pathinfo(str_replace('\\', '/', $berkas), PATHINFO_FILENAME);
        $nama = preg_replace('/[_\-.]+/u', ' ', $nama) ?? $nama;
        // Nomor urut di ujung (`Papan Wisuda 02`) bukan bagian nama produk.
        $nama = preg_replace('/\s+\d{1,3}$/u', '', $nama) ?? $nama;
        $nama = trim(preg_replace('/\s+/u', ' ', $nama) ?? $nama);

        if ($nama === '') {
            return 'Tanpa Nama';
        }

        return function_exists('mb_convert_case')
            ? mb_convert_case($nama, MB_CASE_TITLE, 'UTF-8')
            : ucwords($nama);
    }

    /** Nama subfolder pertama sebagai kategori; null bila foto ada di akar. */
    public static function kategoriDari(string $relatif): ?string
    {
        $bagian = explode('/', str_replace('\\', '/', $relatif));

        if (count($bagian) < 2) {
            return null;
        }

        $kategori = self::judul($bagian[0]);

        return trim($kategori) === '' ? null : $kategori;
    }

    /**
     * Tafsir isi CSV manifest. Pemisah `,` atau `;` dideteksi otomatis, header
     * opsional (bila baris pertama tidak memuat nama kolom, isinya dibaca
     * menurut urutan KOLOM).
     *
     * @return list<array<string, mixed>>
     */
    public static function bacaManifest(string $isi): array
    {
        $isi = str_replace("\r\n", "\n", str_replace("\r", "\n", $isi));
        $isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi) ?? $isi;
        $baris = array_values(array_filter(
            explode("\n", $isi),
            fn ($s) => trim($s) !== '' && ! str_starts_with(ltrim($s), '#')
        ));

        if ($baris === []) {
            return [];
        }

        $pemisah = substr_count($baris[0], ';') > substr_count($baris[0], ',') ? ';' : ',';

        $pertama = array_map(
            fn ($s) => strtolower(trim($s, " \t\"'")),
            str_getcsv($baris[0], $pemisah, '"', '\\')
        );
        $punyaHeader = count(array_intersect($pertama, self::KOLOM)) > 0;
        $kolom = $punyaHeader ? $pertama : self::KOLOM;
        $mulai = $punyaHeader ? 1 : 0;

        $hasil = [];
        foreach (array_slice($baris, $mulai) as $indeks => $teks) {
            $sel = array_map(fn ($s) => trim((string) $s), str_getcsv($teks, $pemisah, '"', '\\'));
            $row = ['baris' => $indeks + $mulai + 1];
            foreach (self::KOLOM as $kunci) {
                $posisi = array_search($kunci, $kolom, true);
                $row[$kunci] = $posisi === false ? '' : ($sel[$posisi] ?? '');
            }
            $hasil[] = $row;
        }

        return $hasil;
    }

    /**
     * Template CSV siap isi: satu baris per foto, nama & kategori sudah ditebak.
     *
     * @param  list<string>  $foto
     */
    public static function template(array $foto, string $akar): string
    {
        $out = implode(',', self::KOLOM)."\n";

        foreach ($foto as $berkas) {
            $relatif = self::relatif($berkas, $akar);
            $sel = [
                $relatif,
                (string) (self::kategoriDari($relatif) ?? ''),
                self::judul($berkas),
                '',
                '',
                '',
                'day',
                '1',
                '',
                '',
            ];
            $out .= implode(',', array_map([self::class, 'selCsv'], $sel))."\n";
        }

        return $out;
    }

    private static function selCsv(string $teks): string
    {
        return (str_contains($teks, ',') || str_contains($teks, ';') || str_contains($teks, '"'))
            ? '"'.str_replace('"', '""', $teks).'"'
            : $teks;
    }

    /**
     * `Merah:#c0392b;Biru:#1f6feb=putih-02.jpg` → daftar varian.
     *
     * Stok per varian tidak ditulis di sini; ia datang dari kolom `stok_varian`
     * (dipisah `|`, urutannya sama dengan urutan varian).
     *
     * `#warna` boleh dihilangkan (dipakai warna merek), dan `=berkas` boleh
     * dihilangkan bila belum ada foto khusus per warna.
     *
     * @return list<array{name: string, color: string, berkas: ?string}>
     */
    public static function varian(string $teks): array
    {
        $hasil = [];

        foreach (explode(';', $teks) as $bagian) {
            $bagian = trim($bagian);
            if ($bagian === '') {
                continue;
            }

            $berkas = null;
            if (str_contains($bagian, '=')) {
                [$bagian, $berkas] = array_map('trim', explode('=', $bagian, 2));
                $berkas = $berkas !== '' ? $berkas : null;
            }

            $warna = '#85092d';
            if (str_contains($bagian, ':')) {
                [$bagian, $warna] = array_map('trim', explode(':', $bagian, 2));
                $warna = preg_match('/^#[0-9a-fA-F]{6}$/', $warna) ? strtolower($warna) : '#85092d';
            }

            $nama = trim($bagian);
            if ($nama === '') {
                continue;
            }

            $hasil[] = ['name' => $nama, 'color' => $warna, 'berkas' => $berkas];
        }

        return $hasil;
    }

    /** `Rp 225.000 / hari` → 225000. Kosong / bukan angka → null. */
    public static function harga(string $teks): ?int
    {
        $angka = preg_replace('/[^0-9]/', '', $teks) ?? '';

        return $angka === '' ? null : (int) $angka;
    }

    /** `hari`/`harian`/`day` → day; `acara`/`event` → event. */
    public static function satuan(string $teks): ?string
    {
        $teks = strtolower(trim($teks));

        if (in_array($teks, ['', 'day', 'hari', 'harian', 'per hari', 'perhari'], true)) {
            return 'day';
        }

        if (in_array($teks, ['event', 'acara', 'per acara', 'peracara'], true)) {
            return 'event';
        }

        return null;
    }

    public static function slug(string $teks): string
    {
        $teks = preg_replace('/[^A-Za-z0-9]+/', '-', $teks) ?? '';

        return trim(strtolower($teks), '-') ?: 'foto';
    }

    /**
     * Perkecil foto ke sisi terpanjang `$maks` lalu keluarkan JPEG.
     *
     * Mengembalikan null bila GD tidak tersedia atau berkasnya tidak terbaca —
     * pemanggil lalu menyalin berkas aslinya apa adanya, jadi impor tetap
     * berjalan di server tanpa GD.
     */
    public static function optimalkan(string $berkas, int $maks = 1600, int $mutu = 82): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $info = @getimagesize($berkas);
        if (! $info || empty($info[0]) || empty($info[1])) {
            return null;
        }

        [$lebar, $tinggi] = [$info[0], $info[1]];

        $sumber = match ($info[2] ?? 0) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($berkas),
            IMAGETYPE_PNG => @imagecreatefrompng($berkas),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($berkas) : null,
            default => null,
        };

        if (! $sumber) {
            return null;
        }

        $skala = min(1, $maks / max($lebar, $tinggi));
        $baruLebar = max(1, (int) round($lebar * $skala));
        $baruTinggi = max(1, (int) round($tinggi * $skala));

        $kanvas = imagecreatetruecolor($baruLebar, $baruTinggi);

        // Latar putih: PNG/WEBP transparan tidak boleh jadi hitam saat di-JPEG-kan.
        imagefill($kanvas, 0, 0, imagecolorallocate($kanvas, 255, 255, 255));
        imagecopyresampled($kanvas, $sumber, 0, 0, 0, 0, $baruLebar, $baruTinggi, $lebar, $tinggi);

        ob_start();
        $jadi = imagejpeg($kanvas, null, $mutu);
        $bytes = ob_get_clean();

        // imagedestroy() tidak lagi perlu sejak PHP 8 (dan usang di 8.5):
        // sumber daya gambar dilepas otomatis saat variabelnya habis.

        return $jadi && is_string($bytes) && $bytes !== '' ? $bytes : null;
    }
}
