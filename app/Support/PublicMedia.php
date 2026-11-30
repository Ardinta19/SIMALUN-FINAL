<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Satu-satunya tempat yang memutuskan "apakah folder unggahan sudah benar".
 *
 * Dipakai panel katalog (untuk memberi tahu admin) dan perintah `media:check`.
 * Sebelumnya panel hanya memeriksa `file_exists(public_path('storage'))`,
 * sehingga folder kosong biasa — bukan tautan — dianggap sehat dan admin tidak
 * mendapat pesan apa pun sementara semua foto 404.
 */
final class PublicMedia
{
    /** Disk tempat unggahan publik disimpan. */
    public const DISK = 'public';

    /**
     * Benar hanya bila `public/storage` benar-benar menunjuk `storage/app/public`.
     *
     * `realpath()` dipakai supaya symlink, junction Windows, dan folder yang
     * disalin ke tempat lain bisa dibedakan dari folder yang mengarah ke tempat
     * yang benar.
     */
    public static function tautanSiap(): bool
    {
        /*
         * Penilaian memakai `realpath()`, BUKAN `is_dir()` pada tautannya.
         * Di Windows, `is_dir()` dan `is_link()` bisa menjawab false untuk
         * symlink yang sebenarnya sehat (tautan dibuat PHP, lalu dibaca ulang
         * sebagai reparse point) — akibatnya admin diberi tahu "foto belum
         * tertaut" padahal semuanya baik. `realpath()` selalu menyelesaikan
         * tautan ke folder sungguhan, jadi jawabannya konsisten.
         */
        $nyata = realpath(public_path('storage'));
        $seharusnya = realpath(storage_path('app/public'));

        if ($nyata === false || $seharusnya === false) {
            return false;
        }

        return $nyata === $seharusnya && is_dir($nyata);
    }

    /**
     * URL siap pakai untuk sebuah jalur di disk `public`, atau null bila
     * berkasnya tidak ada.
     *
     * Dipakai view katalog: record lama yang fotonya sudah hilang harus
     * menampilkan bidang kosong berikon, bukan ikon gambar rusak. Hasilnya
     * diingat per permintaan supaya satu halaman berisi dua belas kartu tidak
     * melakukan dua belas pemeriksaan berkas yang sama.
     */
    public static function url(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        if (! array_key_exists($path, self::$ada)) {
            self::$ada[$path] = Storage::disk(self::DISK)->exists($path);
        }

        return self::$ada[$path] ? asset('storage/'.$path) : null;
    }

    /** @var array<string, bool> */
    private static array $ada = [];

    /** Jalur nyata `public/storage`, null bila tidak ada. */
    public static function tautanNyata(): ?string
    {
        $nyata = realpath(public_path('storage'));

        return $nyata === false ? null : $nyata;
    }

    /** Jalur yang seharusnya: `storage/app/public`. */
    public static function tautanSeharusnya(): string
    {
        return realpath(storage_path('app/public')) ?: storage_path('app/public');
    }

    /** Apakah `public/storage` berupa tautan (symlink/junction), bukan folder biasa. */
    public static function berupaTautan(): bool
    {
        $tautan = public_path('storage');

        if (is_link($tautan)) {
            return true;
        }

        $nyata = realpath($tautan);
        if ($nyata === false) {
            return false;
        }

        // Tautan yang tidak dilaporkan `is_link()` (junction Windows) tetap
        // terlihat dari `realpath` yang menunjuk tempat lain.
        return strcasecmp(
            str_replace('\\', '/', $nyata),
            str_replace('\\', '/', $tautan)
        ) !== 0;
    }
}
