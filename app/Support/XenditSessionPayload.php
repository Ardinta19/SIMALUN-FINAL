<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Payload satu kali bayar untuk Xendit Payment Session hosted checkout.
 *
 * Ini hanya pembangun data: belum membuat sesi, menyimpan transaksi, atau
 * menentukan pembayaran berhasil. Reference dan amount harus dibuat serta
 * divalidasi oleh server berdasarkan unit dan aturan bisnis, bukan dipercaya
 * dari browser. Tidak mengirim identitas pelanggan atau menyimpan metode bayar.
 */
final class XenditSessionPayload
{
    public const MAX_AMOUNT = 100000000;

    /**
     * @return array<string, int|string>
     */
    public static function make(string $reference, int $amount): array
    {
        // Batasi ke subset aman untuk ID internal; bukan nomor pesanan atau
        // informasi pelanggan. Batas nominal mengikuti pembayaran manual.
        if (! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $reference)) {
            throw new InvalidArgumentException('Referensi pembayaran tidak valid.');
        }
        if ($amount < 1 || $amount > self::MAX_AMOUNT) {
            throw new InvalidArgumentException('Nominal pembayaran tidak valid.');
        }

        return [
            'reference_id' => $reference,
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'amount' => $amount,
            'currency' => 'IDR',
            'country' => 'ID',
            'capture_method' => 'AUTOMATIC',
            'allow_save_payment_method' => 'DISABLED',
        ];
    }
}
