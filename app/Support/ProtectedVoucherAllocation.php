<?php

namespace App\Support;

use DomainException;

/**
 * Alokasi ulang murni, tanpa database: jangan menurunkan tagihan di bawah
 * alokasi terikat dan jangan mencabut potongan unit yang telah memiliki
 * alokasi. Fungsi hanya memakai angka yang diberikan pemanggil; kelengkapan
 * histori dan snapshot bukan tanggung jawabnya. Ini tidak membuat integrasi
 * Xendit aman untuk diaktifkan.
 */
final class ProtectedVoucherAllocation
{
    /**
     * @param  array<int, array{rental:int, transport:int, addon:int, allocated:int, old_rental:int, old_transport:int}>  $units
     * @return array{rental: array<int, int>, transport: array<int, int>}
     * @throws DomainException Jika seluruh diskon tidak bisa dialokasikan aman.
     */
    public static function make(int $discount, array $units): array
    {
        if ($discount < 0) {
            throw new DomainException('Diskon tidak valid.');
        }

        $result = ['rental' => [], 'transport' => []];
        $room = [];
        $rentalLeft = [];
        $transportLeft = [];
        $reserved = 0;

        // ID diurutkan agar sisa pembulatan dan hasil selalu deterministik.
        ksort($units, SORT_NUMERIC);
        foreach ($units as $id => $unit) {
            foreach (['rental', 'transport', 'addon', 'allocated', 'old_rental', 'old_transport'] as $field) {
                if (! isset($unit[$field]) || ! is_int($unit[$field]) || $unit[$field] < 0) {
                    throw new DomainException('Data alokasi tidak valid.');
                }
            }

            $eligible = $unit['rental'] + $unit['transport'];
            $gross = $eligible + $unit['addon'];
            if ($unit['allocated'] > $gross) {
                throw new DomainException('Pembayaran melebihi nilai unit sebelum potongan.');
            }
            $cap = min($eligible, $gross - $unit['allocated']);
            $minimumRental = $unit['allocated'] > 0 ? $unit['old_rental'] : 0;
            $minimumTransport = $unit['allocated'] > 0 ? $unit['old_transport'] : 0;
            $minimum = $minimumRental + $minimumTransport;
            if ($minimumRental > $unit['rental'] || $minimumTransport > $unit['transport'] || $minimum > $cap) {
                throw new DomainException('Potongan atau pembayaran unit memerlukan pemeriksaan.');
            }

            $result['rental'][$id] = $minimumRental;
            $result['transport'][$id] = $minimumTransport;
            $reserved += $minimum;
            $room[$id] = $cap - $minimum;
            $rentalLeft[$id] = $unit['rental'] - $minimumRental;
            $transportLeft[$id] = $unit['transport'] - $minimumTransport;
        }

        if ($reserved > $discount) {
            throw new DomainException('Diskon yang sudah terikat pada pembayaran melebihi diskon yang tersedia.');
        }

        $remaining = $discount - $reserved;
        self::distribute($remaining, $rentalLeft, $room, $result['rental']);
        self::distribute($remaining, $transportLeft, $room, $result['transport']);
        if ($remaining !== 0) {
            throw new DomainException('Diskon tidak dapat dibagikan tanpa mengganggu pembayaran.');
        }

        return $result;
    }

    /**
     * Bagi proporsional lalu alihkan ke unit lain jika kapasitas suatu unit
     * habis. Sisa pembulatan memakai bobot terbesar, lalu ID terurut.
     *
     * @param array<int, int> $weights
     * @param array<int, int> $room
     * @param array<int, int> $output
     */
    private static function distribute(int &$remaining, array &$weights, array &$room, array &$output): void
    {
        while ($remaining > 0) {
            $eligible = [];
            foreach ($weights as $id => $weight) {
                if ($weight > 0 && $room[$id] > 0) {
                    $eligible[$id] = $weight;
                }
            }
            if ($eligible === []) {
                return;
            }

            $budget = min($remaining, array_sum($eligible));
            $shares = self::spread($budget, $eligible);
            $used = 0;
            foreach ($shares as $id => $share) {
                $part = min($share, $room[$id]);
                $output[$id] += $part;
                $weights[$id] -= $part;
                $room[$id] -= $part;
                $used += $part;
            }
            if ($used === 0) {
                throw new DomainException('Alokasi diskon tidak dapat diselesaikan.');
            }
            $remaining -= $used;
        }
    }

    /** @param array<int, int> $weights @return array<int, int> */
    private static function spread(int $budget, array $weights): array
    {
        $sum = array_sum($weights);
        $out = array_fill_keys(array_keys($weights), 0);
        if ($budget <= 0 || $sum <= 0) {
            return $out;
        }
        if ($budget >= $sum) {
            return $weights;
        }

        $given = 0;
        foreach ($weights as $id => $weight) {
            $out[$id] = min($weight, (int) floor($budget * ($weight / $sum)));
            $given += $out[$id];
        }
        $left = $budget - $given;
        arsort($weights, SORT_NUMERIC);
        foreach ($weights as $id => $weight) {
            $add = min($weight - $out[$id], $left);
            $out[$id] += $add;
            $left -= $add;
            if ($left === 0) {
                break;
            }
        }

        return $out;
    }
}
