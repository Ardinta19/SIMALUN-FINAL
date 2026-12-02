<?php

namespace App\Support;

/**
 * Aturan DP (uang muka) untuk sewa papan bunga.
 *
 * Sebelumnya tidak ada aturan sama sekali: `amount` hanya divalidasi `min:1`,
 * sehingga pesanan bisa mengunci tanggal dengan bukti bayar Rp 1. Untuk toko
 * yang menahan stok dan menolak pesanan lain selama berhari-hari, itu kerugian
 * nyata — dan admin tidak punya dasar untuk menolak.
 *
 * Aturan yang berlaku sekarang:
 *
 *  - pembayaran PERTAMA minimal 30% dari total tagihan;
 *  - dengan lantai Rp 10.000 supaya pesanan kecil tidak "lolos" dengan nominal
 *    receh (30% dari Rp 40.000 tetap Rp 12.000, tetapi aturan lantai membuat
 *    niatnya jelas dan mudah dijelaskan ke pelanggan);
 *  - pelunasan sekaligus selalu boleh, berapa pun totalnya;
 *  - pembayaran kedua dan seterusnya tidak punya minimum — sisanya boleh
 *    dicicil sampai lunas sebelum serah terima.
 *
 * Angka-angka ini sengaja ada di satu kelas: dipakai validasi, teks di halaman
 * unit, dan pesan galat. Kalau pemilik ingin mengubah persentasenya, satu
 * tempat saja.
 */
final class DepositPolicy
{
    /** Persentase minimum pembayaran pertama. */
    public const PERCENT = 30;

    /** Lantai DP dalam rupiah. */
    public const MINIMUM_RUPIAH = 10000;

    /** DP minimum untuk satu tagihan; tidak pernah melebihi tagihannya sendiri. */
    public static function minimum(int $total): int
    {
        if ($total <= 0) {
            return 0;
        }

        return min($total, max(self::MINIMUM_RUPIAH, (int) ceil($total * self::PERCENT / 100)));
    }

    /** "Rp 75.000" — untuk kalimat dan label. */
    public static function labelFor(int $total): string
    {
        return 'Rp '.number_format(self::minimum($total), 0, ',', '.');
    }

    /** Satu kalimat penjelas untuk pelanggan, dipakai di halaman unit. */
    public static function explanation(int $total): string
    {
        return 'Pembayaran pertama minimal '.self::labelFor($total).' ('.self::PERCENT.'% dari total '
            .'Rp '.number_format($total, 0, ',', '.').'). Boleh langsung lunas.';
    }

    /**
     * Apakah nominal ini boleh menjadi pembayaran pertama?
     *
     * Pelunasan penuh selalu boleh; selain itu harus mencapai DP minimum.
     */
    public static function acceptsFirstPayment(int $amount, int $total): bool
    {
        return $amount >= $total || $amount >= self::minimum($total);
    }
}
