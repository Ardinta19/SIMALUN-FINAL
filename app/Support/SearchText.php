<?php

namespace App\Support;

/**
 * Membandingkan kata kunci dengan teks yang dicari — termasuk saat salah ketik.
 *
 * Pencarian dulu hanya `LIKE '%kata%'`: satu huruf salah ("ucapa" untuk
 * "ucapan") membuat hasil kosong, dan pengguna tidak tahu apakah datanya tidak
 * ada atau ketikannya yang keliru. Di sini ada dua hal kecil yang menutup itu:
 *
 *  - `normalisasi()` menyamakan huruf besar/kecil, tanda baca, dan spasi ganda;
 *  - `jarak()` mengukur selisih ketikan (Levenshtein) untuk mengusulkan kata
 *    yang paling mungkin dimaksud.
 *
 * Sengaja TIDAK memakai `SOUNDEX`/`LIKE` berkali-kali: pencarian tetap satu
 * kueri, dan koreksi hanya dihitung dari kandidat yang sudah dimuat (jumlah
 * papan aktif kecil). Hasilnya sama di MySQL maupun SQLite.
 */
final class SearchText
{
    /** Bentuk baku untuk dibandingkan: huruf kecil, satu spasi, tanpa tanda baca. */
    public static function normalisasi(string $teks): string
    {
        $teks = mb_strtolower(trim($teks), 'UTF-8');
        $teks = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $teks) ?? '';

        return trim(preg_replace('/\s+/', ' ', $teks) ?? '');
    }

    /** Selisih ketikan antara dua teks, dihitung pada bentuk bakunya. */
    public static function jarak(string $a, string $b): int
    {
        $a = self::normalisasi($a);
        $b = self::normalisasi($b);

        if ($a === '' || $b === '') {
            return max(mb_strlen($a), mb_strlen($b));
        }

        // `levenshtein()` bekerja per byte; teks yang sudah dinormalisasi dan
        // dibatasi huruf/angka Latin tetap aman, dan panjangnya dibatasi agar
        // biaya kuadratiknya tidak membengkak.
        return levenshtein(mb_substr($a, 0, 120), mb_substr($b, 0, 120));
    }

    /** Toleransi selisih yang masih dianggap "salah ketik", bukan kata lain. */
    public static function toleransi(string $kunci): int
    {
        $panjang = mb_strlen(self::normalisasi($kunci));

        if ($panjang <= 3) {
            return 0;
        }

        return $panjang <= 6 ? 1 : 2;
    }

    /**
     * Benar bila `$target` masih terbaca sebagai maksud `$kunci`.
     *
     * Setiap kata pada kata kunci diperiksa sendiri-sendiri: cocok sebagai
     * potongan kata, atau salah ketik yang masih dalam toleransi.
     */
    public static function cocok(string $kunci, string $target): bool
    {
        $kunciBaku = self::normalisasi($kunci);
        $targetBaku = self::normalisasi($target);

        if ($kunciBaku === '' || $targetBaku === '') {
            return false;
        }

        // Cocok persis sebagian selalu lolos (perilaku LIKE sebelumnya).
        if (str_contains($targetBaku, $kunciBaku)) {
            return true;
        }

        /*
         * Periksa kata per kata, bukan seluruh kalimat sekaligus.
         *
         * Pengguna yang mengetik "papan ucapn" mencari dua kata sekaligus;
         * membandingkannya dengan "papan ucapan bunga" secara utuh menghasilkan
         * jarak yang jauh lebih besar dari toleransi, padahal hanya satu huruf
         * yang salah. Karena itu tiap kata pada kata kunci harus dikenali di
         * teks target — sebagai potongan kata, atau sebagai salah ketik yang
         * masih dalam toleransi kata itu sendiri.
         */
        $kataTarget = explode(' ', $targetBaku);

        foreach (explode(' ', $kunciBaku) as $kata) {
            if (str_contains($targetBaku, $kata)) {
                continue;
            }

            $toleransi = self::toleransi($kata);
            $dikenali = false;

            foreach ($kataTarget as $kandidat) {
                if ($kandidat === $kata || self::jarak($kata, $kandidat) <= $toleransi) {
                    $dikenali = true;
                    break;
                }
            }

            if (! $dikenali) {
                return false;
            }
        }

        return true;
    }

    /**
     * Usulan kata yang paling mungkin dimaksud, atau null bila tidak ada yang
     * cukup dekat (mis. kata kuncinya memang tidak ada di data).
     *
     * @param  array<int, string|null>  $kandidat
     */
    public static function koreksi(string $kunci, array $kandidat): ?string
    {
        $kunciBaku = self::normalisasi($kunci);
        if (mb_strlen($kunciBaku) < 3) {
            return null;
        }

        $toleransi = self::toleransi($kunciBaku);
        $terbaik = null;
        $jarakTerbaik = PHP_INT_MAX;

        foreach ($kandidat as $teks) {
            $teks = trim((string) $teks);
            if ($teks === '') {
                continue;
            }

            $baku = self::normalisasi($teks);

            /*
             * Bandingkan dengan keseluruhan nama DAN dengan tiap katanya.
             * "ucapa" tidak mirip dengan "papan ucapan bunga" secara utuh,
             * tetapi hanya berjarak satu huruf dari kata "ucapan" — dan itulah
             * yang dicari pengguna.
             */
            $jarak = PHP_INT_MAX;
            foreach (array_merge([$baku], explode(' ', $baku)) as $bagian) {
                if (abs(mb_strlen($bagian) - mb_strlen($kunciBaku)) > $toleransi + 1) {
                    continue;
                }

                $jarak = min($jarak, levenshtein($kunciBaku, $bagian));
            }

            // Jarak nol berarti kata kuncinya sudah tepat — bukan salah ketik.
            if ($jarak > 0 && $jarak < $jarakTerbaik) {
                $jarakTerbaik = $jarak;
                $terbaik = $teks;
            }
        }

        if ($terbaik === null || $jarakTerbaik > $toleransi) {
            return null;
        }

        return $terbaik;
    }
}
