<?php

namespace App\Support;

use DomainException;

/**
 * Perhitungan konservatif murni untuk rancangan kapasitas bersama.
 *
 * Tidak membaca database, mengunci baris, memvalidasi bukti provider, atau
 * mengubah jalur pembayaran mana pun. Pemanggil masa depan wajib menjamin
 * snapshot mutakhir dan lengkap untuk satu unit di bawah protokol lock bersama.
 * Jangan gunakan sebagai bukti transaksi berhasil atau uang telah diterima.
 */
final class XenditReservationExposure
{
    /**
     * Semua state yang saat ini dikenal tetap menahan nominal, termasuk closed.
     * Label lokal tidak membuktikan sesi tak lagi dapat dibayar dan dana async
     * tak mungkin tiba. State baru harus diperiksa eksplisit, bukan dilepas.
     */
    private const HELD_STATES = ['reserved', 'submitting', 'unknown', 'open', 'review', 'closed'];

    /**
     * Total konservatif manual dan setiap upaya, untuk membatasi alokasi baru
     * atau redistribusi voucher. Manual adalah pending + verified - refund
     * yang tercatat; tidak memuat nilai upaya dalam daftar. Pencatatan refund
     * sendiri bukan bukti pengembalian dana oleh provider.
     *
     * Apabila upaya sudah dibukukan sebagai manual, hasil bisa menghitung
     * ganda dan menolak transaksi: hal ini sengaja fail-closed sampai identitas
     * pembayaran dan aturan pelepasan dapat dibuktikan secara atomik.
     *
     * @param array<int, array{id: int, amount: int, state: string, environment: string, currency: string}> $attempts
     * @throws DomainException Jika data tidak lengkap, tidak konsisten, atau
     *                         alokasi konservatif melebihi tagihan saat ini.
     */
    public static function protectedTotal(?int $payable, int $manualAllocated, array $attempts): int
    {
        if ($payable === null || $payable < 0 || $manualAllocated < 0 || $manualAllocated > $payable) {
            throw new DomainException('Tagihan atau alokasi manual memerlukan pemeriksaan.');
        }

        $total = $manualAllocated;
        $seen = [];
        foreach ($attempts as $attempt) {
            if (! is_array($attempt)
                || ! isset($attempt['id'], $attempt['amount'], $attempt['state'], $attempt['environment'], $attempt['currency'])
                || ! is_int($attempt['id']) || $attempt['id'] < 1
                || ! is_int($attempt['amount']) || $attempt['amount'] < 1 || $attempt['amount'] > XenditSessionPayload::MAX_AMOUNT
                || ! is_string($attempt['state']) || ! in_array($attempt['state'], self::HELD_STATES, true)
                || $attempt['environment'] !== 'test' || $attempt['currency'] !== 'IDR'
                || isset($seen[$attempt['id']])) {
                throw new DomainException('Riwayat upaya pembayaran memerlukan pemeriksaan.');
            }
            $seen[$attempt['id']] = true;

            // Perbandingan sebelum penjumlahan juga menghindari overflow integer.
            if ($attempt['amount'] > $payable - $total) {
                throw new DomainException('Alokasi konservatif melebihi tagihan; perlu rekonsiliasi.');
            }
            $total += $attempt['amount'];
        }

        return $total;
    }
}
