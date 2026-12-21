<?php

namespace App\Support;

/**
 * Bahan untuk izin pembayaran demo yang akan disimpan sebagai digest saja.
 * Kelas ini belum mengaktifkan atau melindungi route pembayaran demo.
 */
final class DemoPaymentCapability
{
    /** Token mentah hanya boleh diberikan kepada pemilik yang berwenang. */
    public static function generate(): string
    {
        return bin2hex(random_bytes(32));
    }

    /** Tolak bentuk yang tidak kanonis sebelum mencarinya di database. */
    public static function digest(string $token): ?string
    {
        if (! preg_match('/\A[0-9a-f]{64}\z/D', $token)) {
            return null;
        }

        return hash('sha256', $token);
    }
}
