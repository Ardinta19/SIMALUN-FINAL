<?php

namespace App\Support;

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
        $tautan = public_path('storage');
        if (! is_dir($tautan)) {
            return false;
        }

        $nyata = realpath($tautan);
        $seharusnya = realpath(storage_path('app/public'));

        return $nyata !== false && $seharusnya !== false && $nyata === $seharusnya;
    }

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

    /** Apakah `public/storage` berupa tautan sistem (bukan folder biasa). */
    public static function berupaTautan(): bool
    {
        return is_link(public_path('storage'));
    }
}
