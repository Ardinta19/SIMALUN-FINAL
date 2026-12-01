<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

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
    public static function count(int $orderId): int
    {
        return DB::table('rental_order_likes')->where('rental_order_id', $orderId)->count()
            + DB::table('rental_order_guest_likes')->where('rental_order_id', $orderId)->count();
    }

    public static function liked(int $orderId, ?int $userId, ?string $visitorKey): bool
    {
        if ($userId !== null) {
            return DB::table('rental_order_likes')
                ->where('rental_order_id', $orderId)
                ->where('user_id', $userId)
                ->exists();
        }

        if ($visitorKey === null || $visitorKey === '') {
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
        } elseif ($visitorKey !== null && $visitorKey !== '') {
            $table = 'rental_order_guest_likes';
            $kunci = ['visitor_key' => $visitorKey];
        } else {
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
