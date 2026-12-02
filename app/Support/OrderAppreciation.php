<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Hitungan "suka" untuk satu pesanan.
 *
 * Suka bisa datang dari dua sumber: pelanggan yang masuk (tabel
 * `rental_order_likes`, satu baris per akun) dan pengunjung yang membuka tautan
 * apresiasi tanpa akun (tabel `rental_order_guest_likes`, satu baris per
 * peramban lewat cookie `bk_visitor`).
 *
 * Dulu tautan apresiasi hanya bisa disukai setelah masuk. Bagi penerima tautan
 * dari WhatsApp — yang biasanya tidak punya akun — itu berarti harus mendaftar
 * lebih dulu, dan banyak yang berhenti di situ. Karena itu tamu sekarang bisa
 * menekan tombolnya langsung, dan yang menjaga agar tidak berlipat ganda adalah
 * kunci pengunjung, bukan akun.
 *
 * Semua tempat yang menghitung suka memakai kelas ini supaya angka di halaman
 * publik, di halaman pesanan, dan di panel admin tidak pernah berbeda.
 */
final class OrderAppreciation
{
    /**
     * Apakah tabel suka tamu sudah ada di basis data?
     *
     * Kode bisa lebih baru daripada basis data: pengguna menarik kode
     * (`git pull`) lalu membuka halaman sebelum menjalankan
     * `php artisan migrate`. Saat itu terjadi, halaman pesanan pelanggan
     * langsung 500 — `Base table or view not found: rental_order_guest_likes` —
     * padahal isi halamannya sehat dan hanya satu fitur tambahan yang belum
     * punya tabel. Itu persis yang terjadi pada 2 Desember 2026.
     *
     * Karena itu penghitung suka memeriksa sekali per proses (hasilnya
     * diingat), lalu mengabaikan suka tamu bila tabelnya belum ada. Angka suka
     * akun tetap benar, halaman tetap terbuka, dan peringatan di log menyebut
     * apa yang harus dijalankan. Memperbaiki basis data tetap tugas
     * `php artisan migrate` — bukan diam-diam dianggap beres.
     */
    private static function hasGuestTable(): bool
    {
        static $ada = null;

        if ($ada === null) {
            $ada = Schema::hasTable('rental_order_guest_likes');

            if (! $ada) {
                Log::warning('Tabel rental_order_guest_likes belum ada; suka dari pengunjung tanpa akun diabaikan. Jalankan `php artisan migrate`.');
            }
        }

        return $ada;
    }

    public static function count(int $orderId): int
    {
        $akun = DB::table('rental_order_likes')->where('rental_order_id', $orderId)->count();

        return $akun + (self::hasGuestTable()
            ? DB::table('rental_order_guest_likes')->where('rental_order_id', $orderId)->count()
            : 0);
    }

    public static function liked(int $orderId, ?int $userId, ?string $visitorKey): bool
    {
        if ($userId !== null) {
            return DB::table('rental_order_likes')
                ->where('rental_order_id', $orderId)
                ->where('user_id', $userId)
                ->exists();
        }

        if ($visitorKey === null || $visitorKey === '' || ! self::hasGuestTable()) {
            return false;
        }

        return DB::table('rental_order_guest_likes')
            ->where('rental_order_id', $orderId)
            ->where('visitor_key', $visitorKey)
            ->exists();
    }

    /**
     * Pasang atau lepas suka. Aman dipanggil berulang: memasang dua kali tidak
     * menambah baris, melepas yang belum ada tidak melakukan apa pun.
     */
    public static function toggle(int $orderId, bool $liked, ?int $userId, ?string $visitorKey): void
    {
        if ($userId !== null) {
            $table = 'rental_order_likes';
            $kunci = ['user_id' => $userId];
        } elseif ($visitorKey !== null && $visitorKey !== '' && self::hasGuestTable()) {
            $table = 'rental_order_guest_likes';
            $kunci = ['visitor_key' => $visitorKey];
        } else {
            // Tamu tanpa tabel suka tamu: tidak ada yang bisa ditulis. Halaman
            // publik tetap terbuka; `php artisan migrate` yang menyelesaikan.
            return;
        }

        DB::transaction(function () use ($table, $kunci, $orderId, $liked) {
            $query = DB::table($table)->where('rental_order_id', $orderId)->where($kunci);

            if ($liked) {
                if (! $query->exists()) {
                    DB::table($table)->insert($kunci + [
                        'rental_order_id' => $orderId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                return;
            }

            $query->delete();
        }, 3);
    }
}
