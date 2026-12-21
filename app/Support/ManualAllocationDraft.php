<?php

namespace App\Support;

use DomainException;

/**
 * Pemeriksaan murni alokasi manual; tidak membaca database sendiri.
 * Dipakai simulasi dan proteksi terbatas saat ada histori sesi, bukan bukti
 * keselamatan seluruh jalur. Pemanggil wajib memasok SELURUH pembayaran dan
 * refund dari snapshot yang benar. Tidak memverifikasi perpindahan dana/kas.
 */
final class ManualAllocationDraft
{
    /**
     * @param array<int, array{id: int, amount: int, status: string}> $payments
     * @param array<int, array{id: int, payment_id: int, amount: int}> $refunds
     * @throws DomainException Bila data tidak valid atau memerlukan pemeriksaan.
     */
    public static function net(array $payments, array $refunds): int
    {
        $byId = [];
        foreach ($payments as $payment) {
            if (! is_array($payment) || ! isset($payment['id'], $payment['amount'], $payment['status'])
                || ! is_int($payment['id']) || $payment['id'] < 1
                || ! is_int($payment['amount']) || $payment['amount'] < 1 || $payment['amount'] > XenditSessionPayload::MAX_AMOUNT
                || ! is_string($payment['status']) || ! in_array($payment['status'], ['pending', 'verified', 'rejected'], true)
                || isset($byId[$payment['id']])) {
                throw new DomainException('Riwayat pembayaran manual memerlukan pemeriksaan.');
            }
            $byId[$payment['id']] = ['amount' => $payment['amount'], 'status' => $payment['status'], 'refunded' => 0];
        }

        $seenRefunds = [];
        foreach ($refunds as $refund) {
            if (! is_array($refund) || ! isset($refund['id'], $refund['payment_id'], $refund['amount'])
                || ! is_int($refund['id']) || $refund['id'] < 1
                || ! is_int($refund['payment_id']) || $refund['payment_id'] < 1
                || ! is_int($refund['amount']) || $refund['amount'] < 1 || $refund['amount'] > XenditSessionPayload::MAX_AMOUNT
                || isset($seenRefunds[$refund['id']]) || ! isset($byId[$refund['payment_id']])) {
                throw new DomainException('Riwayat refund manual memerlukan pemeriksaan.');
            }
            $paymentId = $refund['payment_id'];
            if ($byId[$paymentId]['status'] !== 'verified'
                || $refund['amount'] > $byId[$paymentId]['amount'] - $byId[$paymentId]['refunded']) {
                throw new DomainException('Refund tidak sesuai pembayaran terverifikasi.');
            }
            $seenRefunds[$refund['id']] = true;
            $byId[$paymentId]['refunded'] += $refund['amount'];
        }

        $total = 0;
        foreach ($byId as $payment) {
            if ($payment['status'] === 'rejected') {
                continue;
            }
            $net = $payment['amount'] - $payment['refunded'];
            if ($net > PHP_INT_MAX - $total) {
                throw new DomainException('Alokasi manual melebihi batas integer.');
            }
            $total += $net;
        }

        return $total;
    }
}
