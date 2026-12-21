<?php

namespace App\Support;

use DomainException;

/** Parsing nilai mentah PDO untuk simulasi; tidak mempercayai cast model. */
final class DraftDatabaseInteger
{
    /** Terima integer positif atau string desimal kanonis tanpa overflow. */
    public static function positive(mixed $value): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        $max = (string) PHP_INT_MAX;
        if (is_string($value) && preg_match('/\A[1-9][0-9]*\z/D', $value)
            && (strlen($value) < strlen($max) || (strlen($value) === strlen($max) && strcmp($value, $max) <= 0))) {
            return (int) $value;
        }

        throw new DomainException('Nilai riwayat pembayaran tidak valid.');
    }
}
