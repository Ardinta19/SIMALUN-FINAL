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
        return self::nilaiTautan(public_path('storage'), storage_path('app/public'))['status'] === 'siap';
    }

    /**
     * Putusan atas sebuah tautan, tanpa menyentuh keadaan mesin ini.
     *
     * Dipisah agar bisa diuji dengan folder sementara: tes tidak perlu
     * menghapus tautan `public/storage` yang sedang dipakai, dan tidak ada
     * skenario yang harus dilewati hanya karena mesin pengembang sudah benar.
     *
     * @return array{status: string, nyata: ?string, seharusnya: ?string}
     *         status: belum-ada | rusak | bukan-folder | siap | salah-tujuan
     */
    public static function nilaiTautan(string $tautan, string $tujuan): array
    {
        $seharusnya = realpath($tujuan);
        $dasar = ['nyata' => null, 'seharusnya' => $seharusnya === false ? null : $seharusnya];

        if (! file_exists($tautan)) {
            return ['status' => 'belum-ada'] + $dasar;
        }

        $nyata = realpath($tautan);
        if ($nyata === false) {
            return ['status' => 'rusak'] + $dasar;
        }

        $dasar['nyata'] = $nyata;

        // `is_dir()` dinilai pada jalur yang SUDAH diselesaikan, bukan pada
        // tautannya: di Windows tautan yang sehat pun bisa menjawab false.
        if (! is_dir($nyata)) {
            return ['status' => 'bukan-folder'] + $dasar;
        }

        if ($seharusnya !== false && $nyata === $seharusnya) {
            return ['status' => 'siap'] + $dasar;
        }

        return ['status' => 'salah-tujuan'] + $dasar;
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
