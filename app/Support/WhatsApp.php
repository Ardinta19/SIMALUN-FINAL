<?php

namespace App\Support;

/**
 * Helper WhatsApp untuk skenario "klik tombol → buka chat".
 *
 * Pendekatan ini sengaja tidak pakai API berbayar (Fonnte/Wablas)
 * karena percakapan tetap dipegang admin dan disetujui manual.
 * Tinggal generate URL `wa.me` dengan teks pre-filled saja.
 *
 * Untuk WA toko (customer → admin), gunakan
 * {@see \App\Support\RentalWhatsApp::adminLink()} yang mengisi nomor dari
 * `config('laundry.whatsapp')`.
 * Helper ini dipakai tombol WhatsApp ke nomor pelanggan maupun admin.
 */
class WhatsApp
{
    /**
     * Bangun URL `wa.me` untuk satu nomor + pesan opsional.
     * Mengembalikan null kalau nomor kosong / tidak valid supaya view
     * bisa menyembunyikan tombol tanpa error.
     */
    public static function link(?string $phone, string $message = ''): ?string
    {
        $normalized = static::normalize($phone);
        if (! $normalized) {
            return null;
        }

        $url = "https://wa.me/{$normalized}";

        if ($message !== '') {
            $url .= '?text='.rawurlencode($message);
        }

        return $url;
    }

    /**
     * Normalisasi nomor HP Indonesia ke format internasional tanpa simbol:
     *   "0895-1405-7305" → "6289514057305"
     *   "+62 895 1405 7305" → "6289514057305"
     *   "89514057305" (tanpa awalan) → tetap pakai 62
     *
     * Kalau panjangnya tidak masuk akal (kurang dari 9 atau lebih dari 15 digit)
     * dianggap tidak valid dan dikembalikan null.
     */
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        // 0xxxx → 62xxxx
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        // 8xxxx (tanpa awalan) → 628xxxx
        if (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        if (strlen($digits) < 9 || strlen($digits) > 15) {
            return null;
        }

        return $digits;
    }

    /**
     * Nomor untuk DIBACA manusia, bukan untuk tautan.
     *
     * Nilai yang tersimpan di kolom `users.phone` sengaja tanpa awalan
     * ("81234567890") supaya mudah divalidasi dan dicari. Kalau angka itu
     * dicetak apa adanya di halaman profil, pemiliknya membaca nomor yang tidak
     * pernah ia ketik. Metode ini mengembalikannya ke bentuk yang dikenali
     * orang: "0812 3456 7890".
     *
     * Nomor kosong atau tidak masuk akal menghasilkan string kosong, sehingga
     * pemanggil bisa memutuskan sendiri teks penggantinya ("Belum diisi").
     */
    public static function display(?string $phone, string $separator = ' '): string
    {
        $normalized = static::normalize($phone);

        if (! $normalized || ! str_starts_with($normalized, '62')) {
            return '';
        }

        $lokal = '0'.substr($normalized, 2);

        if (! preg_match('/^0\d{8,13}$/', $lokal)) {
            return '';
        }

        $awal = substr($lokal, 0, 4);
        $tengah = substr($lokal, 4, 4);
        $sisa = substr($lokal, 8);

        return $sisa === ''
            ? $awal.$separator.$tengah
            : $awal.$separator.$tengah.$separator.$sisa;
    }
}
