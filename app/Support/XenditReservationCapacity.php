<?php

namespace App\Support;

use DomainException;

/**
 * Aturan nominal murni untuk rancangan reservasi Xendit test mode.
 * Ini bukan bukti pembayaran, bukan pengaman jalur manual, dan tidak membaca DB.
 */
final class XenditReservationCapacity
{
    /**
     * Periksa nominal berdasarkan snapshot yang dibaca setelah unit dikunci.
     * Seluruh histori upaya, termasuk closed, menahan pembuatan upaya baru:
     * skema saat ini belum menyimpan bukti penyelesaian yang cukup untuk
     * membuktikan sesi lama tidak bisa dibayar lagi. Penggunaannya membutuhkan
     * rekonsiliasi dan kebijakan pelepasan yang akan dirancang kemudian.
     *
     * @return int Sisa kapasitas setelah reservasi, bukan sisa pembayaran lunas.
     */
    public static function remainingAfterReservation(int $requested, ?int $payable, int $manualAllocated, int $existingAttempts): int
    {
        if ($requested < 1 || $requested > XenditSessionPayload::MAX_AMOUNT) {
            throw new DomainException('Nominal reservasi tidak valid.');
        }
        if ($payable === null || $payable <= 0) {
            throw new DomainException('Tagihan belum siap atau tidak memiliki sisa.');
        }
        if ($manualAllocated < 0 || $manualAllocated > $payable || $existingAttempts < 0) {
            throw new DomainException('Data alokasi pembayaran perlu diperiksa.');
        }
        if ($existingAttempts !== 0) {
            throw new DomainException('Upaya sebelumnya memerlukan rekonsiliasi sebelum membuat upaya baru.');
        }

        $available = $payable - $manualAllocated;
        if ($requested > $available) {
            throw new DomainException('Nominal reservasi melebihi sisa tagihan.');
        }
        if ($manualAllocated === 0 && ! DepositPolicy::acceptsFirstPayment($requested, $payable)) {
            throw new DomainException('Nominal reservasi pertama belum memenuhi ketentuan DP.');
        }

        return $available - $requested;
    }
}
